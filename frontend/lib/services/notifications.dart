import 'package:flutter_local_notifications/flutter_local_notifications.dart';

typedef NotificationTapHandler = void Function(String payload);

/// Local notifications (shown by the app itself, no internet needed).
class Notifications {
  static const exitId = 1001;
  static const selfieId = 1002;
  static const infoId = 1003;

  static final _plugin = FlutterLocalNotificationsPlugin();

  /// Called when the user taps a notification. Payload: 'selfie', 'exit', 'notifications' or 'home'.
  static NotificationTapHandler? onTap;

  /// Payload of the notification that opened the app (if any).
  static String? launchPayload;

  static const _channel = AndroidNotificationChannel(
    'attendance_alerts',
    'Attendance alerts',
    description: 'Leaving the work area and selfie requests',
    importance: Importance.max,
  );

  static Future<void> init() async {
    const settings = InitializationSettings(
      android: AndroidInitializationSettings('@mipmap/ic_launcher'),
      iOS: DarwinInitializationSettings(),
    );

    await _plugin.initialize(
      settings,
      onDidReceiveNotificationResponse: (response) {
        final payload = response.payload;
        if (payload != null) onTap?.call(payload);
      },
    );

    final android = _plugin.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    await android?.createNotificationChannel(_channel);
    await android?.requestNotificationsPermission();

    final launch = await _plugin.getNotificationAppLaunchDetails();
    if (launch?.didNotificationLaunchApp ?? false) {
      launchPayload = launch!.notificationResponse?.payload;
    }
  }

  static Future<void> show(int id, String title, String body, {String? payload}) {
    return _plugin.show(
      id,
      title,
      body,
      NotificationDetails(
        android: AndroidNotificationDetails(
          _channel.id,
          _channel.name,
          channelDescription: _channel.description,
          importance: Importance.max,
          priority: Priority.high,
        ),
        iOS: const DarwinNotificationDetails(presentAlert: true, presentSound: true, presentBadge: true),
      ),
      payload: payload,
    );
  }

  static Future<void> cancel(int id) => _plugin.cancel(id);
}
