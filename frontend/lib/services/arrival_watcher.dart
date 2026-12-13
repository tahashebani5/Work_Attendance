import 'dart:async';

import 'package:geolocator/geolocator.dart';

import '../models.dart';
import 'location.dart';

/// Automatic mode: checks the employee in once, on the first good position inside the work area
/// during the check-in window. Positions are only compared with the area: none is stored or sent,
/// except the one used for the check-in itself (no route is kept).
class ArrivalWatcher {
  ArrivalWatcher({
    required this.positions,
    required this.area,
    required this.opensAt,
    required this.closesAt,
    required this.maxAccuracy,
    required this.checkIn,
    DateTime Function()? now,
  }) : _now = now ?? DateTime.now;

  final Stream<Position> positions;
  final WorkArea area;
  final DateTime opensAt;
  final DateTime closesAt;
  final double maxAccuracy;

  /// True when the server recorded (or saved for later) the check-in; false to keep watching.
  final Future<bool> Function(Position) checkIn;
  final DateTime Function() _now;

  StreamSubscription<Position>? _sub;
  bool _busy = false;
  bool _done = false;

  bool get done => _done;
  bool get running => _sub != null;

  void start() {
    if (_sub != null || _done) return;
    _sub = positions.listen(_onPosition, onError: (Object _) {});
  }

  void stop() {
    _sub?.cancel();
    _sub = null;
  }

  Future<void> _onPosition(Position p) async {
    if (_busy || _done || !_accepts(p)) return;
    _busy = true;
    try {
      if (await checkIn(p)) {
        _done = true;
        stop();
      }
    } catch (_) {
      // No answer or a refusal: try again on the next position.
    } finally {
      _busy = false;
    }
  }

  bool _accepts(Position p) {
    final now = _now();
    if (now.isBefore(opensAt) || !now.isBefore(closesAt)) return false;
    if (p.isMocked || p.accuracy > maxAccuracy) return false;
    // Strict, like the server: inside the area itself.
    return LocationHelper.distanceOutside(area, p) <= 0;
  }
}

/// Automatic check-in applies right now: auto mode, a working day of the shift with an area,
/// and nothing recorded today, online or waiting on the phone ([dayState], see AppState.dayState).
bool autoCheckInApplies(Profile p, String? dayState) {
  final shift = p.shift;
  return p.attendanceMode == 'auto' &&
      p.dayStatus == 'work' &&
      shift != null &&
      shift.worksToday &&
      shift.checkInOpensAt != null &&
      shift.endsAt != null &&
      p.area != null &&
      p.today == null &&
      dayState == null;
}
