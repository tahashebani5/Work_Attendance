import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';

import '../config.dart';
import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../services/device_identity.dart';
import '../services/location.dart';
import '../services/notifications.dart';
import '../services/push.dart';
import '../services/tracker.dart';

class AppState extends ChangeNotifier {
  AppState() {
    Tracker.instance.onServerUpdate = _onTrackerResponse;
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
  Future<Position> positionForAttendance() async {
    final area = profile?.area;
    if (area == null) {
      throw ApiException(tr('noArea'));
    }
    final position = await LocationHelper.current();
    if (position.isMocked) {
      throw ApiException(tr('fakeGps'));
    }
    if (!LocationHelper.isInside(area, position)) {
      final d = LocationHelper.distanceTo(area, position).round();
      throw ApiException(tr('tooFar', {'n': d, 'place': area.name}));
    }
    return position;
  }

  Future<String> checkIn(Position position, File selfie) async {
    await Api.instance.post('/attendance/check-in', data: FormData.fromMap({
      ...LocationHelper.toJson(position),
      'selfie': await MultipartFile.fromFile(selfie.path, filename: 'selfie.jpg'),
    }));
    await refresh();
    final today = profile?.today;
    return today != null && today.isLate ? tr('msgCheckedInLate', {'n': today.lateMinutes}) : tr('msgCheckedIn');
  }

  Future<String> checkOut(Position position, File? selfie) async {
    await Api.instance.post('/attendance/check-out', data: FormData.fromMap({
      ...LocationHelper.toJson(position),
      if (selfie != null) 'selfie': await MultipartFile.fromFile(selfie.path, filename: 'selfie.jpg'),
    }));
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

  Future<Map<String, dynamic>> history(String month) => Api.instance.get('/attendance/history', query: {'month': month});
}
