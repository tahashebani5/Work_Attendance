import 'dart:async';
import 'dart:io';

import 'package:attendance_app/models.dart';
import 'package:attendance_app/services/api.dart';
import 'package:attendance_app/services/offline_queue.dart';
import 'package:attendance_app/services/offline_sync.dart';
import 'package:attendance_app/services/trusted_clock.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:geolocator/geolocator.dart';

import 'offline_queue_test.dart' show item;

void main() {
  late Directory dir;
  late OfflineQueue queue;

  Future<ClockReading> clock() async => ClockReading(elapsedMs: 5000, bootId: '7', wallTime: DateTime.now());

  setUp(() async {
    dir = Directory.systemTemp.createTempSync('offline_sync_test');
    queue = OfflineQueue(dir);
    await queue.load();
    await queue.add(item('in'));
    await queue.add(item('out', type: 'check_out'));
  });
  tearDown(() => dir.deleteSync(recursive: true));

  test('sends in capture order', () async {
    final sent = <String>[];
    final results = await OfflineSync(queue, (i, c) async {
      sent.add(i.clientRequestId);
      expect(c.elapsedMs, 5000);
      return {'status': 'applied'};
    }, readClock: clock).flush();

    expect(sent, ['in', 'out']);
    expect(results.map((r) => r.status), ['applied', 'applied']);
    expect(queue.items, isEmpty);
  });

  test('stops on a network error and keeps the rest', () async {
    var calls = 0;
    await OfflineSync(queue, (i, c) async {
      if (++calls == 2) throw ApiException('offline');
      return {'status': 'applied'};
    }, readClock: clock).flush();

    expect(queue.items.map((i) => i.clientRequestId), ['out']);
  });

  test('removes items the server refused or sent to review', () async {
    final answers = [
      {'status': 'rejected', 'reject_code': 'outside_area'},
      {'status': 'pending_review'},
    ];
    final results = await OfflineSync(queue, (i, c) async => answers.removeAt(0), readClock: clock).flush();

    expect(queue.items, isEmpty);
    expect(results.first.rejectCode, 'outside_area');
    expect(results.last.status, 'pending_review');
  });

  test('a resend after a crash uses the same request id', () async {
    final sent = <String>[];
    // The server saved the item, but the app died before taking it off the queue.
    await expectLater(
      OfflineSync(queue, (i, c) async {
        sent.add(i.clientRequestId);
        throw StateError('app killed');
      }, readClock: clock).flush(),
      throwsStateError,
    );

    final reopened = OfflineQueue(dir);
    await reopened.load();
    await OfflineSync(reopened, (i, c) async {
      sent.add(i.clientRequestId);
      return {'status': 'applied'};
    }, readClock: clock).flush();

    expect(sent, ['in', 'in', 'out']);
  });

  test('a second flush while one runs does nothing', () async {
    final gate = Completer<void>();
    var calls = 0;
    final sync = OfflineSync(queue, (i, c) async {
      calls++;
      await gate.future;
      return {'status': 'applied'};
    }, readClock: clock);

    final first = sync.flush();
    expect(await sync.flush(), isEmpty);
    gate.complete();
    await first;
    expect(calls, 2);
  });

  test('a request the server can never accept is dropped, not retried forever', () async {
    final results = await OfflineSync(queue, (i, c) async {
      if (i.clientRequestId == 'in') throw ApiException('invalid', code: 'validation', status: 422);
      return {'status': 'applied'};
    }, readClock: clock).flush();

    expect(queue.items, isEmpty);
    expect(results.first.status, 'rejected');
  });

  group('saving for later is refused when the phone can already tell it will fail', () {
    final area = WorkArea(id: 1, name: 'Office', latitude: 32.8872, longitude: 13.1913, radius: 150);
    Position at({double north = 0, double accuracy = 10, bool mocked = false}) => Position(
          latitude: 32.8872 + north / 111320,
          longitude: 13.1913,
          timestamp: DateTime(2026, 12, 14, 8, 5),
          accuracy: accuracy,
          altitude: 0,
          altitudeAccuracy: 0,
          heading: 0,
          headingAccuracy: 0,
          speed: 0,
          speedAccuracy: 0,
          isMocked: mocked,
        );
    String? block(String type, Position p, {String? day, WorkArea? where}) =>
        offlineBlock(type: type, area: where ?? area, position: p, maxAccuracy: 80, dayState: day)?.key;

    test('a good check-in can be saved', () => expect(block('check_in', at()), isNull));
    test('no area', () => expect(offlineBlock(type: 'check_in', area: null, position: at(), maxAccuracy: 80, dayState: null)?.key, 'noArea'));
    test('fake location', () => expect(block('check_in', at(mocked: true)), 'fakeGps'));
    test('weak signal', () => expect(block('check_in', at(accuracy: 120)), 'weakGps'));
    test('outside the area, with the distance', () {
      final b = offlineBlock(type: 'check_in', area: area, position: at(north: 500), maxAccuracy: 80, dayState: null)!;
      expect(b.key, 'tooFar');
      expect(b.args['n'], greaterThan(300));
      expect(b.args['place'], 'Office');
    });
    test('second check-in the same day', () {
      expect(block('check_in', at(), day: 'in'), 'alreadyCheckedIn');
      expect(block('check_in', at(), day: 'out'), 'alreadyCheckedIn');
    });
    test('check-out needs an open day', () {
      expect(block('check_out', at()), 'noOpenDay');
      expect(block('check_out', at(), day: 'out'), 'noOpenDay');
      expect(block('check_out', at(), day: 'in'), isNull);
    });
  });
}
