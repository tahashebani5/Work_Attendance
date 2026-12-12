import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:provider/provider.dart';

import 'actions.dart';
import 'i18n.dart';
import 'screens/login_screen.dart';
import 'screens/shell.dart';
import 'services/notifications.dart';
import 'services/push.dart';
import 'state/app_state.dart';
import 'theme.dart';

final navigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await L10n.instance.load();
  await Notifications.init();
  await PushService.init();

  final state = AppState();
  runApp(MultiProvider(
    providers: [
      ChangeNotifierProvider.value(value: state),
      ChangeNotifierProvider.value(value: L10n.instance),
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

void _openFromNotification(String payload) {
  final context = navigatorKey.currentContext;
  if (context == null || !context.read<AppState>().loggedIn) return;
  navigatorKey.currentState?.popUntil((route) => route.isFirst);
  if (payload == 'selfie') AppActions.periodicSelfie(context);
  if (payload == 'exit') AppActions.exitReason(context);
}

class AttendanceApp extends StatelessWidget {
  const AttendanceApp({super.key});

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final l10n = context.watch<L10n>();

    return MaterialApp(
      title: tr('appName'),
      navigatorKey: navigatorKey,
      debugShowCheckedModeBanner: false,
      theme: buildTheme(arabic: l10n.isArabic),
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
