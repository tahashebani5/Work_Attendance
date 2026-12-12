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

  static Future<Position> current() async {
    await ensurePermission();
    return Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.best, timeLimit: Duration(seconds: 25)),
    );
  }

  static double distanceTo(WorkArea area, Position p) =>
      Geolocator.distanceBetween(area.latitude, area.longitude, p.latitude, p.longitude);

  /// Same rule as the server: a weak GPS reading near the edge still counts as inside.
  static bool isInside(WorkArea area, Position p) =>
      !p.isMocked && distanceTo(area, p) - math.min(p.accuracy, 100) <= area.radius;

  static Map<String, dynamic> toJson(Position p) => {
        'latitude': p.latitude,
        'longitude': p.longitude,
        'accuracy': p.accuracy,
        'is_mocked': p.isMocked ? 1 : 0,
        'recorded_at': p.timestamp.toUtc().toIso8601String(),
      };
}
