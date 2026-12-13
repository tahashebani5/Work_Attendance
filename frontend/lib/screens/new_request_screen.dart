import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart' show DateFormat;
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../models.dart';
import '../notification_text.dart' show requestTypeLabel;
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

/// Form for a new leave / permission / field work / attendance correction request.
/// Pops with the success message when sent.
class NewRequestScreen extends StatefulWidget {
  const NewRequestScreen({super.key, this.balance});

  final LeaveBalance? balance;

  @override
  State<NewRequestScreen> createState() => _NewRequestScreenState();
}

class _NewRequestScreenState extends State<NewRequestScreen> {
  String _type = 'leave';
  String _leaveType = 'annual';
  late DateTime _from;
  DateTime? _to;
  TimeOfDay? _start;
  TimeOfDay? _end;
  final _place = TextEditingController();
  final _reason = TextEditingController();
  File? _attachment;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _from = DateTime(now.year, now.month, now.day);
  }

  @override
  void dispose() {
    _place.dispose();
    _reason.dispose();
    super.dispose();
  }

  DateTime get _today {
    final n = DateTime.now();
    return DateTime(n.year, n.month, n.day);
  }

  void _setType(String type) {
    setState(() {
      _type = type;
      _error = null;
      _start = null;
      _end = null;
      _to = null;
      if (type == 'correction' && _from.isAfter(_today)) _from = _today;
    });
  }

  Future<void> _pickDate({required bool end}) async {
    final first = _type == 'correction' ? _today.subtract(const Duration(days: 60)) : (_type == 'leave' ? _today.subtract(const Duration(days: 30)) : _today);
    final last = _type == 'correction' ? _today : _today.add(const Duration(days: 365));
    final initial = end ? (_to ?? _from) : _from;
    final picked = await showDatePicker(
      context: context,
      initialDate: initial.isBefore(first) ? first : (initial.isAfter(last) ? last : initial),
      firstDate: end ? _from : first,
      lastDate: last,
    );
    if (picked == null) return;
    setState(() {
      if (end) {
        _to = picked;
      } else {
        _from = picked;
        if (_to != null && _to!.isBefore(picked)) _to = picked;
      }
    });
  }

  Future<void> _pickTime({required bool end}) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: (end ? _end : _start) ?? (end ? const TimeOfDay(hour: 12, minute: 0) : const TimeOfDay(hour: 10, minute: 0)),
      builder: (context, child) => MediaQuery(data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true), child: child!),
    );
    if (picked == null) return;
    setState(() => end ? _end = picked : _start = picked);
  }

  Future<void> _pickAttachment(ImageSource source) async {
    final file = await ImagePicker().pickImage(source: source, imageQuality: 75, maxWidth: 2000);
    if (file != null) setState(() => _attachment = File(file.path));
  }

  String _hm(TimeOfDay t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  /// Local checks so the employee sees a clear message before sending. The server checks again.
  String? _validate() {
    if (_reason.text.trim().length < 3) return tr('reasonNeeded');
    switch (_type) {
      case 'permission':
        if (_start == null || _end == null) return tr('permissionTimesNeeded');
        if (_end!.hour * 60 + _end!.minute <= _start!.hour * 60 + _start!.minute) return tr('returnAfterLeave');
      case 'field_work':
        if (_place.text.trim().isEmpty) return tr('placeNeeded');
      case 'correction':
        if (_start == null && _end == null) return tr('correctionTimesNeeded');
    }
    return null;
  }

  Future<void> _send() async {
    final problem = _validate();
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final date = DateFormat('yyyy-MM-dd');
      final message = await context.read<AppState>().sendRequest({
        'type': _type,
        if (_type == 'leave') 'leave_type': _leaveType,
        'starts_on': date.format(_from),
        if (_type == 'leave') 'ends_on': date.format(_to ?? _from),
        if (_start != null) 'start_time': _hm(_start!),
        if (_end != null) 'end_time': _hm(_end!),
        if (_type == 'field_work') 'place': _place.text.trim(),
        'reason': _reason.text.trim(),
      }, _attachment);
      if (mounted) Navigator.of(context).pop(message);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (_) {
      if (mounted) setState(() => _error = tr('somethingWrong'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.instance;
    final b = widget.balance;

    Widget field(String label, String value, IconData icon, VoidCallback onTap) => Expanded(
          child: InkWell(
            borderRadius: BorderRadius.circular(16),
            onTap: onTap,
            child: InputDecorator(
              decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon, size: 20)),
              child: Text(value, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
            ),
          ),
        );

    final isLeave = _type == 'leave';
    final timeLabels = switch (_type) {
      'correction' => (tr('realCheckIn'), tr('realCheckOut')),
      'permission' => (tr('leaveAt'), tr('backAt')),
      _ => (tr('fromTime'), tr('toTime')),
    };

    return Scaffold(
      appBar: AppBar(title: Text(tr('newRequest'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
          children: [
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final t in EmployeeRequest.types)
                ChoiceChip(
                  label: Text(t == 'leave' ? tr('reqLeave') : requestTypeLabel(t, null)),
                  selected: _type == t,
                  onSelected: (_) => _setType(t),
                ),
            ]),
            const SizedBox(height: 8),
            Text(tr('reqHelp_$_type'), style: TextStyle(fontSize: 13, height: 1.4, color: AppColors.muted)),
            const SizedBox(height: 18),
            if (isLeave) ...[
              DropdownButtonFormField<String>(
                initialValue: _leaveType,
                decoration: InputDecoration(labelText: tr('leaveType')),
                items: [for (final t in EmployeeRequest.leaveTypes) DropdownMenuItem(value: t, child: Text(tr('leave_$t')))],
                onChanged: (v) => setState(() => _leaveType = v ?? 'annual'),
              ),
              if (_leaveType == 'annual' && b != null)
                Padding(
                  padding: const EdgeInsets.only(top: 6, left: 4, right: 4),
                  child: Text(tr('daysLeft', {'n': b.left}), style: TextStyle(fontSize: 13, color: AppColors.muted)),
                ),
              const SizedBox(height: 14),
            ],
            Row(children: [
              field(isLeave ? tr('firstDay') : tr('date'), l10n.shortDate(_from), Icons.event_outlined, () => _pickDate(end: false)),
              if (isLeave) ...[
                const SizedBox(width: 10),
                field(tr('lastDay'), l10n.shortDate(_to ?? _from), Icons.event_outlined, () => _pickDate(end: true)),
              ],
            ]),
            if (!isLeave) ...[
              const SizedBox(height: 14),
              Row(children: [
                field(timeLabels.$1, _start == null ? '—' : _hm(_start!), Icons.schedule, () => _pickTime(end: false)),
                const SizedBox(width: 10),
                field(timeLabels.$2, _end == null ? '—' : _hm(_end!), Icons.schedule, () => _pickTime(end: true)),
              ]),
              if (_type == 'field_work')
                Padding(
                  padding: const EdgeInsets.only(top: 6, left: 4, right: 4),
                  child: Text(tr('timesOptional'), style: TextStyle(fontSize: 13, color: AppColors.muted)),
                ),
            ],
            if (_type == 'field_work') ...[
              const SizedBox(height: 14),
              TextField(controller: _place, maxLength: 191, decoration: InputDecoration(labelText: tr('placeLabel'), counterText: '')),
            ],
            const SizedBox(height: 14),
            TextField(
              controller: _reason,
              maxLength: 1000,
              minLines: 3,
              maxLines: 6,
              decoration: InputDecoration(labelText: tr('reasonLabel'), alignLabelWithHint: true),
            ),
            if (isLeave || _type == 'correction') ...[
              const SizedBox(height: 6),
              Text(tr('attachment'), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              if (_attachment != null)
                AppCard(
                  padding: const EdgeInsets.all(10),
                  child: Row(children: [
                    ClipRRect(borderRadius: BorderRadius.circular(10), child: Image.file(_attachment!, width: 56, height: 56, fit: BoxFit.cover)),
                    const SizedBox(width: 12),
                    Expanded(child: Text(tr('attachmentAdded'), style: const TextStyle(fontWeight: FontWeight.w600))),
                    IconButton(tooltip: tr('remove'), onPressed: () => setState(() => _attachment = null), icon: const Icon(Icons.close)),
                  ]),
                )
              else
                Row(children: [
                  OutlinedButton.icon(onPressed: () => _pickAttachment(ImageSource.camera), icon: const Icon(Icons.photo_camera_outlined), label: Text(tr('takePhoto'))),
                  const SizedBox(width: 10),
                  OutlinedButton.icon(onPressed: () => _pickAttachment(ImageSource.gallery), icon: const Icon(Icons.photo_library_outlined), label: Text(tr('fromGallery'))),
                ]),
              const SizedBox(height: 4),
              Text(tr('attachmentHint'), style: TextStyle(fontSize: 12, color: AppColors.muted)),
            ],
            if (_error != null) ...[
              const SizedBox(height: 14),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(color: AppColors.redSoft, borderRadius: BorderRadius.circular(14)),
                child: Text(_error!, style: TextStyle(color: AppColors.redText2, fontWeight: FontWeight.w600)),
              ),
            ],
            const SizedBox(height: 20),
            PillButton(label: tr('sendRequest'), icon: Icons.send_rounded, busy: _busy, onPressed: _send),
          ],
        ),
      ),
    );
  }
}
