import 'dart:io';
import 'dart:math' as math;

import 'package:geolocator/geolocator.dart';

import '../i18n.dart';
import '../models.dart';

class LocationProblem implements Exception {
  LocationProblem(this.message, {this.openSettings = false, this.serviceOff = false});

  final String message;
  final bool openSettings;

  /// GPS / location service is switched off on the phone.
  final bool serviceOff;

  @override
  String toString() => message;
}

class LocationHelper {
  static Future<void> ensurePermission() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      throw LocationProblem(tr('locationOffTitle'), serviceOff: true);
    }

    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied) {
      throw LocationProblem(tr('locationDenied'));
    }
    if (permission == LocationPermission.deniedForever) {
      throw LocationProblem(tr('locationBlockedText'), openSettings: true);
    }
  }

  /// Automatic check-in needs location "all the time". Asks once more when only "while using" is granted
  /// (iOS shows the upgrade prompt; Android 11+ only offers it in the app settings). True when granted.
  static Future<bool> ensureAlwaysPermission() async {
    if (!await Geolocator.isLocationServiceEnabled()) return false;
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied || permission == LocationPermission.whileInUse) {
      permission = await Geolocator.requestPermission();
    }
    return permission == LocationPermission.always;
  }

  static Future<bool> hasAlwaysPermission() async => await Geolocator.checkPermission() == LocationPermission.always;

  /// Positions for automatic check-in, also in the background. Only compared with the work area on the phone.
  static Stream<Position> arrivalStream() {
    final LocationSettings settings;
    if (Platform.isAndroid) {
      settings = AndroidSettings(
        accuracy: LocationAccuracy.high,
        distanceFilter: 25,
        intervalDuration: const Duration(seconds: 30),
        foregroundNotificationConfig: ForegroundNotificationConfig(
          notificationTitle: tr('autoWatchTitle'),
          notificationText: tr('autoWatchBody'),
          setOngoing: true,
        ),
      );
    } else if (Platform.isIOS) {
      settings = AppleSettings(
        accuracy: LocationAccuracy.high,
        activityType: ActivityType.other,
        distanceFilter: 25,
        pauseLocationUpdatesAutomatically: false,
        showBackgroundLocationIndicator: true,
        allowBackgroundLocationUpdates: true,
      );
    } else {
      settings = const LocationSettings(accuracy: LocationAccuracy.high, distanceFilter: 25);
    }
    return Geolocator.getPositionStream(locationSettings: settings);
  }

  /// [gpsProvider]: on Android, read from the GPS chip itself rather than the fused provider, so the phone keeps a
  /// GPS fix whose satellite time can check the time of an offline check-in.
  static Future<Position> current({bool gpsProvider = false}) async {
    await ensurePermission();
    return Geolocator.getCurrentPosition(
      locationSettings: gpsProvider && Platform.isAndroid
          ? AndroidSettings(accuracy: LocationAccuracy.high, forceLocationManager: true, timeLimit: const Duration(seconds: 25))
          : const LocationSettings(accuracy: LocationAccuracy.best, timeLimit: Duration(seconds: 25)),
    );
  }

  static double distanceTo(WorkArea area, Position p) =>
      Geolocator.distanceBetween(area.latitude, area.longitude, p.latitude, p.longitude);

  /// Metres outside the area (0 inside). Circle or drawn shape, same maths as the server.
  static double distanceOutside(WorkArea area, Position p) =>
      outsideBy(area, p.latitude, p.longitude);

  static double outsideBy(WorkArea area, double lat, double lng) {
    if (!area.hasPolygon) {
      return math.max(0, Geolocator.distanceBetween(area.latitude, area.longitude, lat, lng) - area.radius);
    }
    // Flat projection around the point, in metres; fine for areas of a few km.
    const r = 6371000.0;
    final k = math.cos(lat * math.pi / 180);
    final pts = area.polygon
        .map((c) => [(c[1] - lng) * math.pi / 180 * r * k, (c[0] - lat) * math.pi / 180 * r])
        .toList();

    var inside = false;
    for (var i = 0, j = pts.length - 1; i < pts.length; j = i++) {
      final xi = pts[i][0], yi = pts[i][1], xj = pts[j][0], yj = pts[j][1];
      if ((yi > 0) != (yj > 0) && 0 < (xj - xi) * (0 - yi) / (yj - yi) + xi) inside = !inside;
    }
    if (inside) return 0;

    var best = double.infinity;
    for (var i = 0, j = pts.length - 1; i < pts.length; j = i++) {
      final ax = pts[j][0], ay = pts[j][1], bx = pts[i][0], by = pts[i][1];
      final dx = bx - ax, dy = by - ay;
      final len = dx * dx + dy * dy;
      final t = len == 0 ? 0.0 : (((-ax) * dx + (-ay) * dy) / len).clamp(0.0, 1.0);
      final px = ax + t * dx, py = ay + t * dy;
      best = math.min(best, math.sqrt(px * px + py * py));
    }
    return best;
  }

  /// Same rule as the server: a weak GPS reading near the edge still counts as inside.
  static bool isInside(WorkArea area, Position p) =>
      !p.isMocked && distanceOutside(area, p) <= math.min(p.accuracy, 100);

  static Map<String, dynamic> toJson(Position p, {bool late = false}) => {
        if (late) 'sent_late': 1,
        'latitude': p.latitude,
        'longitude': p.longitude,
        'accuracy': p.accuracy,
        'is_mocked': p.isMocked ? 1 : 0,
        'recorded_at': p.timestamp.toUtc().toIso8601String(),
      };
}
