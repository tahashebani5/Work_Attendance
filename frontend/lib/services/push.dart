import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../models.dart';
import '../notification_text.dart';
import 'notifications.dart';

@pragma('vm:entry-point')
Future<void> firebaseBackgroundHandler(RemoteMessage message) async {
  // Messages with a "notification" part are shown by the system automatically.
}

/// Firebase push notifications. Optional: if Firebase is not set up yet
/// (no google-services.json), the app still works and gets alerts from its own location checks.
class PushService {
  static bool available = false;

  /// Called when a push arrives while the app is open (used to refresh the unread count).
  static void Function()? onReceived;

  static Future<void> init() async {
    try {
      await Firebase.initializeApp();
      available = true;
    } catch (e) {
      debugPrint('Firebase is not configured, push notifications are off: $e');
      return;
    }

    FirebaseMessaging.onBackgroundMessage(firebaseBackgroundHandler);
    await FirebaseMessaging.instance.requestPermission();

    // App is open: FCM doesn't show anything by itself, so show a local notification.
    FirebaseMessaging.onMessage.listen((message) {
      onReceived?.call();
      final n = message.notification;
      if (n == null) return;
      final payload = payloadFor(message.data);
      final id = payload == 'selfie' ? Notifications.selfieId : (payload == 'exit' ? Notifications.exitId : Notifications.infoId);
      // Shown in the app's language when the type is known.
      final text = notificationText(AppNotification(
        id: 0,
        type: '${message.data['type'] ?? ''}',
        title: n.title ?? '',
        body: n.body ?? '',
        data: message.data,
        read: false,
        createdAt: DateTime.now(),
      ));
      Notifications.show(id, text.title, text.body, payload: payload);
    });

    FirebaseMessaging.onMessageOpenedApp.listen((message) {
      Notifications.onTap?.call(payloadFor(message.data));
    });

    final initial = await FirebaseMessaging.instance.getInitialMessage();
    if (initial != null) Notifications.launchPayload = payloadFor(initial.data);
  }

  static String payloadFor(Map<String, dynamic> data) {
    switch (data['type']) {
      case 'selfie_request':
        return 'selfie';
      case 'area_exit':
      case 'area_exit_reminder':
        return 'exit';
      case 'exit_reviewed':
      case 'announcement':
      case 'team_exit':
      case 'request_submitted':
        return 'notifications';
      case 'request_reviewed':
        return 'requests';
      default:
        return 'home';
    }
  }

  static Future<String?> token() async {
    if (!available) return null;
    try {
      return await FirebaseMessaging.instance.getToken();
    } catch (_) {
      return null;
    }
  }

  static void onTokenRefresh(void Function(String token) callback) {
    if (available) FirebaseMessaging.instance.onTokenRefresh.listen(callback);
  }
}
