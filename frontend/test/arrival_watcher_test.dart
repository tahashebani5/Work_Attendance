import 'dart:async';

import 'package:attendance_app/models.dart';
import 'package:attendance_app/services/arrival_watcher.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';

void main() {
  final area = WorkArea(id: 1, name: 'Office', latitude: 32.8872, longitude: 13.1913, radius: 150);
  final day = DateTime(2026, 12, 14);
  late StreamController<Position> positions;
  late DateTime clock;
  late List<Completer<bool>> calls;
  late ArrivalWatcher watcher;

  Position fix({double north = 0, double accuracy = 10, bool mocked = false}) => Position(
        latitude: 32.8872 + north / 111320,
        longitude: 13.1913,
        timestamp: clock,
        accuracy: accuracy,
        altitude: 0,
        altitudeAccuracy: 0,
        heading: 0,
        headingAccuracy: 0,
        speed: 0,
        speedAccuracy: 0,
        isMocked: mocked,
      );

  Future<void> send(Position p, {String? at}) async {
    if (at != null) {
      final parts = at.split(':');
      clock = day.add(Duration(hours: int.parse(parts[0]), minutes: int.parse(parts[1])));
    }
    positions.add(p);
    await pumpEventQueue();
  }

  setUp(() {
    positions = StreamController<Position>();
    clock = day.add(const Duration(hours: 7, minutes: 1));
    calls = [];
    watcher = ArrivalWatcher(
      positions: positions.stream,
      area: area,
      opensAt: day.add(const Duration(hours: 7)),
      closesAt: day.add(const Duration(hours: 16)),
      maxAccuracy: 80,
      checkIn: (p) {
        final c = Completer<bool>();
        calls.add(c);
        return c.future;
      },
      now: () => clock,
    )..start();
  });

  tearDown(() async {
    watcher.stop();
    await positions.close();
  });

  test('ignores positions before the window', () async {
    await send(fix(), at: '06:30');
    expect(calls, isEmpty);

    await send(fix(), at: '07:01');
    expect(calls, hasLength(1));
  });

  test('ignores positions after the window', () async {
    await send(fix(), at: '16:00');
    expect(calls, isEmpty);
  });

  test('one request in flight', () async {
    await send(fix());
    await send(fix());
    expect(calls, hasLength(1));
  });

  test('skips outside, inaccurate and mocked fixes', () async {
    await send(fix(north: 500));
    await send(fix(accuracy: 120));
    await send(fix(mocked: true));
    expect(calls, isEmpty);

    await send(fix());
    expect(calls, hasLength(1));
  });

  test('stops after success, keeps watching after a refusal', () async {
    await send(fix());
    calls.single.complete(false);
    await pumpEventQueue();
    expect(watcher.done, isFalse);

    await send(fix());
    expect(calls, hasLength(2));
    calls.last.complete(true);
    await pumpEventQueue();
    expect(watcher.done, isTrue);

    await send(fix());
    expect(calls, hasLength(2));
  });

  test('a failing call counts as a refusal', () async {
    await send(fix());
    calls.single.completeError(StateError('network'));
    await pumpEventQueue();
    expect(watcher.done, isFalse);

    await send(fix());
    expect(calls, hasLength(2));
  });

  group('the watcher runs only when automatic check-in applies', () {
    Profile profile({String mode = 'auto', String dayStatus = 'work', bool worksToday = true, bool hasArea = true, bool withToday = false}) =>
        Profile.fromJson({
          'user': {'id': 5, 'name': 'Sara'},
          'settings': {'attendance_mode': mode},
          'day': {'status': dayStatus},
          'work_location': hasArea ? {'id': 1, 'name': 'Office', 'latitude': 32.8872, 'longitude': 13.1913, 'radius_meters': 150} : null,
          'shift': {
            'name': 'Day', 'start_time': '08:00', 'end_time': '16:00', 'grace_minutes': 15, 'works_today': worksToday,
            'check_in_opens_at': '2026-12-14T07:00:00+02:00', 'ends_at': '2026-12-14T16:00:00+02:00',
          },
          'today': withToday
              ? {'id': 1, 'work_date': '2026-12-14', 'check_in_at': '2026-12-14T08:05:00+02:00', 'status': 'on_time', 'is_open': true}
              : null,
        });

    test('auto mode, a work day, nothing recorded yet', () => expect(autoCheckInApplies(profile(), null), isTrue));
    test('manual mode', () => expect(autoCheckInApplies(profile(mode: 'manual'), null), isFalse));
    test('holiday or leave', () => expect(autoCheckInApplies(profile(dayStatus: 'holiday'), null), isFalse));
    test('not a shift day', () => expect(autoCheckInApplies(profile(worksToday: false), null), isFalse));
    test('no area', () => expect(autoCheckInApplies(profile(hasArea: false), null), isFalse));
    test('already checked in online', () => expect(autoCheckInApplies(profile(withToday: true), null), isFalse));
    test('a check-in waits on the phone', () => expect(autoCheckInApplies(profile(), 'in'), isFalse));
    test('reads the shift end', () => expect(profile().shift!.endsAt!.isAtSameMomentAs(DateTime.parse('2026-12-14T16:00:00+02:00')), isTrue));
  });
}

