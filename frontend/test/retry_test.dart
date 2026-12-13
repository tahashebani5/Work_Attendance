import 'package:attendance_app/services/api.dart';
import 'package:attendance_app/services/retry.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const fast = [Duration.zero, Duration.zero];

  test('retries no-answer failures, then succeeds', () async {
    var calls = 0;
    final retries = <List<int>>[];
    final result = await withRetry(() async {
      calls++;
      if (calls < 3) throw ApiException('offline');
      return 'ok';
    }, delays: fast, onRetry: (attempt, total) => retries.add([attempt, total]));

    expect(result, 'ok');
    expect(calls, 3);
    expect(retries, [
      [1, 2],
      [2, 2],
    ]);
  });

  test('a server answer is not retried', () async {
    var calls = 0;
    await expectLater(
      withRetry(() async {
        calls++;
        throw ApiException('outside', code: 'outside_area', status: 422);
      }, delays: fast),
      throwsA(isA<ApiException>().having((e) => e.status, 'status', 422)),
    );
    expect(calls, 1);
  });

  test('gives up after the last delay', () async {
    var calls = 0;
    await expectLater(
      withRetry<void>(() async {
        calls++;
        throw ApiException('offline');
      }, delays: fast),
      throwsA(isA<ApiException>()),
    );
    expect(calls, 3);
  });
}
