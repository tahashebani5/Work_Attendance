import 'i18n.dart';
import 'models.dart';

/// Title and text of a notification in the app's language.
/// System notifications are translated from their type and data; announcements
/// (and any type this app version doesn't know) show the text from the server.
({String title, String body}) notificationText(AppNotification n) {
  final d = n.data;
  switch (n.type) {
    case 'selfie_request':
      return (title: tr('notifSelfieTitle'), body: tr('notifSelfieBody', {'n': n.intData('minutes') ?? 5}));
    case 'area_exit':
      return (title: tr('notifLeftTitle'), body: tr('notifLeftBody'));
    case 'area_exit_reminder':
      return (title: tr('notifReminderTitle'), body: tr('notifReminderBody'));
    case 'signal_lost':
      return (title: tr('notifSignalTitle'), body: tr('notifSignalBody'));
    case 'exit_reviewed':
      final note = d['note'];
      return (
        title: tr(d['decision'] == 'accepted' ? 'notifAcceptedTitle' : 'notifRejectedTitle'),
        body: note is String && note.trim().isNotEmpty ? note : tr('notifReviewedBody', {'t': d['exit_time'] ?? ''}),
      );
    case 'team_exit':
      return (
        title: tr('notifTeamExitTitle', {'name': d['employee'] ?? ''}),
        body: tr('notifTeamExitBody', {'n': n.intData('minutes') ?? 0}),
      );
    case 'request_submitted':
      return (
        title: tr('notifRequestNewTitle', {'name': d['employee'] ?? ''}),
        body: '${requestTypeLabel(d['request_type'] as String?, d['leave_type'] as String?)} · ${d['date'] ?? ''}',
      );
    case 'request_reviewed':
      final note = d['note'];
      return (
        title: tr(d['decision'] == 'approved' ? 'notifRequestApprovedTitle' : 'notifRequestRejectedTitle'),
        body: note is String && note.trim().isNotEmpty
            ? note
            : '${requestTypeLabel(d['request_type'] as String?, d['leave_type'] as String?)} · ${d['date'] ?? ''}',
      );
    case 'shift_reminder':
      return (title: tr('notifShiftTitle', {'t': d['time'] ?? ''}), body: tr('notifShiftBody'));
    case 'checkout_reminder':
      return (title: tr('notifCheckoutTitle'), body: tr('notifCheckoutBody', {'t': d['time'] ?? ''}));
    default:
      return (title: n.title, body: n.body);
  }
}

/// "Annual leave", "Permission", "Field work", "Attendance correction".
String requestTypeLabel(String? type, String? leaveType) => switch (type) {
      'leave' => tr('leave_${leaveType ?? 'annual'}'),
      'permission' => tr('reqPermission'),
      'field_work' => tr('reqFieldWork'),
      'correction' => tr('reqCorrection'),
      _ => tr('request'),
    };
