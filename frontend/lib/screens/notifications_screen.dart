import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../actions.dart';
import '../i18n.dart';
import '../models.dart';
import '../notification_text.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

/// Everything the server told the employee in the last 30 days, newest first.
/// Opening the screen marks all of it as read; unread items stay bold until the screen is closed.
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  static Future<void> open(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const NotificationsScreen()));

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final _scroll = ScrollController();
  final Set<int> _expanded = {};
  List<AppNotification> _items = [];
  int _page = 0;
  int _lastPage = 1;
  bool _loading = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.extentAfter < 400) _load();
    });
    _load(reset: true);
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load({bool reset = false}) async {
    if (_loading || (!reset && _page >= _lastPage)) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    final state = context.read<AppState>();
    try {
      final result = await state.notifications(reset ? 1 : _page + 1);
      if (!mounted) return;
      setState(() {
        _items = reset ? result.items : [..._items, ...result.items];
        _page = result.page;
        _lastPage = result.lastPage;
      });
      if (reset && result.unreadCount > 0) {
        state.markNotificationsRead().catchError((Object e) => debugPrint('Mark read failed: $e'));
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  /// Opens the selfie camera or the reason form while that request is still open; otherwise shows the full text.
  void _onTap(AppNotification n) {
    switch (_actionFor(n, context.read<AppState>().profile)) {
      case _Action.selfie:
        AppActions.periodicSelfie(context);
      case _Action.reason:
        AppActions.exitReason(context);
      case null:
        setState(() => _expanded.contains(n.id) ? _expanded.remove(n.id) : _expanded.add(n.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final profile = context.watch<AppState>().profile;
    context.watch<L10n>();

    return Scaffold(
      appBar: AppBar(title: Text(tr('notifications'), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700))),
      body: RefreshIndicator(
        onRefresh: () => _load(reset: true),
        child: ListView(
          controller: _scroll,
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
          children: [
            if (_items.isEmpty && _loading)
              const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()))
            else if (_items.isEmpty && _error != null)
              _Message(icon: Icons.cloud_off_outlined, title: _error!, action: tr('tryAgain'), onAction: () => _load(reset: true))
            else if (_items.isEmpty)
              _Message(icon: Icons.notifications_none_rounded, title: tr('noNotifications'), text: tr('noNotificationsText'))
            else ...[
              for (final group in _groups(_items)) ...[
                Padding(
                  padding: const EdgeInsets.fromLTRB(4, 16, 4, 8),
                  child: Text(group.label.toUpperCase(),
                      style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, letterSpacing: 0.6, color: AppColors.muted)),
                ),
                AppCard(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                  child: Column(children: [
                    for (var i = 0; i < group.items.length; i++)
                      _Tile(
                        n: group.items[i],
                        showDay: group.showDay,
                        expanded: _expanded.contains(group.items[i].id),
                        action: _actionFor(group.items[i], profile),
                        last: i == group.items.length - 1,
                        onTap: () => _onTap(group.items[i]),
                      ),
                  ]),
                ),
              ],
              if (_loading) const Padding(padding: EdgeInsets.all(20), child: Center(child: CircularProgressIndicator())),
              if (_error != null && !_loading)
                TextButton(onPressed: _load, child: Text(tr('tryAgain'))),
            ],
          ],
        ),
      ),
    );
  }
}

enum _Action { selfie, reason }

_Action? _actionFor(AppNotification n, Profile? p) {
  if (p == null) return null;
  final selfie = p.pendingSelfie;
  if (n.type == 'selfie_request' && selfie != null && selfie.id == n.intData('selfie_request_id') && selfie.timeLeft > Duration.zero) {
    return _Action.selfie;
  }
  final exit = p.openExit;
  if ((n.type == 'area_exit' || n.type == 'area_exit_reminder') && exit != null && exit.id == n.intData('area_exit_id') && exit.needsReason) {
    return _Action.reason;
  }
  return null;
}

class _Group {
  _Group(this.label, this.showDay);

  final String label;
  final bool showDay;
  final List<AppNotification> items = [];
}

/// Today / Yesterday / Earlier (items are already newest first).
List<_Group> _groups(List<AppNotification> items) {
  final now = DateTime.now();
  final today = DateTime(now.year, now.month, now.day);
  final yesterday = today.subtract(const Duration(days: 1));
  final groups = <String, _Group>{};
  for (final n in items) {
    final key = !n.createdAt.isBefore(today) ? 'today' : (!n.createdAt.isBefore(yesterday) ? 'yesterday' : 'earlier');
    groups.putIfAbsent(key, () => _Group(tr(key), key == 'earlier')).items.add(n);
  }
  return groups.values.toList();
}

class _Tile extends StatelessWidget {
  const _Tile({required this.n, required this.showDay, required this.expanded, required this.action, required this.last, required this.onTap});

  final AppNotification n;
  final bool showDay;
  final bool expanded;
  final _Action? action;
  final bool last;
  final VoidCallback onTap;

  ({IconData icon, Color bg, Color fg}) get _look => switch (n.type) {
        'selfie_request' => (icon: Icons.photo_camera_outlined, bg: AppColors.redSoft, fg: AppColors.redText2),
        'area_exit' || 'area_exit_reminder' => (icon: Icons.wrong_location_outlined, bg: AppColors.orangeSoft, fg: AppColors.orangeButton),
        'signal_lost' => (icon: Icons.gps_off_outlined, bg: AppColors.orangeSoft, fg: AppColors.orangeButton),
        'exit_reviewed' when n.data['decision'] == 'accepted' => (icon: Icons.check_circle_outline, bg: AppColors.greenSoft, fg: AppColors.greenButton),
        'exit_reviewed' => (icon: Icons.cancel_outlined, bg: AppColors.redSoft, fg: AppColors.redText2),
        'announcement' => (icon: Icons.campaign_outlined, bg: AppColors.primaryTint, fg: AppColors.primaryDark),
        'team_exit' => (icon: Icons.groups_outlined, bg: AppColors.orangeSoft, fg: AppColors.orangeButton),
        'request_submitted' => (icon: Icons.inbox_outlined, bg: AppColors.primaryTint, fg: AppColors.primaryDark),
        'request_reviewed' when n.data['decision'] == 'approved' => (icon: Icons.event_available_outlined, bg: AppColors.greenSoft, fg: AppColors.greenButton),
        'request_reviewed' => (icon: Icons.event_busy_outlined, bg: AppColors.redSoft, fg: AppColors.redText2),
        'shift_reminder' || 'checkout_reminder' => (icon: Icons.alarm_outlined, bg: AppColors.primaryTint, fg: AppColors.primaryDark),
        _ => (icon: Icons.notifications_none_rounded, bg: AppColors.greyPill, fg: AppColors.slate),
      };

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.instance;
    final text = notificationText(n);
    final look = _look;
    final when = showDay ? '${l10n.weekday(n.createdAt)} ${n.createdAt.day}/${n.createdAt.month} · ${l10n.time(n.createdAt)}' : l10n.time(n.createdAt);

    return Semantics(
      button: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 14),
          decoration: BoxDecoration(border: last ? null : Border(bottom: BorderSide(color: AppColors.greyPill))),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            IconBubble(icon: look.icon, background: look.bg, color: look.fg, size: 40),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Expanded(
                    child: Text(text.title,
                        style: TextStyle(fontSize: 15, height: 1.3, fontWeight: n.read ? FontWeight.w500 : FontWeight.w700, color: AppColors.text)),
                  ),
                  if (!n.read)
                    Padding(
                      padding: const EdgeInsetsDirectional.only(start: 8, top: 6),
                      child: Container(width: 8, height: 8, decoration: BoxDecoration(color: AppColors.primary, shape: BoxShape.circle)),
                    ),
                ]),
                const SizedBox(height: 2),
                Text(text.body,
                    maxLines: expanded ? null : 2,
                    overflow: expanded ? null : TextOverflow.ellipsis,
                    style: TextStyle(fontSize: 14, height: 1.4, color: AppColors.muted)),
                const SizedBox(height: 6),
                Row(children: [
                  Text(when, style: TextStyle(fontSize: 12, color: AppColors.muted)),
                  const Spacer(),
                  if (action != null)
                    Text(tr(action == _Action.selfie ? 'take' : 'reason'),
                        style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: look.fg)),
                ]),
              ]),
            ),
          ]),
        ),
      ),
    );
  }
}

class _Message extends StatelessWidget {
  const _Message({required this.icon, required this.title, this.text, this.action, this.onAction});

  final IconData icon;
  final String title;
  final String? text;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 64, 16, 16),
      child: Column(children: [
        IconBubble(icon: icon, background: AppColors.primaryTint, color: AppColors.primaryDark, size: 64),
        const SizedBox(height: 16),
        Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
        if (text != null) ...[
          const SizedBox(height: 6),
          Text(text!, textAlign: TextAlign.center, style: TextStyle(fontSize: 14, height: 1.4, color: AppColors.muted)),
        ],
        if (action != null) ...[
          const SizedBox(height: 16),
          OutlinedButton(onPressed: onAction, child: Text(action!)),
        ],
      ]),
    );
  }
}
