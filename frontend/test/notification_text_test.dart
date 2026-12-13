import 'package:attendance_app/i18n.dart';
import 'package:attendance_app/models.dart';
import 'package:attendance_app/notification_text.dart';
import 'package:flutter_test/flutter_test.dart';

AppNotification _n(String type, {Map<String, dynamic> data = const {}, String title = 'Server title', String body = 'Server body'}) =>
    AppNotification.fromJson({
      'id': 1,
      'type': type,
      'title': title,
      'body': body,
      'data': data,
      'read': false,
      'created_at': '2026-12-13T09:30:00+00:00',
    });

void main() {
  tearDown(() => L10n.instance.lang = 'en');

  test('parses the API item', () {
    final n = _n('selfie_request', data: {'selfie_request_id': 7, 'minutes': 5});
    expect(n.intData('selfie_request_id'), 7);
    expect(n.read, isFalse);
    expect(n.createdAt.isUtc, isFalse);
  });

  test('system notifications are shown in the app language', () {
    L10n.instance.lang = 'ar';
    final text = notificationText(_n('signal_lost'));
    expect(text.title, 'لم يصل موقعك');
    expect(text.body, isNot('Server body'));
  });

  test('selfie request uses the minutes from the data', () {
    expect(notificationText(_n('selfie_request', data: {'minutes': 3})).body, 'Please take your selfie within 3 minutes.');
  });

  test('announcement shows the admin text as written', () {
    final text = notificationText(_n('announcement', title: 'Office closed', body: 'Closed on Thursday.'));
    expect(text.title, 'Office closed');
    expect(text.body, 'Closed on Thursday.');
  });

  test('unknown type falls back to the server text', () {
    final text = notificationText(_n('something_new'));
    expect(text.title, 'Server title');
    expect(text.body, 'Server body');
  });

  test('reviewed exit shows the decision and the admin note', () {
    final rejected = notificationText(_n('exit_reviewed', data: {'decision': 'rejected', 'note': 'Too long', 'exit_time': '10:30'}));
    expect(rejected.title, 'Your exit reason was rejected');
    expect(rejected.body, 'Too long');

    final accepted = notificationText(_n('exit_reviewed', data: {'decision': 'accepted', 'note': null, 'exit_time': '10:30'}));
    expect(accepted.title, 'Your exit reason was accepted');
    expect(accepted.body, 'Exit at 10:30 has been reviewed.');
  });

  test('profile reads the unread count', () {
    final p = Profile.fromJson({
      'user': {'name': 'Demo'},
      'settings': {'tracking_enabled': true},
      'unread_notifications': 4,
    });
    expect(p.unreadNotifications, 4);
  });
}
