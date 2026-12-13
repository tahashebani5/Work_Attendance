import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../config.dart';
import '../i18n.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';
import 'change_password_screen.dart';
import 'stats_screen.dart';
import 'team_screen.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  Future<void> _logout(BuildContext context) async {
    final state = context.read<AppState>();
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(tr('logoutQuestion')),
        content: Text(state.profile?.checkedIn == true ? tr('logoutStillIn') : tr('logoutText')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(c, true), child: Text(tr('logout'))),
        ],
      ),
    );
    if (ok == true) await state.logout();
  }

  @override
  Widget build(BuildContext context) {
    final p = context.watch<AppState>().profile;
    final l10n = context.watch<L10n>();
    if (p == null) return const SizedBox.shrink();

    Widget row(String label, String value) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 10),
          child: Row(children: [
            Expanded(child: Text(label, style: TextStyle(fontSize: 14, color: AppColors.muted))),
            Text(value, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
          ]),
        );

    return SafeArea(
      child: ListView(
        padding: const EdgeInsets.fromLTRB(20, 28, 20, 24),
        children: [
          Center(
            child: Container(
              width: 80,
              height: 80,
              decoration: BoxDecoration(color: AppColors.primarySoft, shape: BoxShape.circle),
              alignment: Alignment.center,
              child: Text(initials(p.name), style: TextStyle(fontSize: 28, fontWeight: FontWeight.w700, color: AppColors.primaryDark)),
            ),
          ),
          const SizedBox(height: 12),
          Text(p.name, textAlign: TextAlign.center, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
          if (p.jobTitle != null) Text(p.jobTitle!, textAlign: TextAlign.center, style: TextStyle(fontSize: 15, color: AppColors.muted)),
          const SizedBox(height: 24),
          AppCard(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 8),
            child: Column(children: [
              row(tr('employeeCode'), p.employeeCode ?? '—'),
              if (p.department != null) ...[
                Divider(height: 1, color: AppColors.divider),
                row(tr('department'), p.department!),
              ],
              Divider(height: 1, color: AppColors.divider),
              row(tr('workArea'), p.area?.name ?? tr('notAssigned')),
              Divider(height: 1, color: AppColors.divider),
              row(tr('shift'), p.shift == null ? tr('notAssigned') : '${p.shift!.startTime} – ${p.shift!.endTime}'),
            ]),
          ),
          const SizedBox(height: 14),
          AppCard(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Column(children: [
              _Link(icon: Icons.insights_outlined, label: tr('myStats'), onTap: () => StatsScreen.open(context)),
              if (p.isManager) _Link(icon: Icons.groups_outlined, label: tr('myTeam'), onTap: () => TeamScreen.open(context)),
              _Link(icon: Icons.lock_outline, label: tr('changePassword'), onTap: () => ChangePasswordScreen.open(context)),
            ]),
          ),
          const SizedBox(height: 14),
          AppCard(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr('appearance'), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
              const SizedBox(height: 12),
              SegmentedButton<ThemeMode>(
                showSelectedIcon: false,
                segments: [
                  ButtonSegment(value: ThemeMode.system, label: Text(tr('themeSystem'))),
                  ButtonSegment(value: ThemeMode.light, label: Text(tr('themeLight'))),
                  ButtonSegment(value: ThemeMode.dark, label: Text(tr('themeDark'))),
                ],
                selected: {context.watch<ThemeController>().mode},
                onSelectionChanged: (s) => context.read<ThemeController>().setMode(s.first),
              ),
              const SizedBox(height: 18),
              Text(tr('language'), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
              const SizedBox(height: 12),
              SegmentedButton<String>(
                showSelectedIcon: false,
                segments: const [
                  ButtonSegment(value: 'en', label: Text('English')),
                  ButtonSegment(value: 'ar', label: Text('العربية')),
                ],
                selected: {l10n.lang},
                onSelectionChanged: (s) => l10n.setLanguage(s.first),
              ),
            ]),
          ),
          const SizedBox(height: 14),
          AppCard(
            color: AppColors.primaryTint,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: Row(children: [
              IconBubble(icon: Icons.shield_outlined, background: AppColors.card, color: AppColors.primary),
              const SizedBox(width: 14),
              Expanded(child: Text(tr('trackingNote'), style: TextStyle(fontSize: 14, height: 1.4, color: AppColors.primaryText))),
            ]),
          ),
          const SizedBox(height: 24),
          PillButton(label: tr('logout'), icon: Icons.logout, outlined: true, onPressed: () => _logout(context)),
          const SizedBox(height: 12),
          Text('v${AppConfig.appVersion}', textAlign: TextAlign.center, style: TextStyle(fontSize: 12, color: AppColors.muted)),
        ],
      ),
    );
  }
}

class _Link extends StatelessWidget {
  const _Link({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return ListTile(
      leading: IconBubble(icon: icon, background: AppColors.primaryTint, color: AppColors.primary, size: 38, round: false),
      title: Text(label, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
      trailing: Icon(rtl ? Icons.chevron_left : Icons.chevron_right, color: AppColors.muted),
      onTap: onTap,
    );
  }
}
