import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import 'package:path_provider/path_provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';

import '../config.dart';
import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../services/arrival_watcher.dart';
import '../services/device_identity.dart';
import '../services/device_security.dart';
import '../services/location.dart';
import '../services/notifications.dart';
import '../services/offline_queue.dart';
import '../services/offline_sync.dart';
import '../services/push.dart';
import '../services/retry.dart';
import '../services/tracker.dart';
import '../services/trusted_clock.dart';

class AppState extends ChangeNotifier {
  AppState() {
    Tracker.instance.onServerUpdate = _onTrackerResponse;
    PushService.onReceived = refreshQuietly;
  }

  Profile? profile;
  bool booting = true;

  /// The last call to the server failed because there was no connection.
  bool offline = false;
  final Set<int> _notifiedSelfies = {};

  bool get loggedIn => Api.instance.hasToken && profile != null;

  Future<void> boot() async {
    await Api.instance.init();
    if (Api.instance.hasToken) {
      try {
        await refresh();
        _listenForTokenChanges();
      } on ApiException catch (e) {
        if (e.isAuthProblem) await _clearSession();
        // No internet: open with the last profile, so an offline check-in is still possible.
        if (e.isNetworkProblem) await _loadCachedProfile();
      } catch (e) {
        debugPrint('Boot refresh failed: $e');
      }
    }
    booting = false;
    notifyListeners();
    if (profile != null) unawaited(_flushAndRefresh());
  }

  Future<void> login(String login, String password) async {
    final info = await DeviceIdentity.info();
    final response = await Api.instance.post('/auth/login', data: {
      'login': login.trim(),
      'password': password,
      'device_uid': await DeviceIdentity.id(),
      ...info,
      ...await DeviceSecurity.flags(),
      'app_version': AppConfig.appVersion,
      'fcm_token': await PushService.token(),
    });
    await Api.instance.saveToken(response['token'] as String);
    await refresh();
    _listenForTokenChanges();
  }

  Future<void> logout() async {
    try {
      await Api.instance.post('/auth/logout');
    } catch (_) {}
    await _clearSession();
  }

  Future<void> _clearSession() async {
    await Tracker.instance.stop();
    await PingQueue.clear();
    // Waiting offline items stay on the phone, in this employee's own folder, until they sign in again.
    _syncTimer?.cancel();
    _syncTimer = null;
    _stopArrival();
    _offline = null;
    _offlineUser = null;
    await (await SharedPreferences.getInstance()).remove(_profileCacheKey);
    await Api.instance.saveToken(null);
    profile = null;
    notifyListeners();
  }

  void _listenForTokenChanges() {
    PushService.onTokenRefresh((token) {
      Api.instance.put('/me/fcm-token', data: {'fcm_token': token}).catchError((_) => <String, dynamic>{});
    });
    PushService.token().then((token) {
      if (token != null) {
        Api.instance.put('/me/fcm-token', data: {'fcm_token': token}).catchError((_) => <String, dynamic>{});
      }
    });
  }

  Future<void> refresh() async {
    try {
      final response = await Api.instance.get('/me');
      await _saveClock(response);
      profile = Profile.fromJson(response);
      offline = false;
      await _cacheProfile(response);
    } on ApiException catch (e) {
      if (e.isNetworkProblem) {
        offline = true;
        notifyListeners();
      }
      if (e.isAuthProblem && profile != null) await _clearSession();
      rethrow;
    }
    // The watcher first: on Android both share one location stream, so it must stop before tracking starts.
    unawaited(syncAutoCheckIn());
    _syncTracker();
    _maybeNotifySelfie(profile?.pendingSelfie);
    notifyListeners();
  }

  /// Refresh without throwing (pull-to-refresh, app resumed, "Try again").
  Future<void> refreshQuietly() async {
    await flushOffline();
    try {
      await refresh();
    } catch (e) {
      debugPrint('Refresh failed: $e');
    }
  }

  /// Start tracking while checked in, stop otherwise.
  void _syncTracker() {
    final p = profile;
    if (p != null && p.checkedIn && p.trackingEnabled && p.area != null) {
      Tracker.instance
          .start(area: p.area!, pingInterval: Duration(minutes: p.pingIntervalMinutes))
          .catchError((Object e) => debugPrint('Tracking could not start: $e'));
    } else {
      Tracker.instance.stop();
    }
  }

  void _onTrackerResponse(Map<String, dynamic> response) {
    final p = profile;
    if (p == null) return;

    if (response['tracking'] == false) {
      refresh().catchError((Object _) {});
      return;
    }

    final exit = response['open_exit'];
    p.openExit = exit == null ? null : AreaExitInfo.fromJson(exit as Map<String, dynamic>);

    final selfie = response['pending_selfie'];
    p.pendingSelfie = selfie == null ? null : SelfieRequestInfo.fromJson(selfie as Map<String, dynamic>);
    _maybeNotifySelfie(p.pendingSelfie);
    notifyListeners();
  }

  /// Keep the signed server time with the phone's time-since-boot: it dates offline actions after a reboot.
  Future<void> _saveClock(Object? response) async {
    final clock = response is Map ? response['clock'] : null;
    if (clock is! Map) return;
    try {
      await ClockAnchorStore.save(Map<String, dynamic>.from(clock));
    } catch (e) {
      debugPrint('Clock anchor not saved: $e');
    }
  }

  /// Fallback when push notifications are not set up: alert once per selfie request.
  void _maybeNotifySelfie(SelfieRequestInfo? selfie) {
    if (selfie == null || _notifiedSelfies.contains(selfie.id)) return;
    _notifiedSelfies.add(selfie.id);
    if (!PushService.available) {
      Notifications.show(Notifications.selfieId, tr('notifSelfieTitle'),
          tr('notifSelfieBody', {'n': selfie.timeLeft.inMinutes + 1}),
          payload: 'selfie');
    }
  }

  /// Reads the position and checks locally first, so the employee gets a clear message
  /// before taking a selfie. The server checks again.
  /// With a kiosk QR code, or on approved field work, being away from the area is allowed.
  Future<Position> positionForAttendance({bool skipAreaCheck = false}) async {
    final area = profile?.area;
    if (area == null) {
      throw ApiException(tr('noArea'));
    }
    // With offline check-in on, read from the GPS chip: its fix dates an offline action by satellite time.
    final position = await LocationHelper.current(gpsProvider: profile?.offlineAllowed ?? false);
    if (position.isMocked) {
      throw ApiException(tr('fakeGps'));
    }
    if (!skipAreaCheck && !(profile?.onFieldWork ?? false) && !LocationHelper.isInside(area, position)) {
      final d = LocationHelper.distanceOutside(area, position).round();
      throw ApiException(tr('tooFar', {'n': d, 'place': area.name}));
    }
    if (!skipAreaCheck && area.requireWifi && await DeviceSecurity.wifiBssid() == null) {
      throw ApiException(tr('needOfficeWifi'));
    }
    return position;
  }

  /// Proof of presence sent with check-in / check-out.
  Future<Map<String, dynamic>> _proof(String? qrCode) async {
    final bssid = await DeviceSecurity.wifiBssid();
    return {
      if (qrCode != null) 'qr_code': qrCode,
      if (bssid != null) 'wifi_bssid': bssid,
      ...await DeviceSecurity.flags(),
    };
  }

  /// [photo] follows the admin's photo rule (null = no photo). On a weak connection the call is retried
  /// with the same request id, so the server records it once even if an earlier try got through.
  /// With no connection at all, and offline check-in allowed, the action is saved on the phone and sent later.
  Future<String> checkIn(Position position, File? photo, {PhotoKind? kind, String? qrCode, void Function(int, int)? onRetry}) async {
    final message = await _attend('check_in', position, photo, kind: kind, qrCode: qrCode, onRetry: onRetry);
    if (message != null) return message;
    final today = profile?.today;
    return today != null && today.isLate ? tr('msgCheckedInLate', {'n': today.lateMinutes}) : tr('msgCheckedIn');
  }

  Future<String> checkOut(Position position, File? photo, {PhotoKind? kind, String? qrCode, void Function(int, int)? onRetry}) async {
    // Reports saved while offline go first, so the day's exits are complete.
    await PingQueue.flush().catchError((Object _) {});
    return await _attend('check_out', position, photo, kind: kind, qrCode: qrCode, onRetry: onRetry) ?? tr('msgCheckedOut');
  }

  /// Sends the action, or saves it for later. Returns the "saved offline" message, or null when the server recorded it.
  Future<String?> _attend(String type, Position position, File? photo,
      {PhotoKind? kind, String? qrCode, String? method, void Function(int, int)? onRetry}) async {
    // The moment of the action: the photo was just taken. Read before any network wait.
    final requestId = const Uuid().v4();
    final item = await _capture(requestId, type, position, photo, kind, method);

    // Actions still waiting must reach the server first, or this one would arrive out of order.
    await flushOffline();
    if (waitingToSend > 0) {
      return _saveOffline(type, item, position, ApiException(tr('offlineTitle')));
    }

    final proof = await _proof(qrCode);
    final Map<String, dynamic> response;
    try {
      response = await withRetry(
        () async => Api.instance.post('/attendance/${type == 'check_in' ? 'check-in' : 'check-out'}', data: FormData.fromMap({
          ...LocationHelper.toJson(position),
          ...proof,
          'client_request_id': requestId,
          if (method != null) 'method': method,
          if (photo != null) 'selfie': await MultipartFile.fromFile(photo.path, filename: kind == PhotoKind.office ? 'office.jpg' : 'selfie.jpg'),
        })),
        onRetry: onRetry,
      );
    } on ApiException catch (e) {
      if (!e.isNetworkProblem) rethrow;
      return _saveOffline(type, item, position, e);
    }
    await _saveClock(response);
    await refresh();
    return null;
  }

  // --- Offline check-in / check-out ---

  static const _profileCacheKey = 'profile_cache';
  OfflineSync? _offline;
  int? _offlineUser;
  Timer? _syncTimer;

  /// Actions saved on this phone, not yet answered by the server.
  int get waitingToSend => _offline?.queue.items.length ?? 0;

  /// The latest action of today still waiting to be sent.
  OfflineItem? get queuedToday {
    final now = DateTime.now();
    for (final i in (_offline?.queue.items ?? const <OfflineItem>[]).reversed) {
      if (i.capturedAt.year == now.year && i.capturedAt.month == now.month && i.capturedAt.day == now.day) return i;
    }
    return null;
  }

  /// Today so far, waiting actions included: null (nothing yet), 'in' or 'out'.
  String? get dayState {
    final queued = queuedToday;
    if (queued != null) return queued.type == 'check_in' ? 'in' : 'out';
    final p = profile;
    if (p == null) return null;
    return p.checkedIn ? 'in' : (p.finishedToday ? 'out' : null);
  }

  /// Everything an offline action needs, taken at the moment of the action. Null when the phone can't give
  /// a trusted time (then nothing can be saved for later).
  Future<OfflineItem?> _capture(String requestId, String type, Position position, File? photo, PhotoKind? kind, String? method) async {
    if (!(profile?.offlineAllowed ?? false)) return null;
    try {
      final clock = await TrustedClock.read();
      final anchor = await ClockAnchorStore.latest().catchError((Object _) => null);
      return OfflineItem(
        clientRequestId: requestId,
        type: type,
        latitude: position.latitude,
        longitude: position.longitude,
        accuracy: position.accuracy,
        isMocked: position.isMocked,
        photoPath: photo?.path,
        photoKind: photo == null ? null : (kind == PhotoKind.office ? 'office' : 'selfie'),
        method: method,
        eventElapsedMs: clock.elapsedMs,
        eventBootId: clock.bootId,
        deviceWallTime: clock.wallTime,
        autoTimeEnabled: clock.autoTimeEnabled,
        gpsFixUtcMs: clock.gpsFixUtcMs,
        gpsFixElapsedMs: clock.gpsFixElapsedMs,
        anchor: anchor,
        capturedAt: clock.wallTime,
      );
    } catch (e) {
      debugPrint('Trusted clock unavailable: $e');
      return null;
    }
  }

  /// Saves the action for later, unless offline is off or the phone can already tell it would be refused.
  Future<String> _saveOffline(String type, OfflineItem? item, Position position, ApiException noConnection) async {
    final p = profile;
    final sync = await _offlineSync();
    if (p == null || !p.offlineAllowed || item == null || sync == null) throw noConnection;
    final block = offlineBlock(type: type, area: p.area, position: position, maxAccuracy: p.maxGpsAccuracy, dayState: dayState);
    if (block != null) throw ApiException(tr(block.key, block.args));

    await sync.queue.add(item);
    offline = true;
    _scheduleSync();
    unawaited(syncAutoCheckIn());
    notifyListeners();
    return tr(type == 'check_in' ? 'savedOffline' : 'savedOfflineOut');
  }

  /// This employee's waiting actions. Each employee has their own folder, so nothing is ever sent under someone else's name.
  Future<OfflineSync?> _offlineSync() async {
    final uid = profile?.userId ?? 0;
    if (uid == 0) return null;
    if (_offline != null && _offlineUser == uid) return _offline;
    final base = await getApplicationSupportDirectory();
    final queue = OfflineQueue(Directory('${base.path}/offline/$uid'));
    await queue.load();
    if (_offline != null && _offlineUser == uid) return _offline;
    _offlineUser = uid;
    return _offline = OfflineSync(queue, _sendOffline);
  }

  /// Sends what is waiting, oldest first. Returns true when the server answered at least one item.
  Future<bool> flushOffline() async {
    List<SyncResult> results = const [];
    try {
      final sync = await _offlineSync();
      if (sync != null && sync.queue.items.isNotEmpty) results = await sync.flush();
    } catch (e) {
      debugPrint('Offline sync failed: $e');
    }
    for (final r in results) {
      _notifyOfflineResult(r);
    }
    _scheduleSync();
    if (results.isNotEmpty) notifyListeners();
    return results.isNotEmpty;
  }

  Future<void> _flushAndRefresh() async {
    if (await flushOffline()) {
      try {
        await refresh();
      } catch (e) {
        debugPrint('Refresh after sync failed: $e');
      }
    }
  }

  /// Try again every minute while something waits.
  void _scheduleSync() {
    if (waitingToSend > 0) {
      _syncTimer ??= Timer.periodic(const Duration(seconds: 60), (_) => _flushAndRefresh());
    } else {
      _syncTimer?.cancel();
      _syncTimer = null;
    }
  }

  Future<Map<String, dynamic>> _sendOffline(OfflineItem i, ClockReading clock) async {
    final photo = i.photoPath == null ? null : File(i.photoPath!);
    final anchor = i.anchor;
    return Api.instance.post('/attendance/offline', data: FormData.fromMap({
      'client_request_id': i.clientRequestId,
      'type': i.type,
      if (i.method != null) 'method': i.method,
      'latitude': i.latitude,
      'longitude': i.longitude,
      if (i.accuracy != null) 'accuracy': i.accuracy,
      'is_mocked': i.isMocked ? 1 : 0,
      // A photo the system deleted is sent without: the server then applies the photo rule.
      if (photo != null && await photo.exists())
        'photo': await MultipartFile.fromFile(photo.path, filename: i.photoKind == 'office' ? 'office.jpg' : 'selfie.jpg'),
      if (i.photoKind != null) 'photo_kind': i.photoKind,
      'event_elapsed_ms': i.eventElapsedMs,
      if (i.eventBootId != null) 'event_boot_id': i.eventBootId,
      'sync_elapsed_ms': clock.elapsedMs,
      if (clock.bootId != null) 'sync_boot_id': clock.bootId,
      'device_wall_time': i.deviceWallTime.toUtc().toIso8601String(),
      if (i.autoTimeEnabled != null) 'auto_time_enabled': i.autoTimeEnabled! ? 1 : 0,
      if (i.gpsFixUtcMs != null) 'gps_fix_utc_ms': i.gpsFixUtcMs,
      if (i.gpsFixElapsedMs != null) 'gps_fix_elapsed_ms': i.gpsFixElapsedMs,
      if (anchor != null)
        'anchor': {
          'server_time': anchor.serverTime,
          'token': anchor.token,
          'elapsed_ms': anchor.elapsedMs,
          if (anchor.bootId != null) 'boot_id': anchor.bootId,
        },
    }));
  }

  /// Tell the employee about an item the server refused or passed to an admin.
  void _notifyOfflineResult(SyncResult r) {
    if (r.status == 'applied') return;
    final action = tr(r.item.type == 'check_in' ? 'actionCheckIn' : 'actionCheckOut');
    final when = L10n.instance.time(r.item.capturedAt);
    final id = Notifications.infoId + 100 + (r.item.clientRequestId.hashCode & 0x3ff);
    if (r.status == 'rejected') {
      // The server also sends a push for a refusal: show ours only when push is not set up.
      if (PushService.available) return;
      Notifications.show(id, tr('offlineRefusedTitle', {'action': action}),
          tr('offlineRefusedBody', {'action': action, 't': when, 'reason': offlineReason(r.rejectCode)}),
          payload: 'notifications');
    } else {
      Notifications.show(id, tr('offlineReviewTitle', {'action': action}), tr('offlineReviewBody', {'action': action, 't': when}),
          payload: 'notifications');
    }
  }

  Future<void> _cacheProfile(Map<String, dynamic> response) async {
    try {
      await (await SharedPreferences.getInstance()).setString(_profileCacheKey, jsonEncode(response));
    } catch (e) {
      debugPrint('Profile not cached: $e');
    }
  }

  /// The last profile seen online. Yesterday's day and old alerts are dropped: they no longer apply.
  Future<void> _loadCachedProfile() async {
    final raw = (await SharedPreferences.getInstance()).getString(_profileCacheKey);
    if (raw == null) return;
    try {
      final json = jsonDecode(raw) as Map<String, dynamic>;
      final today = json['today'];
      final now = DateTime.now();
      final todayKey = '${now.year.toString().padLeft(4, '0')}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';
      if (today is Map && !('${today['work_date']}').startsWith(todayKey)) json['today'] = null;
      json['open_exit'] = null;
      json['pending_selfie'] = null;
      profile = Profile.fromJson(json);
      offline = true;
      unawaited(syncAutoCheckIn());
    } catch (e) {
      debugPrint('Cached profile unreadable: $e');
    }
  }

  // --- Automatic check-in ---

  ArrivalWatcher? _arrival;

  /// Automatic mode is on but location "all the time" is not granted: the home screen asks for it.
  bool autoNeedsPermission = false;

  /// True while the phone is watching for the employee's arrival.
  bool get autoWatching => _arrival?.running ?? false;

  /// Starts or stops watching for arrival to match the profile, the waiting actions and the permission.
  Future<void> syncAutoCheckIn() async {
    final p = profile;
    final applies = p != null && autoCheckInApplies(p, dayState);
    final before = (autoWatching, autoNeedsPermission);
    // Stop at once, before any wait (see refresh).
    if (!applies) _stopArrival();
    final needsPermission = applies && !await LocationHelper.hasAlwaysPermission().catchError((Object _) => false);
    if (!applies || needsPermission) {
      _stopArrival();
    } else if (!autoWatching) {
      _arrival = ArrivalWatcher(
        positions: LocationHelper.arrivalStream(),
        area: p.area!,
        opensAt: p.shift!.checkInOpensAt!,
        closesAt: p.shift!.endsAt!,
        maxAccuracy: p.maxGpsAccuracy,
        checkIn: _autoCheckIn,
      )..start();
    }
    autoNeedsPermission = needsPermission;
    if (before != (autoWatching, autoNeedsPermission)) notifyListeners();
  }

  void _stopArrival() {
    _arrival?.stop();
    _arrival = null;
  }

  /// The watcher's single check-in: no photo in automatic mode. Saved for later like a manual one when offline.
  Future<bool> _autoCheckIn(Position position) async {
    try {
      final saved = await _attend('check_in', position, null, method: 'auto');
      await Notifications.show(Notifications.infoId, tr('autoCheckedInTitle'), saved ?? tr('msgCheckedIn'), payload: 'home');
      return true;
    } on ApiException catch (e) {
      // The admin switched back to manual: refreshing stops the watcher.
      if (e.code == 'auto_mode_off') await refreshQuietly();
      return false;
    }
  }

  Future<String> submitExitReason(int exitId, String reason) async {
    await Api.instance.post('/exits/$exitId/reason', data: {'reason': reason});
    await refresh();
    return tr('msgReasonSent');
  }

  Future<String> submitSelfie(int requestId, File photo, bool livenessPassed) async {
    Position? position;
    try {
      position = await LocationHelper.current();
    } catch (_) {
      position = Tracker.instance.lastPosition;
    }
    if (position == null) {
      throw ApiException(tr('noPosition'));
    }

    await Api.instance.post('/selfies/$requestId', data: FormData.fromMap({
      ...LocationHelper.toJson(position),
      'liveness_passed': livenessPassed ? 1 : 0,
      'photo': await MultipartFile.fromFile(photo.path, filename: 'selfie.jpg'),
    }));
    await Notifications.cancel(Notifications.selfieId);
    await refresh();
    return tr('msgSelfieSent');
  }

  /// One page of the notification list. Page 1 also updates the unread count on the bell.
  Future<NotificationPage> notifications(int page) async {
    final result = NotificationPage.fromJson(await Api.instance.get('/notifications', query: {'page': page}));
    if (page == 1 && profile != null) {
      profile!.unreadNotifications = result.unreadCount;
      notifyListeners();
    }
    return result;
  }

  Future<void> markNotificationsRead() async {
    await Api.instance.post('/notifications/read-all');
    profile?.unreadNotifications = 0;
    notifyListeners();
  }

  Future<Map<String, dynamic>> history(String month) => Api.instance.get('/attendance/history', query: {'month': month});

  Future<List<AreaExitInfo>> exits() async {
    final res = await Api.instance.get('/exits');
    return ((res['data'] as List?) ?? const []).map((e) => AreaExitInfo.fromJson(e as Map<String, dynamic>)).toList();
  }

  // --- Requests: leave, permission, field work, corrections ---

  Future<({List<EmployeeRequest> items, LeaveBalance balance})> requests() async {
    final res = await Api.instance.get('/requests');
    return (
      items: (res['data'] as List).map((e) => EmployeeRequest.fromJson(e as Map<String, dynamic>)).toList(),
      balance: LeaveBalance.fromJson(res['balance'] as Map<String, dynamic>),
    );
  }

  Future<String> sendRequest(Map<String, dynamic> fields, File? attachment) async {
    await Api.instance.post('/requests', data: FormData.fromMap({
      ...fields,
      if (attachment != null) 'attachment': await MultipartFile.fromFile(attachment.path, filename: attachment.path.split(RegExp(r'[\\/]')).last),
    }));
    return tr('msgRequestSent');
  }

  Future<String> cancelRequest(int id) async {
    await Api.instance.post('/requests/$id/cancel');
    return tr('msgRequestCancelled');
  }

  // --- Stats, team, password ---

  Future<MonthStats> stats(String month) async =>
      MonthStats.fromJson(await Api.instance.get('/stats', query: {'month': month, 'lang': L10n.instance.lang}));

  Future<({List<TeamMember> members, int pendingRequests})> team() async {
    final res = await Api.instance.get('/team');
    return (
      members: (res['data'] as List).map((e) => TeamMember.fromJson(e as Map<String, dynamic>)).toList(),
      pendingRequests: (res['pending_requests'] as num?)?.toInt() ?? 0,
    );
  }

  Future<String> changePassword(String current, String next) async {
    await Api.instance.put('/me/password', data: {'current_password': current, 'password': next, 'password_confirmation': next});
    return tr('msgPasswordChanged');
  }
}
