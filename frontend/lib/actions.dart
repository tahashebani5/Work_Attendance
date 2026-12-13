import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:provider/provider.dart';

import 'i18n.dart';
import 'screens/exit_reason_screen.dart';
import 'screens/qr_scan_screen.dart';
import 'screens/selfie_screen.dart';
import 'services/api.dart';
import 'services/location.dart';
import 'state/app_state.dart';
import 'theme.dart';
import 'widgets/ui.dart';

/// User flows shared by the home screen and notification taps.
class AppActions {
  static void _snack(BuildContext context, String text, {bool error = false}) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      content: Text(text),
      backgroundColor: error ? AppColors.red : AppColors.slate,
      duration: Duration(seconds: error ? 6 : 3),
    ));
  }

  /// Full-screen "Location is turned off" / "permission needed" page.
  static Future<void> _showLocationProblem(BuildContext context, LocationProblem problem) {
    return Navigator.of(context).push(MaterialPageRoute(
      builder: (c) => problem.serviceOff
          ? StatusScreen(
              icon: Icons.location_off_outlined,
              title: tr('locationOffTitle'),
              text: tr('locationOffText'),
              primaryLabel: tr('turnOnLocation'),
              onPrimary: Geolocator.openLocationSettings,
              secondaryLabel: tr('tryAgain'),
              onSecondary: () => Navigator.of(c).pop(),
            )
          : StatusScreen(
              icon: Icons.location_disabled_outlined,
              title: tr('locationBlockedTitle'),
              text: tr('locationBlockedText'),
              primaryLabel: tr('openSettings'),
              onPrimary: Geolocator.openAppSettings,
              secondaryLabel: tr('tryAgain'),
              onSecondary: () => Navigator.of(c).pop(),
            ),
    ));
  }

  static Future<void> _run(BuildContext context, Future<String?> Function() task) async {
    try {
      final message = await task();
      if (message != null && context.mounted) _snack(context, message);
    } on ApiException catch (e) {
      if (context.mounted) _snack(context, e.message, error: true);
    } on LocationProblem catch (e) {
      if (!context.mounted) return;
      if (e.serviceOff || e.openSettings) {
        await _showLocationProblem(context, e);
      } else {
        _snack(context, e.message, error: true);
      }
    } catch (_) {
      if (context.mounted) _snack(context, tr('somethingWrong'), error: true);
    }
  }

  static Future<SelfieResult?> _takeSelfie(BuildContext context, String title, {DateTime? dueAt}) =>
      Navigator.of(context).push<SelfieResult>(MaterialPageRoute(builder: (_) => SelfieScreen(title: title, dueAt: dueAt)));

  /// [withQr]: scan the kiosk code at the entrance first; then GPS distance is not needed.
  static Future<void> checkIn(BuildContext context, {bool withQr = false}) => _run(context, () async {
        final state = context.read<AppState>();
        String? code;
        if (withQr) {
          code = await QrScanScreen.open(context);
          if (code == null || !context.mounted) return null;
        }
        final position = await state.positionForAttendance(skipAreaCheck: code != null);
        if (!context.mounted) return null;
        final selfie = await _takeSelfie(context, tr('checkInSelfie'));
        if (selfie == null) return null;
        return state.checkIn(position, selfie.file, qrCode: code);
      });

  static Future<void> checkOut(BuildContext context) => _run(context, () async {
        final confirmed = await showDialog<bool>(
          context: context,
          builder: (c) => AlertDialog(
            title: Text(tr('checkOutQuestion')),
            content: Text(tr('checkOutText')),
            actions: [
              TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('cancel'))),
              FilledButton(
                style: FilledButton.styleFrom(backgroundColor: AppColors.red),
                onPressed: () => Navigator.pop(c, true),
                child: Text(tr('checkOut')),
              ),
            ],
          ),
        );
        if (confirmed != true || !context.mounted) return null;
        final state = context.read<AppState>();
        final position = await state.positionForAttendance();
        if (!context.mounted) return null;
        final selfie = await _takeSelfie(context, tr('checkOutSelfie'));
        if (selfie == null) return null;
        return state.checkOut(position, selfie.file);
      });

  static Future<void> periodicSelfie(BuildContext context) => _run(context, () async {
        final state = context.read<AppState>();
        await state.refresh();
        final request = state.profile?.pendingSelfie;
        if (request == null) return tr('noSelfieNeeded');
        if (!context.mounted) return null;
        final selfie = await _takeSelfie(context, tr('selfieCheck'), dueAt: request.dueAt);
        if (selfie == null) return null;
        return state.submitSelfie(request.id, selfie.file, selfie.livenessPassed);
      });

  static Future<void> exitReason(BuildContext context) => _run(context, () async {
        final state = context.read<AppState>();
        await state.refresh();
        final exit = state.profile?.openExit;
        if (exit == null) return tr('noReasonNeeded');
        if (!context.mounted) return null;
        await Navigator.of(context).push(MaterialPageRoute(builder: (_) => ExitReasonScreen(exit: exit, place: state.profile?.area?.name)));
        return null;
      });
}
