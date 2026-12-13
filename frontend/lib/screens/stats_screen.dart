import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show DateFormat;
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

/// Monthly numbers: attendance and on-time rates, hours per day, a calendar of the month,
/// and the monthly statement as a PDF.
class StatsScreen extends StatefulWidget {
  const StatsScreen({super.key});

  static Future<void> open(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const StatsScreen()));

  @override
  State<StatsScreen> createState() => _StatsScreenState();
}

class _StatsScreenState extends State<StatsScreen> {
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);
  MonthStats? _stats;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  bool get _isCurrentMonth {
    final now = DateTime.now();
    return _month.year == now.year && _month.month == now.month;
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final s = await context.read<AppState>().stats(DateFormat('yyyy-MM').format(_month));
      if (mounted) setState(() => _stats = s);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _changeMonth(int delta) {
    if (delta > 0 && _isCurrentMonth) return;
    _month = DateTime(_month.year, _month.month + delta);
    _load();
  }

  Future<void> _openPdf() async {
    final url = _stats?.pdfUrl;
    if (url == null) return;
    final ok = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
    if (!ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(tr('cannotOpenPdf'))));
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.watch<L10n>();
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final s = _stats;

    return Scaffold(
      appBar: AppBar(title: Text(tr('myStats'))),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
            children: [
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
              const SizedBox(height: 14),
              if (_loading && s == null)
                const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()))
              else if (_error != null)
                Padding(
                  padding: const EdgeInsets.all(24),
                  child: Column(children: [Text(_error!, textAlign: TextAlign.center), TextButton(onPressed: _load, child: Text(tr('tryAgain')))]),
                )
              else if (s != null) ...[
                Row(children: [
                  Expanded(child: _RingCard(label: tr('attendanceRate'), value: s.rate('attendance_rate'), previous: s.previousRate('attendance_rate'), color: AppColors.green)),
                  const SizedBox(width: 10),
                  Expanded(child: _RingCard(label: tr('onTimeRate'), value: s.rate('on_time_rate'), previous: s.previousRate('on_time_rate'), color: AppColors.primary)),
                ]),
                const SizedBox(height: 10),
                Row(children: [
                  _Number(value: l10n.duration(s.total('worked_minutes')), label: tr('worked')),
                  const SizedBox(width: 8),
                  _Number(value: l10n.duration(s.total('overtime_minutes')), label: tr('overtime')),
                  const SizedBox(width: 8),
                  _Number(value: '${s.total('late_days')}', label: tr('late'), warn: s.total('late_days') > 0),
                  const SizedBox(width: 8),
                  _Number(value: '${s.total('absent')}', label: tr('absent'), warn: s.total('absent') > 0),
                ]),
                const SizedBox(height: 14),
                AppCard(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(tr('hoursPerDay'), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 14),
                    SizedBox(height: 150, child: _HoursChart(days: s.days, rtl: rtl)),
                  ]),
                ),
                const SizedBox(height: 14),
                AppCard(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(tr('monthCalendar'), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 12),
                    _Calendar(days: s.days),
                    const SizedBox(height: 12),
                    const _Legend(),
                  ]),
                ),
                const SizedBox(height: 14),
                if (s.total('on_time_streak') >= 3)
                  AppCard(
                    color: AppColors.greenSoft,
                    padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 14),
                    child: Row(children: [
                      IconBubble(icon: Icons.local_fire_department_outlined, background: AppColors.green, color: Colors.white, size: 40),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Text(tr('streak', {'n': s.total('on_time_streak')}),
                            style: TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.greenText)),
                      ),
                    ]),
                  ),
                const SizedBox(height: 18),
                PillButton(label: tr('downloadStatement'), icon: Icons.picture_as_pdf_outlined, outlined: true, onPressed: _openPdf),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// A rate (0–100 %) as a ring, with the change from last month.
class _RingCard extends StatelessWidget {
  const _RingCard({required this.label, required this.value, required this.previous, required this.color});

  final String label;
  final int? value;
  final int? previous;
  final Color color;

  @override
  Widget build(BuildContext context) {
    final diff = value != null && previous != null ? value! - previous! : null;
    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Row(children: [
        SizedBox(
          width: 58,
          height: 58,
          child: CustomPaint(
            painter: _RingPainter(fraction: (value ?? 0) / 100, color: color, track: AppColors.greyPill),
            child: Center(child: Text(value == null ? '—' : '$value%', style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700))),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(label, style: TextStyle(fontSize: 13, height: 1.3, color: AppColors.muted)),
            if (diff != null && diff != 0)
              Text('${diff > 0 ? '▲' : '▼'} ${diff.abs()}% ${tr('vsLastMonth')}',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: diff > 0 ? AppColors.greenText2 : AppColors.redText2)),
          ]),
        ),
      ]),
    );
  }
}

class _RingPainter extends CustomPainter {
  _RingPainter({required this.fraction, required this.color, required this.track});

  final double fraction;
  final Color color;
  final Color track;

  @override
  void paint(Canvas canvas, Size size) {
    const stroke = 7.0;
    final rect = Offset.zero & size;
    final paint = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke
      ..strokeCap = StrokeCap.round;
    canvas.drawArc(rect.deflate(stroke / 2), 0, math.pi * 2, false, paint..color = track);
    if (fraction > 0) {
      canvas.drawArc(rect.deflate(stroke / 2), -math.pi / 2, math.pi * 2 * fraction.clamp(0, 1), false, paint..color = color);
    }
  }

  @override
  bool shouldRepaint(_RingPainter old) => old.fraction != fraction || old.color != color || old.track != track;
}

class _Number extends StatelessWidget {
  const _Number({required this.value, required this.label, this.warn = false});

  final String value;
  final String label;
  final bool warn;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 12),
        decoration: BoxDecoration(color: warn ? AppColors.orangeSoft : AppColors.card, borderRadius: BorderRadius.circular(16)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(value, style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: warn ? AppColors.orangeButton : AppColors.text)),
          ),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, color: warn ? AppColors.orangeText2 : AppColors.muted)),
        ]),
      ),
    );
  }
}

/// Bars of hours worked per day; overtime stacked on top in another color.
class _HoursChart extends StatelessWidget {
  const _HoursChart({required this.days, required this.rtl});

  final List<StatsDay> days;
  final bool rtl;

  @override
  Widget build(BuildContext context) {
    final worked = days.where((d) => (d.workedMinutes ?? 0) > 0).toList();
    if (worked.isEmpty) {
      return Center(child: Text(tr('noHoursYet'), style: TextStyle(color: AppColors.muted)));
    }
    return Semantics(
      label: tr('hoursPerDay'),
      child: CustomPaint(
        size: Size.infinite,
        painter: _BarsPainter(
          days: days,
          rtl: rtl,
          bar: AppColors.primary,
          extra: AppColors.orange,
          late: AppColors.orangeBorder,
          grid: AppColors.divider,
          label: AppColors.muted,
        ),
      ),
    );
  }
}

class _BarsPainter extends CustomPainter {
  _BarsPainter({required this.days, required this.rtl, required this.bar, required this.extra, required this.late, required this.grid, required this.label});

  final List<StatsDay> days;
  final bool rtl;
  final Color bar;
  final Color extra;
  final Color late;
  final Color grid;
  final Color label;

  @override
  void paint(Canvas canvas, Size size) {
    const bottom = 18.0;
    final chartH = size.height - bottom;
    final maxMin = math.max(600, days.fold<int>(0, (m, d) => math.max(m, d.workedMinutes ?? 0))).toDouble();
    final slot = size.width / days.length;
    final w = math.max(2.0, slot * 0.6);

    // 8-hour guide line.
    final y8 = chartH - chartH * (480 / maxMin);
    canvas.drawLine(Offset(0, y8), Offset(size.width, y8), Paint()
      ..color = grid
      ..strokeWidth = 1);
    _text(canvas, '8h', Offset(rtl ? size.width - 16 : 0, y8 - 14), label);

    for (var i = 0; i < days.length; i++) {
      final d = days[i];
      final x = rtl ? size.width - (i + 0.5) * slot : (i + 0.5) * slot;
      final total = (d.workedMinutes ?? 0).toDouble();
      if (total > 0) {
        final ot = d.overtimeMinutes.toDouble().clamp(0, total);
        final h = chartH * (total / maxMin);
        final otH = chartH * (ot / maxMin);
        final r = Radius.circular(math.min(3, w / 2));
        canvas.drawRRect(RRect.fromRectAndCorners(Rect.fromLTWH(x - w / 2, chartH - h, w, h), topLeft: r, topRight: r),
            Paint()..color = d.status == 'late' ? late : bar);
        if (otH > 0) {
          canvas.drawRRect(RRect.fromRectAndCorners(Rect.fromLTWH(x - w / 2, chartH - h, w, otH), topLeft: r, topRight: r), Paint()..color = extra);
        }
      }
      if (d.date.day == 1 || d.date.day % 5 == 0) {
        _text(canvas, '${d.date.day}', Offset(x - 6, chartH + 3), label);
      }
    }
  }

  void _text(Canvas canvas, String s, Offset at, Color color) {
    final tp = TextPainter(text: TextSpan(text: s, style: TextStyle(fontSize: 10, color: color)), textDirection: TextDirection.ltr)..layout();
    tp.paint(canvas, at);
  }

  @override
  bool shouldRepaint(_BarsPainter old) => old.days != days || old.bar != bar;
}

Color _statusColor(String status) => switch (status) {
      'present' => AppColors.green,
      'late' => AppColors.orange,
      'absent' => AppColors.red,
      'leave' => AppColors.primary,
      'holiday' => const Color(0xFF8B5CF6),
      _ => AppColors.greyPill,
    };

/// The month as a grid (week rows, Monday first), each day colored by what happened.
class _Calendar extends StatelessWidget {
  const _Calendar({required this.days});

  final List<StatsDay> days;

  @override
  Widget build(BuildContext context) {
    if (days.isEmpty) return const SizedBox.shrink();
    final l10n = L10n.instance;
    final lead = days.first.date.weekday - 1;
    final cells = <Widget>[
      for (var i = 0; i < 7; i++)
        Center(
          child: Text(l10n.weekday(DateTime(2024, 1, 1 + i)).characters.first,
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.muted)),
        ),
      for (var i = 0; i < lead; i++) const SizedBox.shrink(),
      for (final d in days)
        Tooltip(
          message: '${l10n.shortDate(d.date)} · ${tr('st_${d.status}')}${d.holiday != null ? ' · ${d.holiday}' : ''}'
              '${d.checkIn != null ? ' · ${d.checkIn} → ${d.checkOut ?? '—'}' : ''}',
          child: Container(
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: d.status == 'upcoming' || d.status == 'day_off' ? Colors.transparent : _statusColor(d.status).withValues(alpha: 0.16),
              borderRadius: BorderRadius.circular(10),
              border: d.status == 'upcoming' ? Border.all(color: AppColors.divider) : null,
            ),
            child: Text('${d.date.day}',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: d.status == 'upcoming' || d.status == 'day_off' ? AppColors.muted : _statusColor(d.status),
                )),
          ),
        ),
    ];
    return GridView.count(
      crossAxisCount: 7,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: 6,
      crossAxisSpacing: 6,
      children: cells,
    );
  }
}

class _Legend extends StatelessWidget {
  const _Legend();

  @override
  Widget build(BuildContext context) {
    return Wrap(spacing: 14, runSpacing: 6, children: [
      for (final s in ['present', 'late', 'absent', 'leave', 'holiday'])
        Row(mainAxisSize: MainAxisSize.min, children: [
          Container(width: 10, height: 10, decoration: BoxDecoration(color: _statusColor(s), shape: BoxShape.circle)),
          const SizedBox(width: 6),
          Text(tr('st_$s'), style: TextStyle(fontSize: 12, color: AppColors.muted)),
        ]),
    ]);
  }
}
