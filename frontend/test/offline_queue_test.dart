import 'dart:io';

import 'package:attendance_app/services/offline_queue.dart';
import 'package:flutter_test/flutter_test.dart';

OfflineItem item(String id, {String type = 'check_in', String? photoPath, DateTime? at}) => OfflineItem(
      clientRequestId: id,
      type: type,
      latitude: 32.8872,
      longitude: 13.1913,
      accuracy: 10,
      isMocked: false,
      photoPath: photoPath,
      photoKind: photoPath == null ? null : 'selfie',
      eventElapsedMs: 1000,
      eventBootId: '7',
      deviceWallTime: at ?? DateTime(2026, 12, 14, 8, 5),
      autoTimeEnabled: true,
      capturedAt: at ?? DateTime(2026, 12, 14, 8, 5),
    );

void main() {
  late Directory dir;

  setUp(() => dir = Directory.systemTemp.createTempSync('offline_queue_test'));
  tearDown(() => dir.deleteSync(recursive: true));

  test('items survive a reload in capture order', () async {
    final q = OfflineQueue(dir);
    await q.load();
    await q.add(item('a'));
    await q.add(item('b', type: 'check_out'));

    final again = OfflineQueue(dir);
    await again.load();
    expect(again.items.map((i) => i.clientRequestId), ['a', 'b']);
    expect(again.items.last.type, 'check_out');
    expect(again.items.first.eventBootId, '7');
  });

  test('the photo is copied in and deleted on remove', () async {
    final original = File('${dir.path}/camera.jpg')..writeAsBytesSync([1, 2, 3]);
    final q = OfflineQueue(dir);
    await q.load();
    await q.add(item('a', photoPath: original.path));

    final kept = File(q.items.single.photoPath!);
    expect(kept.existsSync(), isTrue);
    expect(kept.path, isNot(original.path));

    await q.remove('a');
    expect(kept.existsSync(), isFalse);
    expect(q.items, isEmpty);
  });

  test('a write cut off half-way does not corrupt the queue', () async {
    final q = OfflineQueue(dir);
    await q.load();
    await q.add(item('a'));
    // A crash while writing leaves a broken temp file next to the real one.
    File('${dir.path}/offline_queue.json.tmp').writeAsStringSync('[{"client_request_id": "b", "ty');

    final again = OfflineQueue(dir);
    await again.load();
    expect(again.items.map((i) => i.clientRequestId), ['a']);
  });

  test('the day\'s state follows the latest queued action of that day', () async {
    final q = OfflineQueue(dir);
    await q.load();
    final day = DateTime(2026, 12, 14, 12);
    expect(q.queuedDayState(day), isNull);

    await q.add(item('a', at: DateTime(2026, 12, 14, 8, 5)));
    expect(q.queuedDayState(day), 'in');

    await q.add(item('b', type: 'check_out', at: DateTime(2026, 12, 14, 16)));
    expect(q.queuedDayState(day), 'out');
    expect(q.queuedDayState(DateTime(2026, 12, 15, 8)), isNull);
  });

  test('a queued check-in counts for its day only', () async {
    final q = OfflineQueue(dir);
    await q.load();
    await q.add(item('a', at: DateTime(2026, 12, 14, 8, 5)));

    expect(q.pendingCheckInToday(DateTime(2026, 12, 14, 12)), isTrue);
    expect(q.pendingCheckInToday(DateTime(2026, 12, 15, 8)), isFalse);
  });
}
