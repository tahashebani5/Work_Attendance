import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../models.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

class ExitReasonScreen extends StatefulWidget {
  const ExitReasonScreen({super.key, required this.exit, this.place});

  final AreaExitInfo exit;
  final String? place;

  @override
  State<ExitReasonScreen> createState() => _ExitReasonScreenState();
}

class _ExitReasonScreenState extends State<ExitReasonScreen> {
  final _details = TextEditingController();
  String? _chip;
  bool _busy = false;

  static const _chipKeys = ['reasonErrand', 'reasonMeeting', 'reasonLunch', 'reasonEmergency', 'reasonPrayer'];

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final details = _details.text.trim();
    final chip = _chip == null ? null : tr(_chip!);
    final reason = [if (chip != null) chip, if (details.isNotEmpty) details].join(' — ');
    if (reason.length < 3) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(tr('writeReason'))));
      return;
    }
    setState(() => _busy = true);
    try {
      final message = await context.read<AppState>().submitExitReason(widget.exit.id, reason);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = L10n.instance;
    final minutes = DateTime.now().difference(widget.exit.exitedAt).inMinutes;

    return Scaffold(
      backgroundColor: Colors.white,
      appBar: AppBar(
        backgroundColor: Colors.white,
        titleSpacing: 0,
        title: Text(tr('whyLeave'), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
      ),
      body: SafeArea(
        child: Column(children: [
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 20),
              children: [
                AppCard(
                  color: AppColors.orangeSoft,
                  border: AppColors.orangeBorder,
                  padding: const EdgeInsets.all(16),
                  child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    const IconBubble(icon: Icons.wrong_location_outlined, background: AppColors.orange, color: Colors.white),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text(tr('leftAt', {'t': l10n.time(widget.exit.exitedAt)}),
                            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: AppColors.orangeText)),
                        const SizedBox(height: 2),
                        Text(tr('outsideFor', {'n': minutes, 'place': widget.place ?? ''}),
                            style: const TextStyle(fontSize: 14, color: AppColors.orangeText2)),
                      ]),
                    ),
                  ]),
                ),
                const SizedBox(height: 24),
                Text(tr('chooseReason'), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.textStrong)),
                const SizedBox(height: 12),
                Wrap(spacing: 10, runSpacing: 10, children: [
                  for (final key in _chipKeys) _ReasonChip(label: tr(key), selected: _chip == key, onTap: () => setState(() => _chip = _chip == key ? null : key)),
                ]),
                const SizedBox(height: 24),
                Text(tr('addDetails'), style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.textStrong)),
                const SizedBox(height: 8),
                TextField(controller: _details, maxLines: 5, minLines: 4, maxLength: 900, style: const TextStyle(fontSize: 16, height: 1.5)),
                Text(tr('managerSees'), style: const TextStyle(fontSize: 13, color: AppColors.muted)),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 0, 20, 16),
            child: PillButton(label: _busy ? tr('sending') : tr('sendReason'), icon: Icons.send_rounded, busy: _busy, onPressed: _send),
          ),
        ]),
      ),
    );
  }
}

class _ReasonChip extends StatelessWidget {
  const _ReasonChip({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      selected: selected,
      button: true,
      child: Material(
        color: selected ? AppColors.primarySoft : Colors.white,
        shape: StadiumBorder(side: BorderSide(color: selected ? AppColors.primary : AppColors.border)),
        child: InkWell(
          customBorder: const StadiumBorder(),
          onTap: onTap,
          child: Container(
            height: 44,
            padding: const EdgeInsets.symmetric(horizontal: 18),
            alignment: Alignment.center,
            child: Text(label,
                style: TextStyle(fontSize: 15, fontWeight: selected ? FontWeight.w600 : FontWeight.w500, color: selected ? AppColors.primaryText : AppColors.textStrong)),
          ),
        ),
      ),
    );
  }
}
