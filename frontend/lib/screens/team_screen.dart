import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

/// Department managers: who is in, late, outside or absent today.
class TeamScreen extends StatefulWidget {
  const TeamScreen({super.key});

  static Future<void> open(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const TeamScreen()));

  @override
  State<TeamScreen> createState() => _TeamScreenState();
}

class _TeamScreenState extends State<TeamScreen> {
  List<TeamMember> _members = [];
  int _pending = 0;
  bool _loading = true;
  String? _error;
  String? _filter;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final res = await context.read<AppState>().team();
      if (mounted) {
        setState(() {
          _members = res.members;
          _pending = res.pendingRequests;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  static const _groups = {
    'in': ['present', 'late', 'left'],
    'outside': ['outside'],
    'absent': ['absent'],
    'away': ['on_leave', 'holiday', 'day_off', 'not_yet'],
  };

  @override
  Widget build(BuildContext context) {
    context.watch<L10n>();
    int count(String g) => _members.where((m) => _groups[g]!.contains(m.status)).length;
    final shown = _filter == null ? _members : _members.where((m) => _groups[_filter]!.contains(m.status)).toList();

    return Scaffold(
      appBar: AppBar(title: Text(tr('myTeam'))),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
            children: [
              if (_loading)
                const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()))
              else if (_error != null)
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(children: [Text(_error!, textAlign: TextAlign.center), TextButton(onPressed: _load, child: Text(tr('tryAgain')))]),
                )
              else ...[
                Wrap(spacing: 8, runSpacing: 8, children: [
                  ChoiceChip(label: Text('${tr('all')} ${_members.length}'), selected: _filter == null, onSelected: (_) => setState(() => _filter = null)),
                  for (final g in _groups.keys)
                    ChoiceChip(label: Text('${tr('team_$g')} ${count(g)}'), selected: _filter == g, onSelected: (_) => setState(() => _filter = g)),
                ]),
                if (_pending > 0) ...[
                  const SizedBox(height: 12),
                  AppCard(
                    color: AppColors.primaryTint,
                    padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
                    child: Row(children: [
                      Icon(Icons.inbox_outlined, color: AppColors.primary),
                      const SizedBox(width: 12),
                      Expanded(child: Text(tr('teamPending', {'n': _pending}), style: TextStyle(fontWeight: FontWeight.w600, color: AppColors.primaryText))),
                    ]),
                  ),
                ],
                const SizedBox(height: 12),
                if (shown.isEmpty)
                  Padding(padding: const EdgeInsets.all(32), child: Text(tr('nobodyHere'), textAlign: TextAlign.center, style: TextStyle(color: AppColors.muted)))
                else
                  AppCard(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                    child: Column(children: [
                      for (var i = 0; i < shown.length; i++) _MemberRow(member: shown[i], last: i == shown.length - 1),
                    ]),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _MemberRow extends StatelessWidget {
  const _MemberRow({required this.member, required this.last});

  final TeamMember member;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final m = member;
    final pill = switch (m.status) {
      'present' => StatusPill.green(tr('team_st_present')),
      'late' => StatusPill.orange(tr('lateMin', {'n': m.lateMinutes})),
      'outside' => StatusPill.orange(tr('outsideArea')),
      'absent' => StatusPill(label: tr('st_absent'), background: AppColors.redSoft, textColor: AppColors.redText2, dot: AppColors.red),
      _ => StatusPill.grey(tr('team_st_${m.status}')),
    };
    final detail = [
      if (m.checkIn != null) '${m.checkIn} → ${m.checkOut ?? '…'}' else if (m.shift != null) m.shift!,
      if (m.jobTitle != null) m.jobTitle!,
    ].join(' · ');

    return Container(
      padding: const EdgeInsets.symmetric(vertical: 12),
      decoration: BoxDecoration(border: last ? null : Border(bottom: BorderSide(color: AppColors.greyPill))),
      child: Row(children: [
        Container(
          width: 40,
          height: 40,
          alignment: Alignment.center,
          decoration: BoxDecoration(color: AppColors.primaryTint, shape: BoxShape.circle),
          child: Text(initials(m.name), style: TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: AppColors.primaryDark)),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(m.name, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis),
            if (detail.isNotEmpty) Text(detail, style: TextStyle(fontSize: 13, color: AppColors.muted), overflow: TextOverflow.ellipsis),
          ]),
        ),
        const SizedBox(width: 8),
        pill,
      ]),
    );
  }
}
