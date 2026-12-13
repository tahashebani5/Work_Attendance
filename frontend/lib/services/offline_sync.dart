import 'package:geolocator/geolocator.dart';

import '../i18n.dart';
import '../models.dart';
import 'api.dart';
import 'location.dart';
import 'offline_queue.dart';
import 'trusted_clock.dart';

class SyncResult {
  SyncResult(this.item, this.status, this.rejectCode);

  final OfflineItem item;

  /// applied | pending_review | rejected
  final String status;
  final String? rejectCode;
}

/// Sends queued offline items, oldest first. Every answer from the server (applied, refused or sent to an admin)
/// takes the item off the queue; no answer stops the run and keeps the rest for next time.
/// A resend after a crash is safe: the server recognises the request id and returns its first answer.
class OfflineSync {
  OfflineSync(this.queue, this.send, {Future<ClockReading> Function()? readClock}) : _readClock = readClock ?? TrustedClock.read;

  final OfflineQueue queue;
  final Future<Map<String, dynamic>> Function(OfflineItem item, ClockReading syncClock) send;
  final Future<ClockReading> Function() _readClock;
  bool _running = false;

  bool get running => _running;

  Future<List<SyncResult>> flush() async {
    if (_running) return const [];
    _running = true;
    final results = <SyncResult>[];
    try {
      for (final item in List.of(queue.items)) {
        // Read right before sending: the server measures the time since capture from this.
        final clock = await _readClock();
        Map<String, dynamic> answer;
        try {
          answer = await send(item, clock);
        } on ApiException catch (e) {
          if (_tryLater(e)) break;
          // The server will never accept this request (it is malformed): drop it instead of retrying forever.
          answer = {'status': 'rejected', 'reject_code': e.code ?? 'invalid'};
        }
        await queue.remove(item.clientRequestId);
        results.add(SyncResult(item, answer['status'] as String? ?? 'rejected', answer['reject_code'] as String?));
      }
    } finally {
      _running = false;
    }
    return results;
  }

  /// No answer, signed out, an unapproved phone, too many requests or a server error: try again later.
  static bool _tryLater(ApiException e) => e.isNetworkProblem || e.isAuthProblem || e.status == 403 || e.status == 429 || (e.status ?? 500) >= 500;
}

/// Why an action can't be saved for later: an i18n key and its values.
class OfflineBlock {
  OfflineBlock(this.key, [this.args = const {}]);

  final String key;
  final Map<String, Object> args;
}

/// What the phone can already tell would be refused, so it is never saved for later.
/// [dayState] combines the server's last answer and the waiting items: null (nothing yet today), 'in' or 'out'.
/// QR codes and field work don't apply offline: the position must be inside the area.
OfflineBlock? offlineBlock({
  required String type,
  required WorkArea? area,
  required Position position,
  required double maxAccuracy,
  required String? dayState,
}) {
  if (area == null) return OfflineBlock('noArea');
  if (position.isMocked) return OfflineBlock('fakeGps');
  if (position.accuracy > maxAccuracy) return OfflineBlock('weakGps');
  // Strict, like the server: no allowance for GPS accuracy.
  final outside = LocationHelper.distanceOutside(area, position);
  if (outside > 0) return OfflineBlock('tooFar', {'n': outside.ceil(), 'place': area.name});
  if (type == 'check_in' && dayState != null) return OfflineBlock('alreadyCheckedIn');
  if (type == 'check_out' && dayState != 'in') return OfflineBlock('noOpenDay');
  return null;
}

/// The server's refusal code in the employee's words.
String offlineReason(String? code) => switch (code) {
      'mock_location' => tr('offlineReasonMock'),
      'low_accuracy' => tr('offlineReasonAccuracy'),
      'outside_area' => tr('offlineReasonOutside'),
      'no_location' => tr('noArea'),
      'photo_required' => tr('offlineReasonPhoto'),
      'too_early' => tr('offlineReasonEarly'),
      'shift_ended' => tr('offlineReasonEnded'),
      'not_work_day' => tr('offlineReasonDayOff'),
      'admin_rejected' => tr('offlineReasonAdmin'),
      _ => tr('offlineReasonOther'),
    };
