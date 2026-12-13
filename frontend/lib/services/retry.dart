import 'api.dart';

/// Runs [call] again when the server did not answer (weak or no connection), waiting [delays] between tries.
/// A server answer (an error with a status) is never retried: it is the real result.
Future<T> withRetry<T>(
  Future<T> Function() call, {
  List<Duration> delays = const [Duration(seconds: 2), Duration(seconds: 5), Duration(seconds: 10)],
  void Function(int attempt, int total)? onRetry,
}) async {
  for (var attempt = 0;; attempt++) {
    try {
      return await call();
    } on ApiException catch (e) {
      if (!e.isNetworkProblem || attempt >= delays.length) rethrow;
      onRetry?.call(attempt + 1, delays.length);
      await Future<void>.delayed(delays[attempt]);
    }
  }
}
