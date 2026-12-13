import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key});

  static Future<void> open(BuildContext context) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => const ChangePasswordScreen()));

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _again = TextEditingController();
  bool _show = false;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _again.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    String? problem;
    if (_current.text.isEmpty) {
      problem = tr('currentPasswordNeeded');
    } else if (_next.text.length < 8) {
      problem = tr('passwordTooShort');
    } else if (_next.text != _again.text) {
      problem = tr('passwordsDontMatch');
    } else if (_next.text == _current.text) {
      problem = tr('passwordSame');
    }
    if (problem != null) {
      setState(() => _error = problem);
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final msg = await context.read<AppState>().changePassword(_current.text, _next.text);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    InputDecoration deco(String label) => InputDecoration(
          labelText: label,
          suffixIcon: IconButton(
            tooltip: _show ? tr('hidePassword') : tr('showPassword'),
            icon: Icon(_show ? Icons.visibility_off_outlined : Icons.visibility_outlined),
            onPressed: () => setState(() => _show = !_show),
          ),
        );

    return Scaffold(
      appBar: AppBar(title: Text(tr('changePassword'))),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(20, 8, 20, 24),
          children: [
            Text(tr('changePasswordIntro'), style: TextStyle(fontSize: 14, height: 1.45, color: AppColors.muted)),
            const SizedBox(height: 18),
            TextField(controller: _current, obscureText: !_show, autofillHints: const [AutofillHints.password], decoration: deco(tr('currentPassword'))),
            const SizedBox(height: 14),
            TextField(controller: _next, obscureText: !_show, autofillHints: const [AutofillHints.newPassword], decoration: deco(tr('newPassword'))),
            const SizedBox(height: 14),
            TextField(controller: _again, obscureText: !_show, decoration: deco(tr('repeatPassword')), onSubmitted: (_) => _save()),
            if (_error != null) ...[
              const SizedBox(height: 14),
              Text(_error!, style: TextStyle(color: AppColors.redText2, fontWeight: FontWeight.w600)),
            ],
            const SizedBox(height: 22),
            PillButton(label: tr('savePassword'), busy: _busy, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
