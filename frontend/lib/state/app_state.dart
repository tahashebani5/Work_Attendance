import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import 'package:uuid/uuid.dart';

import '../config.dart';
import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../services/device_identity.dart';
import '../services/device_security.dart';
import '../services/location.dart';
import '../services/notifications.dart';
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
      } catch (e) {
        debugPrint('Boot refresh failed: $e');
      }
    }
    booting = false;
    notifyListeners();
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
    } on ApiException catch (e) {
      if (e.isNetworkProblem) {
        offline = true;
        notifyListeners();
      }
      if (e.isAuthProblem && profile != null) await _clearSession();
      rethrow;
    }
    _syncTracker();
    _maybeNotifySelfie(profile?.pendingSelfie);
    notifyListeners();
  }

  /// Refresh without throwing (pull-to-refresh, app resumed, "Try again").
  Future<void> refreshQuietly() async {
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
    final position = await LocationHelper.current();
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
  Future<String> checkIn(Position position, File? photo, {PhotoKind? kind, String? qrCode, void Function(int, int)? onRetry}) async {
    final requestId = const Uuid().v4();
    final proof = await _proof(qrCode);
    final response = await withRetry(
      () async => Api.instance.post('/attendance/check-in', data: FormData.fromMap({
        ...LocationHelper.toJson(position),
        ...proof,
        'client_request_id': requestId,
        if (photo != null) 'selfie': await MultipartFile.fromFile(photo.path, filename: kind == PhotoKind.office ? 'office.jpg' : 'selfie.jpg'),
      })),
      onRetry: onRetry,
    );
    await _saveClock(response);
    await refresh();
    final today = profile?.today;
    return today != null && today.isLate ? tr('msgCheckedInLate', {'n': today.lateMinutes}) : tr('msgCheckedIn');
  }

  Future<String> checkOut(Position position, File? photo, {PhotoKind? kind, String? qrCode, void Function(int, int)? onRetry}) async {
    // Reports saved while offline go first, so the day's exits are complete.
    await PingQueue.flush().catchError((Object _) {});
    final requestId = const Uuid().v4();
    final proof = await _proof(qrCode);
    final response = await withRetry(
      () async => Api.instance.post('/attendance/check-out', data: FormData.fromMap({
        ...LocationHelper.toJson(position),
        ...proof,
        'client_request_id': requestId,
        if (photo != null) 'selfie': await MultipartFile.fromFile(photo.path, filename: kind == PhotoKind.office ? 'office.jpg' : 'selfie.jpg'),
      })),
      onRetry: onRetry,
    );
    await _saveClock(response);
    await refresh();
    return tr('msgCheckedOut');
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
