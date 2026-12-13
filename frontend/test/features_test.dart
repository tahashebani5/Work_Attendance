import 'package:attendance_app/i18n.dart';
import 'package:attendance_app/models.dart';
import 'package:attendance_app/notification_text.dart';
import 'package:attendance_app/services/location.dart';
import 'package:flutter_test/flutter_test.dart';

const lat = 32.8872;
const lng = 13.1913;

WorkArea _area({List<List<double>> polygon = const []}) =>
    WorkArea(id: 1, name: 'Office', latitude: lat, longitude: lng, radius: 150, polygon: polygon);

AppNotification _n(String type, Map<String, dynamic> data) => AppNotification(
    id: 1, type: type, title: 'Server', body: 'Server', data: data, read: false, createdAt: DateTime(2026, 12, 13));

void main() {
  tearDown(() => L10n.instance.lang = 'en');

  test('circle: distance outside the radius', () {
    expect(LocationHelper.outsideBy(_area(), lat, lng), 0);
    // 0.002° of latitude ≈ 222 m from the center → about 72 m past a 150 m radius.
    expect(LocationHelper.outsideBy(_area(), lat + 0.002, lng), closeTo(72, 3));
  });

  test('drawn shape: inside is 0, outside is the distance to the nearest edge', () {
    const d = 0.001;
    final area = _area(polygon: [
      [lat - d, lng - d],
      [lat - d, lng + d],
      [lat + d, lng + d],
      [lat + d, lng - d],
    ]);
    expect(area.hasPolygon, isTrue);
    expect(LocationHelper.outsideBy(area, lat, lng), 0);
    expect(LocationHelper.outsideBy(area, lat + 0.002, lng), closeTo(111, 3));
  });

  test('work area reads polygon, Wi-Fi and kiosk flags from the API', () {
    final a = WorkArea.fromJson({
      'id': 1, 'name': 'HQ', 'latitude': lat, 'longitude': lng, 'radius_meters': 100,
      'polygon': [[1, 2], [3, 4], [5, 6]], 'require_wifi': true, 'has_kiosk': true,
    });
    expect(a.polygon.first, [1.0, 2.0]);
    expect(a.requireWifi && a.hasKiosk, isTrue);
  });

  test('new notification types are translated', () {
    L10n.instance.lang = 'ar';
    final reviewed = notificationText(_n('request_reviewed', {'decision': 'approved', 'request_type': 'leave', 'leave_type': 'sick', 'date': '2026-12-14'}));
    expect(reviewed.title, 'تمت الموافقة على طلبك');
    expect(reviewed.body, contains('إجازة مرضية'));

    L10n.instance.lang = 'en';
    expect(notificationText(_n('shift_reminder', {'time': '08:00'})).title, 'Your shift starts at 08:00');
    expect(notificationText(_n('team_exit', {'employee': 'Sara', 'minutes': 25})).body, 'Outside for 25 minutes.');
  });

  test('every app text has an Arabic version', () {
    for (final key in ['newRequest', 'reqHelp_correction', 'st_holiday', 'team_st_not_yet', 'themeDark', 'notifCheckoutBody']) {
      L10n.instance.lang = 'en';
      final en = tr(key);
      L10n.instance.lang = 'ar';
      expect(tr(key), isNot(en), reason: key);
    }
  });
}
