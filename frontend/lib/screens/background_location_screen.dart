import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../services/location.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

/// Explains why automatic check-in needs location "all the time", then asks for it.
class BackgroundLocationScreen extends StatefulWidget {
  const BackgroundLocationScreen({super.key});

  static Future<void> open(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const BackgroundLocationScreen()));

  @override
  State<BackgroundLocationScreen> createState() => _BackgroundLocationScreenState();
}

class _BackgroundLocationScreenState extends State<BackgroundLocationScreen> with WidgetsBindingObserver {
  bool _busy = false;
  bool _askedOnce = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  /// Back from the phone settings: close when it was granted there.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _checkAndClose();
  }

  Future<void> _checkAndClose() async {
    if (!await LocationHelper.hasAlwaysPermission() || !mounted) return;
    await context.read<AppState>().syncAutoCheckIn();
    if (mounted) Navigator.of(context).maybePop();
  }

  Future<void> _allow() async {
    setState(() => _busy = true);
    try {
      // The system prompt first; when it can't offer "all the time" (Android 11+), the settings page.
      final granted = !_askedOnce && await LocationHelper.ensureAlwaysPermission();
      _askedOnce = true;
      if (granted) {
        await _checkAndClose();
      } else {
        await Geolocator.openAppSettings();
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    Widget point(IconData icon, String text) => Padding(
          padding: const EdgeInsets.only(bottom: 14),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            IconBubble(icon: icon, background: AppColors.primaryTint, color: AppColors.primary),
            const SizedBox(width: 14),
            Expanded(child: Text(text, style: const TextStyle(fontSize: 15, height: 1.45))),
          ]),
        );

    return Scaffold(
      appBar: AppBar(title: Text(tr('autoTitle'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
          children: [
            Text(tr('autoIntro'), style: TextStyle(fontSize: 15, height: 1.5, color: AppColors.muted)),
            const SizedBox(height: 20),
            point(Icons.where_to_vote_outlined, tr('autoPointArrival')),
            point(Icons.route_outlined, tr('autoPointNoRoute')),
            point(Icons.battery_5_bar_outlined, tr('autoPointBattery')),
            point(Icons.settings_outlined, tr('autoPointAlways')),
            const SizedBox(height: 12),
            PillButton(label: tr('autoAllow'), icon: Icons.location_on_outlined, busy: _busy, onPressed: _busy ? null : _allow),
          ],
        ),
      ),
    );
  }
}
