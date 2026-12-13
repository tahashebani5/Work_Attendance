import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:provider/provider.dart';

import 'actions.dart';
import 'config.dart';
import 'i18n.dart';
import 'screens/login_screen.dart';
import 'screens/notifications_screen.dart';
import 'screens/shell.dart';
import 'services/notifications.dart';
import 'services/push.dart';
import 'state/app_state.dart';
import 'theme.dart';

final navigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // None of these may stop the app from starting: if one fails or hangs, show the UI anyway.
  await _safe('env', AppConfig.load);
  await _safe('language', L10n.instance.load);
  await _safe('theme', ThemeController.instance.load);
  await _safe('notifications', Notifications.init);
  await _safe('push', PushService.init);

  final state = AppState();
  runApp(MultiProvider(
    providers: [
      ChangeNotifierProvider.value(value: state),
      ChangeNotifierProvider.value(value: L10n.instance),
      ChangeNotifierProvider.value(value: ThemeController.instance),
    ],
    child: const AttendanceApp(),
  ));
  await state.boot();

  // Opened by tapping a notification.
  Notifications.onTap = _openFromNotification;
  final launch = Notifications.launchPayload;
  if (launch != null) {
    Notifications.launchPayload = null;
    _openFromNotification(launch);
  }
}

Future<void> _safe(String name, Future<void> Function() step) async {
  try {
    await step().timeout(const Duration(seconds: 8));
  } catch (e, s) {
    debugPrint('Startup step "$name" failed: $e\n$s');
  }
}

void _openFromNotification(String payload) {
  final context = navigatorKey.currentContext;
  if (context == null || !context.read<AppState>().loggedIn) return;
  navigatorKey.currentState?.popUntil((route) => route.isFirst);
  if (payload == 'selfie') AppActions.periodicSelfie(context);
  if (payload == 'exit') AppActions.exitReason(context);
  if (payload == 'notifications') NotificationsScreen.open(context);
  if (payload == 'requests') Shell.tab.value = Shell.requestsTab;
}

class AttendanceApp extends StatefulWidget {
  const AttendanceApp({super.key});

  @override
  State<AttendanceApp> createState() => _AttendanceAppState();
}

class _AttendanceAppState extends State<AttendanceApp> {
  bool? _wasDark;

  /// Screens read [AppColors] while building, and const widgets are not rebuilt on their own,
  /// so after a palette switch every element is marked for a rebuild once.
  void _rebuildEverything() {
    void mark(Element e) {
      e.markNeedsBuild();
      e.visitChildren(mark);
    }

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) (context as Element).visitChildren(mark);
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final l10n = context.watch<L10n>();
    final dark = context.watch<ThemeController>().isDark(MediaQuery.platformBrightnessOf(context));
    if (_wasDark != null && _wasDark != dark) _rebuildEverything();
    _wasDark = dark;

    return MaterialApp(
      title: tr('appName'),
      navigatorKey: navigatorKey,
      debugShowCheckedModeBanner: false,
      theme: buildTheme(arabic: l10n.isArabic, dark: dark),
      locale: Locale(l10n.lang),
      supportedLocales: const [Locale('en'), Locale('ar')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      home: state.booting
          ? const Scaffold(body: Center(child: CircularProgressIndicator()))
          : (state.loggedIn ? const Shell() : const LoginScreen()),
    );
  }
}
