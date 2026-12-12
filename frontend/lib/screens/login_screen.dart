import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../i18n.dart';
import '../services/api.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/ui.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _login = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _hidePassword = true;
  String? _error;

  @override
  void dispose() {
    _login.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<AppState>().login(_login.text, _password.text);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } catch (_) {
      setState(() => _error = tr('somethingWrong'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Widget _label(String text) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Text(text, style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: AppColors.textStrong)),
      );

  @override
  Widget build(BuildContext context) {
    final l10n = context.watch<L10n>();

    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, box) => SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(24, 40, 24, 24),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: box.maxHeight - 64),
              child: IntrinsicHeight(
                child: Form(
                  key: _form,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Center(
                        child: Container(
                          width: 72,
                          height: 72,
                          decoration: BoxDecoration(color: AppColors.primary, borderRadius: BorderRadius.circular(22)),
                          child: const Icon(Icons.where_to_vote_outlined, color: Colors.white, size: 36),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Text(tr('appName'), textAlign: TextAlign.center, style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.primary)),
                      const SizedBox(height: 8),
                      Text(tr('welcomeBack'), textAlign: TextAlign.center, style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w700)),
                      const SizedBox(height: 8),
                      Text(tr('loginSubtitle'), textAlign: TextAlign.center, style: const TextStyle(fontSize: 15, height: 1.45, color: AppColors.muted)),
                      const SizedBox(height: 36),
                      _label(tr('loginField')),
                      TextFormField(
                        controller: _login,
                        keyboardType: TextInputType.emailAddress,
                        textInputAction: TextInputAction.next,
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w500),
                        validator: (v) => (v == null || v.trim().isEmpty) ? tr('required') : null,
                      ),
                      const SizedBox(height: 18),
                      _label(tr('password')),
                      TextFormField(
                        controller: _password,
                        obscureText: _hidePassword,
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w500),
                        decoration: InputDecoration(
                          suffixIcon: IconButton(
                            tooltip: _hidePassword ? tr('showPassword') : tr('hidePassword'),
                            icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined, color: AppColors.muted),
                            onPressed: () => setState(() => _hidePassword = !_hidePassword),
                          ),
                        ),
                        onFieldSubmitted: (_) => _submit(),
                        validator: (v) => (v == null || v.isEmpty) ? tr('required') : null,
                      ),
                      if (_error != null) ...[
                        const SizedBox(height: 18),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
                          decoration: BoxDecoration(color: AppColors.redSoft, borderRadius: BorderRadius.circular(16)),
                          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            const Icon(Icons.warning_amber_rounded, color: AppColors.redText2, size: 20),
                            const SizedBox(width: 12),
                            Expanded(child: Text(_error!, style: const TextStyle(fontSize: 14, height: 1.4, color: AppColors.redText2))),
                          ]),
                        ),
                      ],
                      const SizedBox(height: 22),
                      PillButton(label: tr('login'), onPressed: _submit, busy: _busy),
                      const Spacer(),
                      const SizedBox(height: 24),
                      Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                        _LangChip(label: 'English', selected: !l10n.isArabic, onTap: () => l10n.setLanguage('en')),
                        const SizedBox(width: 8),
                        _LangChip(label: 'العربية', selected: l10n.isArabic, onTap: () => l10n.setLanguage('ar')),
                      ]),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _LangChip extends StatelessWidget {
  const _LangChip({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? AppColors.primarySoft : Colors.white,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(20),
        side: selected ? BorderSide.none : const BorderSide(color: AppColors.border),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          alignment: Alignment.center,
          child: Text(label, style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: selected ? AppColors.primaryDark : AppColors.textStrong)),
        ),
      ),
    );
  }
}
