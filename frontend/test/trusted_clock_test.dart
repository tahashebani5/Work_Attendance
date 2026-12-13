import 'package:attendance_app/services/trusted_clock.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const channel = MethodChannel('attendance/clock');

  void answer(Map<String, Object?> values) {
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, (call) async {
      expect(call.method, 'read');
      return values;
    });
  }

  tearDown(() => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, null));

  test('read maps the native values', () async {
    answer({'elapsedMs': 1234, 'bootId': '7', 'autoTimeEnabled': false, 'gpsFixUtcMs': 1765700000000, 'gpsFixElapsedMs': 1200});

    final r = await TrustedClock.read();
    expect(r.elapsedMs, 1234);
    expect(r.bootId, '7');
    expect(r.autoTimeEnabled, isFalse);
    expect(r.gpsFixUtcMs, 1765700000000);
    expect(r.gpsFixElapsedMs, 1200);
    expect(DateTime.now().difference(r.wallTime).inSeconds.abs(), lessThan(5));
  });

  test('missing values stay null', () async {
    answer({'elapsedMs': 99, 'bootId': null});

    final r = await TrustedClock.read();
    expect(r.elapsedMs, 99);
    expect(r.bootId, isNull);
    expect(r.autoTimeEnabled, isNull);
    expect(r.gpsFixUtcMs, isNull);
    expect(r.gpsFixElapsedMs, isNull);
  });

  test('anchor store keeps the latest signed clock with the reading', () async {
    SharedPreferences.setMockInitialValues({});
    answer({'elapsedMs': 5000, 'bootId': '7'});

    expect(await ClockAnchorStore.latest(), isNull);
    await ClockAnchorStore.save({'server_time': '2026-12-14T08:30:00+02:00', 'token': 'abc'});

    final a = (await ClockAnchorStore.latest())!;
    expect(a.serverTime, '2026-12-14T08:30:00+02:00');
    expect(a.token, 'abc');
    expect(a.elapsedMs, 5000);
    expect(a.bootId, '7');
    expect(a.toJson(), {'server_time': '2026-12-14T08:30:00+02:00', 'token': 'abc', 'elapsed_ms': 5000, 'boot_id': '7'});
  });
}
