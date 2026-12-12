import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show DateFormat;
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key});

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen> {
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);
  List<AttendanceDay> _days = [];
  Map<String, dynamic> _summary = {};
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await context.read<AppState>().history(DateFormat('yyyy-MM').format(_month));
      setState(() {
        _days = (res['data'] as List).map((e) => AttendanceDay.fromJson(e as Map<String, dynamic>)).toList();
        _summary = (res['summary'] as Map<String, dynamic>?) ?? {};
      });
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  bool get _isCurrentMonth {
    final now = DateTime.now();
    return _month.year == now.year && _month.month == now.month;
  }

  void _changeMonth(int delta) {
    if (delta > 0 && _isCurrentMonth) return;
    _month = DateTime(_month.year, _month.month + delta);
    _load();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.watch<L10n>();
    final workedMin = (_summary['worked_minutes'] as num?)?.toInt() ?? 0;
    final rtl = Directionality.of(context) == TextDirection.rtl;

    return SafeArea(
      child: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
          children: [
            Text(tr('myAttendance'), style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700)),
            const SizedBox(height: 14),
            AppCard(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
              child: Row(children: [
                IconButton(
                  tooltip: tr('previousMonth'),
                  icon: Icon(rtl ? Icons.chevron_right : Icons.chevron_left),
                  onPressed: () => _changeMonth(-1),
                ),
                Expanded(child: Text(l10n.monthYear(_month), textAlign: TextAlign.center, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600))),
                IconButton(
                  tooltip: tr('nextMonth'),
                  icon: Icon(rtl ? Icons.chevron_left : Icons.chevron_right),
                  onPressed: _isCurrentMonth ? null : () => _changeMonth(1),
                ),
              ]),
            ),
            const SizedBox(height: 12),
            Row(children: [
              _Stat(value: '${_summary['days_present'] ?? 0}', label: tr('days')),
              const SizedBox(width: 8),
              _Stat(value: '${_summary['days_late'] ?? 0}', label: tr('late'), warn: true),
              const SizedBox(width: 8),
              _Stat(value: '${workedMin ~/ 60}${l10n.isArabic ? 'س' : 'h'}', label: tr('worked')),
              const SizedBox(width: 8),
              _Stat(value: '${_summary['outside_minutes'] ?? 0}${l10n.isArabic ? 'د' : 'm'}', label: tr('outside')),
            ]),
            const SizedBox(height: 12),
            if (_loading)
              const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
            else if (_error != null)
              Padding(padding: const EdgeInsets.all(24), child: Text(_error!, textAlign: TextAlign.center))
            else if (_days.isEmpty)
              Padding(padding: const EdgeInsets.all(32), child: Text(tr('noAttendance'), textAlign: TextAlign.center, style: const TextStyle(color: AppColors.muted)))
            else
              AppCard(
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
                child: Column(children: [
                  for (var i = 0; i < _days.length; i++) _DayRow(day: _days[i], last: i == _days.length - 1),
                ]),
              ),
          ],
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.value, required this.label, this.warn = false});

  final String value;
  final String label;
  final bool warn;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 12),
        decoration: BoxDecoration(color: warn ? AppColors.orangeSoft : Colors.white, borderRadius: BorderRadius.circular(16)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(value, style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: warn ? AppColors.orangeButton : AppColors.text)),
          Text(label, style: TextStyle(fontSize: 12, color: warn ? AppColors.orangeText2 : AppColors.muted)),
        ]),
      ),
    );
  }
}

class _DayRow extends StatelessWidget {
  const _DayRow({required this.day, required this.last});

  final AttendanceDay day;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.instance;
    final times = '${l10n.time(day.checkInAt)} → ${day.checkOutAt == null ? '—' : l10n.time(day.checkOutAt!)}'
        '${day.autoCheckedOut ? ' ${tr('auto')}' : ''}'
        '${day.outsideMinutes > 0 ? ' · ${tr('outside')} ${day.outsideMinutes}${l10n.isArabic ? 'د' : 'm'}' : ''}';

    return Container(
      height: 62,
      decoration: BoxDecoration(border: last ? null : const Border(bottom: BorderSide(color: AppColors.greyPill))),
      child: Row(children: [
        Container(
          width: 40,
          height: 40,
          alignment: Alignment.center,
          decoration: const BoxDecoration(color: AppColors.primaryTint, shape: BoxShape.circle),
          child: Text('${day.workDate.day}', style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: AppColors.primaryDark)),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Text(l10n.weekday(day.workDate), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
              if (day.isLate) ...[
                const SizedBox(width: 8),
                Container(
                  height: 22,
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: AppColors.orangePill, borderRadius: BorderRadius.circular(11)),
                  child: Text(tr('lateTag', {'n': day.lateMinutes}), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.orangeText2)),
                ),
              ],
            ]),
            Text(times, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 13, color: AppColors.muted)),
          ]),
        ),
        Text(day.workedMinutes == null ? '—' : l10n.duration(day.workedMinutes!),
            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.textStrong)),
      ]),
    );
  }
}
