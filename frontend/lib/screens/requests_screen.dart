import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../models.dart';
import '../notification_text.dart' show requestTypeLabel;
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';
import 'new_request_screen.dart';

/// The employee's leave / permission / field work / correction requests and leave balance.
class RequestsScreen extends StatefulWidget {
  const RequestsScreen({super.key});

  @override
  State<RequestsScreen> createState() => _RequestsScreenState();
}

class _RequestsScreenState extends State<RequestsScreen> {
  List<EmployeeRequest> _items = [];
  LeaveBalance? _balance;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = _items.isEmpty;
      _error = null;
    });
    try {
      final res = await context.read<AppState>().requests();
      if (!mounted) return;
      setState(() {
        _items = res.items;
        _balance = res.balance;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _new() async {
    final sent = await Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => NewRequestScreen(balance: _balance)));
    if (sent != null && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(sent)));
      _load();
    }
  }

  Future<void> _cancel(EmployeeRequest r) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(tr('cancelRequestQuestion')),
        content: Text('${requestTypeLabel(r.type, r.leaveType)} · ${L10n.instance.shortDate(r.startsOn)}'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: Text(tr('keep'))),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: AppColors.red),
            onPressed: () => Navigator.pop(c, true),
            child: Text(tr('cancelRequest')),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    try {
      final msg = await context.read<AppState>().cancelRequest(r.id);
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
      _load();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message), backgroundColor: AppColors.red));
    }
  }

  @override
  Widget build(BuildContext context) {
    context.watch<L10n>();
    final b = _balance;

    return SafeArea(
      child: Stack(children: [
        RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 100),
            children: [
              Text(tr('requests'), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700)),
              const SizedBox(height: 4),
              Text(tr('requestsIntro'), style: TextStyle(fontSize: 14, height: 1.4, color: AppColors.muted)),
              const SizedBox(height: 14),
              if (b != null) _BalanceCard(balance: b),
              const SizedBox(height: 14),
              if (_loading)
                const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
              else if (_error != null)
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(children: [
                    Text(_error!, textAlign: TextAlign.center),
                    TextButton(onPressed: _load, child: Text(tr('tryAgain'))),
                  ]),
                )
              else if (_items.isEmpty)
                Padding(
                  padding: const EdgeInsets.all(32),
                  child: Text(tr('noRequests'), textAlign: TextAlign.center, style: TextStyle(color: AppColors.muted, height: 1.4)),
                )
              else
                for (final r in _items) ...[
                  _RequestCard(request: r, onCancel: r.isPending ? () => _cancel(r) : null),
                  const SizedBox(height: 10),
                ],
            ],
          ),
        ),
        PositionedDirectional(
          end: 20,
          bottom: 20,
          child: FloatingActionButton.extended(
            heroTag: 'new-request',
            onPressed: _new,
            backgroundColor: AppColors.primary,
            foregroundColor: Colors.white,
            icon: const Icon(Icons.add),
            label: Text(tr('newRequest'), style: const TextStyle(fontWeight: FontWeight.w700)),
          ),
        ),
      ]),
    );
  }
}

class _BalanceCard extends StatelessWidget {
  const _BalanceCard({required this.balance});

  final LeaveBalance balance;

  @override
  Widget build(BuildContext context) {
    final b = balance;
    final usedPart = b.allowance == 0 ? 0.0 : (b.used / b.allowance).clamp(0.0, 1.0);
    final pendingPart = b.allowance == 0 ? 0.0 : ((b.used + b.pending) / b.allowance).clamp(0.0, 1.0);

    return AppCard(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          IconBubble(icon: Icons.beach_access_outlined, background: AppColors.primaryTint, color: AppColors.primary, round: false),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(tr('annualLeaveYear', {'y': b.year}), style: TextStyle(fontSize: 13, color: AppColors.muted)),
              Text(tr('daysLeft', {'n': b.left}), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
            ]),
          ),
          Text('${b.left}/${b.allowance}', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.muted)),
        ]),
        const SizedBox(height: 14),
        ClipRRect(
          borderRadius: BorderRadius.circular(6),
          child: SizedBox(
            height: 10,
            child: Stack(children: [
              Container(color: AppColors.greyPill),
              FractionallySizedBox(widthFactor: pendingPart, child: Container(color: AppColors.orangeBorder)),
              FractionallySizedBox(widthFactor: usedPart, child: Container(color: AppColors.primary)),
            ]),
          ),
        ),
        const SizedBox(height: 8),
        Text(tr('balanceDetail', {'used': b.used, 'pending': b.pending}), style: TextStyle(fontSize: 13, color: AppColors.muted)),
      ]),
    );
  }
}

class _RequestCard extends StatelessWidget {
  const _RequestCard({required this.request, this.onCancel});

  final EmployeeRequest request;
  final VoidCallback? onCancel;

  @override
  Widget build(BuildContext context) {
    final r = request;
    final l10n = L10n.instance;
    final when = r.oneDay ? l10n.shortDate(r.startsOn) : '${l10n.shortDate(r.startsOn)} – ${l10n.shortDate(r.endsOn)}';
    final times = r.type == 'correction'
        ? tr('correctionTimes', {'a': r.startTime ?? '—', 'b': r.endTime ?? '—'})
        : (r.startTime != null ? '${r.startTime} – ${r.endTime ?? '…'}' : null);

    final pill = switch (r.status) {
      'approved' => StatusPill.green(tr('approved')),
      'rejected' => StatusPill(label: tr('rejected'), background: AppColors.redSoft, textColor: AppColors.redText2, dot: AppColors.red),
      'cancelled' => StatusPill.grey(tr('cancelled')),
      _ => StatusPill.orange(tr('pending')),
    };

    return AppCard(
      padding: const EdgeInsets.fromLTRB(18, 16, 12, 14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          IconBubble(icon: _icon(r.type), background: AppColors.primaryTint, color: AppColors.primary, size: 40, round: false),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(requestTypeLabel(r.type, r.leaveType), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              Text([when, if (r.type == 'leave') tr('nDays', {'n': r.days}), if (times != null) times].join(' · '),
                  style: TextStyle(fontSize: 13, color: AppColors.muted)),
            ]),
          ),
          pill,
        ]),
        const SizedBox(height: 10),
        Text(r.place != null ? '${r.place} — ${r.reason}' : r.reason, style: TextStyle(fontSize: 14, height: 1.4, color: AppColors.textStrong)),
        if (r.reviewNote != null && r.reviewNote!.isNotEmpty) ...[
          const SizedBox(height: 8),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(10),
            decoration: BoxDecoration(color: AppColors.field, borderRadius: BorderRadius.circular(12)),
            child: Text(tr('managerNote', {'note': r.reviewNote}), style: TextStyle(fontSize: 13, height: 1.4, color: AppColors.muted)),
          ),
        ],
        if (onCancel != null)
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: TextButton(onPressed: onCancel, style: TextButton.styleFrom(foregroundColor: AppColors.redText2), child: Text(tr('cancelRequest'))),
          ),
      ]),
    );
  }

  static IconData _icon(String type) => switch (type) {
        'leave' => Icons.beach_access_outlined,
        'permission' => Icons.directions_walk,
        'field_work' => Icons.directions_car_outlined,
        _ => Icons.edit_calendar_outlined,
      };
}
