import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../i18n.dart';
import '../models.dart';
import 'api.dart';
import 'location.dart';
import 'notifications.dart';

/// Watches the employee's location while checked in.
/// - Alerts right away (local notification) when they leave the work area.
/// - Reports exits/returns and regular pings to the server (the server is the final judge).
/// On Android it runs as a foreground service (fixed notification) so it keeps working in the background.
class Tracker extends ChangeNotifier {
  Tracker._();

  static final Tracker instance = Tracker._();

  /// Server answer to every location report (used by AppState).
  void Function(Map<String, dynamic> response)? onServerUpdate;

  StreamSubscription<Position>? _subscription;
  Timer? _timer;
  WorkArea? _area;
  Duration _pingInterval = const Duration(minutes: 10);
  DateTime? _lastSentAt;
  int _outsideReadings = 0;
  bool _reportedOutside = false;

  Position? lastPosition;
  double? distance;
  bool? inside;

  bool get running => _subscription != null;

  /// True while a one-time position read (before check-in) is running.
  bool peeking = false;

  /// Reads the position once, to show the distance before check-in.
  Future<void> peek(WorkArea? area) async {
    if (area == null || running || peeking) return;
    peeking = true;
    notifyListeners();
    try {
      await LocationHelper.ensurePermission();
      final p = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 20)),
      );
      lastPosition = p;
      distance = LocationHelper.distanceTo(area, p);
      inside = LocationHelper.isInside(area, p);
    } catch (e) {
      debugPrint('Could not read location: $e');
    } finally {
      peeking = false;
      notifyListeners();
    }
  }

  Future<void> start({required WorkArea area, required Duration pingInterval}) async {
    _area = area;
    _pingInterval = pingInterval;
    if (running) return;

    await LocationHelper.ensurePermission();

    final LocationSettings settings;
    if (Platform.isAndroid) {
      settings = AndroidSettings(
        accuracy: LocationAccuracy.high,
        distanceFilter: 10,
        intervalDuration: const Duration(seconds: 30),
        foregroundNotificationConfig: ForegroundNotificationConfig(
          notificationTitle: tr('trackingTitle'),
          notificationText: tr('trackingBody'),
          enableWakeLock: true,
          setOngoing: true,
        ),
      );
    } else if (Platform.isIOS) {
      settings = AppleSettings(
        accuracy: LocationAccuracy.high,
        activityType: ActivityType.other,
        distanceFilter: 10,
        pauseLocationUpdatesAutomatically: false,
        showBackgroundLocationIndicator: true,
        allowBackgroundLocationUpdates: true,
      );
    } else {
      settings = const LocationSettings(accuracy: LocationAccuracy.high, distanceFilter: 10);
    }

    _subscription = Geolocator.getPositionStream(locationSettings: settings).listen(
      _onPosition,
      onError: (Object e) => debugPrint('Location stream error: $e'),
    );

    // If the phone doesn't move, the stream is quiet: check on a timer too.
    _timer = Timer.periodic(const Duration(minutes: 1), (_) => _tick());
    notifyListeners();
  }

  Future<void> stop() async {
    await _subscription?.cancel();
    _subscription = null;
    _timer?.cancel();
    _timer = null;
    _outsideReadings = 0;
    _reportedOutside = false;
    inside = null;
    distance = null;
    await Notifications.cancel(Notifications.exitId);
    notifyListeners();
  }

  bool get _pingDue => _lastSentAt == null || DateTime.now().difference(_lastSentAt!) >= _pingInterval;

  void _onPosition(Position p) {
    final area = _area;
    if (area == null) return;

    lastPosition = p;
    distance = LocationHelper.distanceTo(area, p);
    final nowInside = LocationHelper.isInside(area, p);
    inside = nowInside;
    _outsideReadings = nowInside ? 0 : _outsideReadings + 1;
    notifyListeners();

    // Left the area: need 2 readings in a row, so a single GPS jump doesn't raise an alarm.
    if (!nowInside) {
      if (_outsideReadings < 2) return;
      if (!_reportedOutside) {
        _reportedOutside = true;
        Notifications.show(
          Notifications.exitId,
          tr('notifLeftTitle'),
          tr('notifLeftBody'),
          payload: 'exit',
        );
        _send(p, 'geofence_exit');
        return;
      }
    }

    // Came back.
    if (nowInside && _reportedOutside) {
      _reportedOutside = false;
      Notifications.cancel(Notifications.exitId);
      _send(p, 'geofence_enter');
      return;
    }

    if (_pingDue) _send(p, 'ping');
  }

  Future<void> _tick() async {
    if (!_pingDue) return;
    try {
      final p = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 30)),
      );
      _onPosition(p);
    } catch (e) {
      debugPrint('Could not read location: $e');
      final last = lastPosition;
      if (last != null) _send(last, 'ping');
    }
  }

  Future<void> _send(Position p, String source) async {
    _lastSentAt = DateTime.now();
    final report = {...LocationHelper.toJson(p), 'source': source};
    try {
      await PingQueue.flush();
      final response = await Api.instance.post('/location/ping', data: report);
      onServerUpdate?.call(response);
    } on ApiException catch (e) {
      debugPrint('Location report failed: $e');
      if (e.isNetworkProblem) {
        // No internet: keep the report on the phone and send it later, with its real time.
        await PingQueue.add(report);
      }
    } catch (e) {
      debugPrint('Location report failed: $e');
    }
  }
}

/// Location reports made without internet, sent in order once the connection is back.
/// The server marks them "sent late" and still uses their real time for exits and returns.
class PingQueue {
  static const _key = 'ping_queue';
  static const _max = 300;
  static bool _flushing = false;

  static Future<int> count() async => (await SharedPreferences.getInstance()).getStringList(_key)?.length ?? 0;

  static Future<void> add(Map<String, dynamic> report) async {
    final prefs = await SharedPreferences.getInstance();
    final list = prefs.getStringList(_key) ?? [];
    list.add(jsonEncode(report));
    // Keep the newest ones when the phone stays offline for a very long time.
    await prefs.setStringList(_key, list.length > _max ? list.sublist(list.length - _max) : list);
  }

  static Future<void> clear() async => (await SharedPreferences.getInstance()).remove(_key);

  /// Sends what is waiting, oldest first. Stops at the first network error.
  static Future<void> flush() async {
    if (_flushing) return;
    _flushing = true;
    try {
      final prefs = await SharedPreferences.getInstance();
      var list = prefs.getStringList(_key) ?? [];
      while (list.isNotEmpty) {
        final report = jsonDecode(list.first) as Map<String, dynamic>;
        try {
          await Api.instance.post('/location/ping', data: {...report, 'sent_late': 1});
        } on ApiException catch (e) {
          if (e.isNetworkProblem) return;
          // Refused by the server (e.g. day already closed): drop it.
        }
        list = list.sublist(1);
        await prefs.setStringList(_key, list);
      }
    } finally {
      _flushing = false;
    }
  }
}
