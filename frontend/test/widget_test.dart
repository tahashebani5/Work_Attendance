import 'package:attendance_app/models.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('profile parses the /me response', () {
    final p = Profile.fromJson({
      'user': {'name': 'Demo', 'employee_code': 'E1', 'job_title': null},
      'work_location': {'id': 1, 'name': 'Office', 'latitude': 32.8872, 'longitude': 13.1913, 'radius_meters': 150},
      'shift': {'name': 'Day', 'start_time': '08:00', 'end_time': '16:00', 'grace_minutes': 15, 'works_today': true},
      'today': null,
      'open_exit': null,
      'pending_selfie': null,
      'settings': {'tracking_enabled': true, 'selfie_interval_minutes': 60, 'ping_interval_minutes': 10},
    });

    expect(p.area!.radius, 150);
    expect(p.checkedIn, isFalse);
    expect(p.selfieIntervalMinutes, 60);
  });
}
