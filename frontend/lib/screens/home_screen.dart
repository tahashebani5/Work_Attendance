import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../actions.dart';
import '../i18n.dart';
import '../models.dart';
import 'background_location_screen.dart';
import 'notifications_screen.dart';
import '../services/offline_queue.dart';
import '../services/tracker.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> with WidgetsBindingObserver {
  Timer? _clock;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // Keeps the countdown and "time outside" fresh.
    _clock = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _clock?.cancel();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      context.read<AppState>().refreshQuietly();
    }
  }

  Future<void> _guard(Future<void> Function() action) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    context.watch<L10n>();
    final p = state.profile!;
    final selfie = p.pendingSelfie;
    final showSelfie = selfie != null && selfie.timeLeft > Duration.zero;
    // With no connection the buttons still work when the admin allows offline check-in.
    final blocked = state.offline && !p.offlineAllowed;

    return SafeArea(
      child: RefreshIndicator(
        onRefresh: state.refreshQuietly,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
          children: [
            _Header(name: p.name, unread: p.unreadNotifications, hasAlerts: showSelfie || p.openExit != null),
            const SizedBox(height: 6),
            Text(
              [l10n.fullDate(DateTime.now()), if (p.checkedIn && p.shift != null) '${p.shift!.name} ${p.shift!.startTime} – ${p.shift!.endTime}'].join(' · '),
              style: TextStyle(fontSize: 14, color: AppColors.muted),
            ),
            const SizedBox(height: 14),
            if (state.offline) ...[_OfflineBanner(canQueue: p.offlineAllowed), const SizedBox(height: 12)],
            if (state.waitingToSend > 0) ...[
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StatusPill.orange(tr('waitingToSend', {'n': state.waitingToSend})),
              ),
              const SizedBox(height: 12),
            ],
            if (showSelfie) ...[
              _SelfieAlert(request: selfie, onTap: () => _guard(() => AppActions.periodicSelfie(context))),
              const SizedBox(height: 12),
            ],
            if (p.openExit != null) ...[
              _ExitAlert(exit: p.openExit!, onTap: () => _guard(() => AppActions.exitReason(context))),
              const SizedBox(height: 12),
            ],
            if (p.awayType != null) ...[
              _InfoBanner(
                icon: p.onFieldWork ? Icons.directions_car_outlined : Icons.directions_walk,
                text: p.onFieldWork
                    ? tr('fieldWorkToday')
                    : tr('permissionNow', {'t': p.awayUntil ?? '—'}),
              ),
              const SizedBox(height: 12),
            ],
            if (state.queuedToday != null)
              ..._queuedDay(p, state.queuedToday!, blocked)
            else if (!p.checkedIn && !p.finishedToday)
              ..._idle(p, state.offline, blocked, state.autoNeedsPermission)
            else
              ..._working(p, blocked),
          ],
        ),
      ),
    );
  }

  L10n get l10n => L10n.instance;

  // --- Not checked in yet ---
  List<Widget> _idle(Profile p, bool offline, bool blocked, bool autoNeedsPermission) {
    return [
      _TodayCard(profile: p),
      if (p.dayStatus == 'holiday' || p.dayStatus == 'leave') ...[
        const SizedBox(height: 14),
        _InfoBanner(
          icon: p.dayStatus == 'holiday' ? Icons.celebration_outlined : Icons.beach_access_outlined,
          text: p.dayStatus == 'holiday' ? tr('holidayToday', {'name': p.holidayName ?? ''}) : tr('onLeaveToday'),
        ),
      ],
      const SizedBox(height: 14),
      const _LiveLocation(key: ValueKey('location-idle'), oneShot: true),
      const SizedBox(height: 24),
      if (p.attendanceMode == 'auto') ...[
        if (autoNeedsPermission)
          _AutoPermissionCard(onTap: () => BackgroundLocationScreen.open(context))
        else
          _InfoBanner(icon: Icons.near_me_outlined, text: tr('autoModeOn')),
        const SizedBox(height: 14),
        // Fallback when arrival is not detected (GPS off, app closed after a reboot…).
        PillButton(
          label: tr('checkInNow'),
          icon: Icons.fingerprint,
          outlined: true,
          fontSize: 15,
          busy: _busy,
          onPressed: blocked ? null : () => _guard(() => AppActions.checkIn(context)),
        ),
      ] else ...[
      PillButton(
        label: tr('checkIn'),
        icon: Icons.fingerprint,
        color: AppColors.greenButton,
        height: 64,
        fontSize: 18,
        letterSpacing: l10n.isArabic ? 0 : 1,
        busy: _busy,
        onPressed: blocked ? null : () => _guard(() => AppActions.checkIn(context)),
      ),
      const SizedBox(height: 12),
      Text(p.onFieldWork ? tr('checkInHintField') : tr('checkInHint'),
          textAlign: TextAlign.center, style: TextStyle(fontSize: 13, color: AppColors.muted)),
      ],
      if (p.area?.hasKiosk ?? false) ...[
        const SizedBox(height: 16),
        PillButton(
          label: tr('checkInWithQr'),
          icon: Icons.qr_code_scanner,
          outlined: true,
          fontSize: 15,
          onPressed: offline || _busy ? null : () => _guard(() => AppActions.checkIn(context, withQr: true)),
        ),
      ],
    ];
  }

  // --- Checked in or out on this phone, not sent yet ---
  List<Widget> _queuedDay(Profile p, OfflineItem item, bool blocked) {
    final checkedIn = item.type == 'check_in';
    return [
      AppCard(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            StatusPill.orange(tr('offlineCheckedIn')),
            const Spacer(),
            Flexible(child: Text(p.area?.name ?? '', overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, color: AppColors.muted))),
          ]),
          const SizedBox(height: 16),
          Text(checkedIn ? tr('checkedInAt') : tr('checkedOutAt', {'t': ''}).trim(), style: TextStyle(fontSize: 14, color: AppColors.muted)),
          Text(l10n.time(item.capturedAt), style: const TextStyle(fontSize: 34, height: 1.2, fontWeight: FontWeight.w700, letterSpacing: -0.5)),
        ]),
      ),
      const SizedBox(height: 24),
      if (checkedIn)
        PillButton(
          label: tr('checkOut'),
          icon: Icons.logout,
          color: AppColors.red,
          height: 64,
          fontSize: 18,
          letterSpacing: l10n.isArabic ? 0 : 1,
          busy: _busy,
          onPressed: blocked ? null : () => _guard(() => AppActions.checkOut(context)),
        )
      else
        AppCard(
          color: AppColors.greenSoft,
          child: Row(children: [
            IconBubble(icon: Icons.check_rounded, background: AppColors.green, color: Colors.white),
            const SizedBox(width: 14),
            Expanded(child: Text(tr('doneToday'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: AppColors.greenText))),
          ]),
        ),
    ];
  }

  // --- Checked in, or finished for today ---
  List<Widget> _working(Profile p, bool blocked) {
    final today = p.today!;
    final worked = today.workedMinutes ?? DateTime.now().difference(today.checkInAt).inMinutes;
    final outside = today.outsideMinutes + (p.openExit != null ? DateTime.now().difference(p.openExit!.exitedAt).inMinutes : 0);

    return [
      AppCard(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            if (!today.isOpen)
              StatusPill.grey(tr('dayFinished'))
            else if (today.isLate)
              StatusPill.orange(tr('lateMin', {'n': today.lateMinutes}))
            else
              StatusPill.green(tr('onTime')),
            const Spacer(),
            Flexible(child: Text(p.area?.name ?? '', overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, color: AppColors.muted))),
          ]),
          const SizedBox(height: 16),
          Text(tr('checkedInAt'), style: TextStyle(fontSize: 14, color: AppColors.muted)),
          Text(l10n.time(today.checkInAt), style: const TextStyle(fontSize: 34, height: 1.2, fontWeight: FontWeight.w700, letterSpacing: -0.5)),
          if (today.checkOutAt != null)
            Text('${tr('checkedOutAt', {'t': l10n.time(today.checkOutAt!)})}${today.autoCheckedOut ? ' ${tr('auto')}' : ''}'
                '${today.overtimeMinutes > 0 ? ' · ${tr('overtimeShort', {'d': l10n.duration(today.overtimeMinutes)})}' : ''}',
                style: TextStyle(fontSize: 14, color: AppColors.muted)),
          const SizedBox(height: 16),
          Row(children: [
            Expanded(child: _Tile(label: tr('workedToday'), value: l10n.duration(worked))),
            const SizedBox(width: 10),
            Expanded(child: _Tile(label: tr('timeOutside'), value: tr('minutes', {'n': outside}), warn: outside > 0)),
          ]),
        ]),
      ),
      const SizedBox(height: 14),
      if (today.isOpen) ...[
        if (p.trackingEnabled) ...[
          const _LiveLocation(key: ValueKey('location-live'), oneShot: false),
          const SizedBox(height: 14),
        ],
        if (p.selfieIntervalMinutes != null) ...[
          AppCard(
            color: AppColors.primaryTint,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Row(children: [
              IconBubble(icon: Icons.camera_front_outlined, background: AppColors.card, color: AppColors.primary),
              const SizedBox(width: 14),
              Expanded(
                child: Text(tr('selfieInfo', {'n': p.selfieIntervalMinutes}),
                    style: TextStyle(fontSize: 14, height: 1.45, color: AppColors.primaryText)),
              ),
            ]),
          ),
          const SizedBox(height: 24),
        ],
        PillButton(
          label: tr('checkOut'),
          icon: Icons.logout,
          color: AppColors.red,
          height: 64,
          fontSize: 18,
          letterSpacing: l10n.isArabic ? 0 : 1,
          busy: _busy,
          onPressed: blocked ? null : () => _guard(() => AppActions.checkOut(context)),
        ),
      ] else
        AppCard(
          color: AppColors.greenSoft,
          child: Row(children: [
            IconBubble(icon: Icons.check_rounded, background: AppColors.green, color: Colors.white),
            const SizedBox(width: 14),
            Expanded(child: Text(tr('doneToday'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: AppColors.greenText))),
          ]),
        ),
    ];
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.name, required this.unread, required this.hasAlerts});

  final String name;
  final int unread;
  final bool hasAlerts;

  @override
  Widget build(BuildContext context) {
    return Row(children: [
      Container(
        width: 44,
        height: 44,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: AppColors.primarySoft, shape: BoxShape.circle),
        child: Text(initials(name), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: AppColors.primaryDark)),
      ),
      const SizedBox(width: 12),
      Expanded(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(greeting(), style: TextStyle(fontSize: 14, color: AppColors.muted)),
          Text(name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis),
        ]),
      ),
      Stack(clipBehavior: Clip.none, children: [
        Material(
          color: AppColors.card,
          shape: const CircleBorder(),
          child: InkWell(
            customBorder: const CircleBorder(),
            onTap: () => NotificationsScreen.open(context),
            child: SizedBox(
              width: 44,
              height: 44,
              child: Icon(Icons.notifications_none_rounded,
                  color: AppColors.textStrong,
                  semanticLabel: unread > 0 ? '${tr('notifications')}, ${tr('unreadCount', {'n': unread})}' : tr('notifications')),
            ),
          ),
        ),
        // Number of unread notifications; without any, a red dot when something needs action now.
        if (unread > 0)
          PositionedDirectional(
            top: -4,
            end: -4,
            child: IgnorePointer(
              child: Container(
                constraints: const BoxConstraints(minWidth: 20),
                height: 20,
                padding: const EdgeInsets.symmetric(horizontal: 5),
                alignment: Alignment.center,
                decoration: BoxDecoration(color: AppColors.red, borderRadius: BorderRadius.circular(10), border: Border.all(color: AppColors.background, width: 2)),
                child: Text(unread > 9 ? '9+' : '$unread',
                    style: const TextStyle(fontSize: 11, height: 1, fontWeight: FontWeight.w700, color: Colors.white)),
              ),
            ),
          )
        else if (hasAlerts)
          PositionedDirectional(
            top: 9,
            end: 10,
            child: Container(
              width: 11,
              height: 11,
              decoration: BoxDecoration(color: AppColors.red, shape: BoxShape.circle, border: Border.all(color: AppColors.background, width: 2)),
            ),
          ),
      ]),
    ]);
  }
}

/// Blue card shown before check-in: status, the current time, shift and work area.
class _TodayCard extends StatelessWidget {
  const _TodayCard({required this.profile});

  final Profile profile;

  @override
  Widget build(BuildContext context) {
    final p = profile;
    final shift = p.shift;
    final status = switch (p.dayStatus) {
      'holiday' => tr('holiday'),
      'leave' => tr('onLeave'),
      _ => shift?.worksToday == false ? tr('dayOff') : tr('notCheckedIn'),
    };
    const white70 = Color(0xB3FFFFFF);

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 16),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(24),
        gradient: LinearGradient(
          begin: AlignmentDirectional.topStart,
          end: AlignmentDirectional.bottomEnd,
          colors: AppColors.isDark ? const [Color(0xFF2563EB), Color(0xFF1E3A8A)] : const [Color(0xFF3B82F6), Color(0xFF1E40AF)],
        ),
      ),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(
            child: Text(tr('today').toUpperCase(),
                style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: white70, letterSpacing: L10n.instance.isArabic ? 0 : 0.6)),
          ),
          Container(
            height: 28,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.18), borderRadius: BorderRadius.circular(14)),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Container(width: 8, height: 8, decoration: const BoxDecoration(color: Colors.white, shape: BoxShape.circle)),
              const SizedBox(width: 6),
              Text(status, style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600)),
            ]),
          ),
        ]),
        const SizedBox(height: 4),
        Text(
          L10n.instance.time(DateTime.now()),
          style: const TextStyle(
            fontSize: 48,
            height: 1.15,
            fontWeight: FontWeight.w700,
            letterSpacing: -1,
            color: Colors.white,
            fontFeatures: [FontFeature.tabularFigures()],
          ),
        ),
        const SizedBox(height: 14),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
          decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(16)),
          child: Column(children: [
            _TodayFact(
              icon: Icons.schedule,
              label: shift?.name ?? tr('shift'),
              value: shift == null ? tr('notAssigned') : '${shift.startTime} – ${shift.endTime}',
            ),
            Divider(height: 1, thickness: 1, color: Colors.white.withValues(alpha: 0.18)),
            _TodayFact(icon: Icons.business_outlined, label: tr('workArea'), value: p.area?.name ?? tr('notAssigned')),
          ]),
        ),
      ]),
    );
  }
}

class _TodayFact extends StatelessWidget {
  const _TodayFact({required this.icon, required this.label, required this.value});

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(children: [
        Icon(icon, size: 18, color: const Color(0xB3FFFFFF)),
        const SizedBox(width: 10),
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 130),
          child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 14, color: Color(0xB3FFFFFF))),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Text(value,
              textAlign: TextAlign.end,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: Colors.white)),
        ),
      ]),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.label, required this.value, this.warn = false});

  final String label;
  final String value;
  final bool warn;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(color: warn ? AppColors.orangeSoft : AppColors.field, borderRadius: BorderRadius.circular(16)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label, style: TextStyle(fontSize: 12, color: warn ? AppColors.orangeText2 : AppColors.muted)),
        const SizedBox(height: 2),
        Text(value, style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: warn ? AppColors.orangeButton : AppColors.text)),
      ]),
    );
  }
}

/// Live distance card. While checked in it follows the tracker;
/// before check-in it reads the position once (and again on pull-to-refresh).
class _LiveLocation extends StatefulWidget {
  const _LiveLocation({super.key, required this.oneShot});

  final bool oneShot;

  @override
  State<_LiveLocation> createState() => _LiveLocationState();
}

class _LiveLocationState extends State<_LiveLocation> {
  @override
  void initState() {
    super.initState();
    if (widget.oneShot) Tracker.instance.peek(context.read<AppState>().profile?.area);
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: Tracker.instance,
      builder: (context, _) {
        final t = Tracker.instance;
        return LocationStatusCard(
          inside: t.inside,
          distance: t.distance,
          accuracy: t.lastPosition?.accuracy,
          waiting: t.running || t.peeking,
        );
      },
    );
  }
}

class _SelfieAlert extends StatelessWidget {
  const _SelfieAlert({required this.request, required this.onTap});

  final SelfieRequestInfo request;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final left = request.timeLeft;
    final clock = '${left.inMinutes}:${(left.inSeconds % 60).toString().padLeft(2, '0')}';
    return AppCard(
      color: AppColors.red,
      padding: const EdgeInsetsDirectional.fromSTEB(18, 16, 16, 16),
      child: Row(children: [
        IconBubble(icon: Icons.camera_front_outlined, background: Colors.white, color: AppColors.red),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('selfieRequired'), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: Colors.white)),
            Text(tr('timeLeft', {'t': clock}), style: const TextStyle(fontSize: 14, color: Colors.white)),
          ]),
        ),
        _SmallButton(label: tr('take'), background: Colors.white, color: AppColors.redText2, onTap: onTap),
      ]),
    );
  }
}

class _ExitAlert extends StatelessWidget {
  const _ExitAlert({required this.exit, required this.onTap});

  final AreaExitInfo exit;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final minutes = DateTime.now().difference(exit.exitedAt).inMinutes;
    return AppCard(
      color: AppColors.orangeSoft,
      border: AppColors.orangeBorder,
      padding: const EdgeInsetsDirectional.fromSTEB(18, 16, 16, 16),
      child: Row(children: [
        IconBubble(icon: Icons.wrong_location_outlined, background: AppColors.orange, color: Colors.white),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('outsideArea'), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: AppColors.orangeText)),
            Text(exit.needsReason ? tr('minutes', {'n': minutes}) : tr('reasonSent'),
                style: TextStyle(fontSize: 14, color: AppColors.orangeText2)),
          ]),
        ),
        if (exit.needsReason) _SmallButton(label: tr('reason'), background: AppColors.orangeButton, color: Colors.white, onTap: onTap),
      ]),
    );
  }
}

class _SmallButton extends StatelessWidget {
  const _SmallButton({required this.label, required this.background, required this.color, required this.onTap});

  final String label;
  final Color background;
  final Color color;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: background,
      shape: const StadiumBorder(),
      child: InkWell(
        customBorder: const StadiumBorder(),
        onTap: onTap,
        child: Container(
          height: 44,
          padding: const EdgeInsets.symmetric(horizontal: 20),
          alignment: Alignment.center,
          child: Text(label, style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: color)),
        ),
      ),
    );
  }
}

class _OfflineBanner extends StatelessWidget {
  const _OfflineBanner({required this.canQueue});

  /// Offline check-in is allowed: say the buttons still work.
  final bool canQueue;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      decoration: BoxDecoration(color: AppColors.slate, borderRadius: BorderRadius.circular(20)),
      child: Row(children: [
        const Icon(Icons.wifi_off_rounded, color: Colors.white, size: 22),
        const SizedBox(width: 12),
        Expanded(
          child: Text.rich(
            TextSpan(children: [
              TextSpan(text: '${tr('offlineTitle')} ', style: const TextStyle(fontWeight: FontWeight.w600)),
              TextSpan(text: tr(canQueue ? 'offlineTextQueue' : 'offlineText')),
            ]),
            style: const TextStyle(fontSize: 14, height: 1.4, color: Colors.white),
          ),
        ),
        TextButton(
          onPressed: () => context.read<AppState>().refreshQuietly(),
          style: TextButton.styleFrom(foregroundColor: Colors.white),
          child: Text(tr('tryAgain')),
        ),
      ]),
    );
  }
}

/// Automatic mode needs location "all the time".
class _AutoPermissionCard extends StatelessWidget {
  const _AutoPermissionCard({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      color: AppColors.primaryTint,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          IconBubble(icon: Icons.near_me_outlined, background: AppColors.card, color: AppColors.primary),
          const SizedBox(width: 14),
          Expanded(child: Text(tr('autoNeedsAlways'), style: TextStyle(fontSize: 14, height: 1.45, color: AppColors.primaryText))),
        ]),
        const SizedBox(height: 12),
        PillButton(label: tr('autoAllow'), icon: Icons.location_on_outlined, fontSize: 15, onPressed: onTap),
      ]),
    );
  }
}

class _InfoBanner extends StatelessWidget {
  const _InfoBanner({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      color: AppColors.primaryTint,
      padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
      child: Row(children: [
        IconBubble(icon: icon, background: AppColors.card, color: AppColors.primary, size: 40),
        const SizedBox(width: 14),
        Expanded(child: Text(text, style: TextStyle(fontSize: 14, height: 1.4, fontWeight: FontWeight.w600, color: AppColors.primaryText))),
      ]),
    );
  }
}
