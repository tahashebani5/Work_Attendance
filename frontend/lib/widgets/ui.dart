import 'package:flutter/material.dart';

import '../i18n.dart';
import '../theme.dart';

/// White rounded card (radius 24) used across the screens.
class AppCard extends StatelessWidget {
  const AppCard({super.key, required this.child, this.color, this.padding = const EdgeInsets.all(20), this.border});

  final Widget child;
  final Color? color;
  final EdgeInsetsGeometry padding;
  final Color? border;

  @override
  Widget build(BuildContext context) {
    // A Material (not a colored box), so list tiles and buttons inside show their tap ripple.
    return SizedBox(
      width: double.infinity,
      child: Material(
        color: color ?? AppColors.card,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(24),
          side: border == null ? BorderSide.none : BorderSide(color: border!),
        ),
        child: Padding(padding: padding, child: child),
      ),
    );
  }
}

/// Round or rounded-square icon holder.
class IconBubble extends StatelessWidget {
  const IconBubble({super.key, required this.icon, required this.background, required this.color, this.size = 44, this.round = true});

  final IconData icon;
  final Color background;
  final Color color;
  final double size;
  final bool round;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(round ? size / 2 : 14)),
      child: Icon(icon, color: color, size: size / 2),
    );
  }
}

/// Small rounded status label with a colored dot.
class StatusPill extends StatelessWidget {
  const StatusPill({super.key, required this.label, required this.background, required this.textColor, required this.dot});

  final String label;
  final Color background;
  final Color textColor;
  final Color dot;

  factory StatusPill.grey(String label) => StatusPill(label: label, background: AppColors.greyPill, textColor: AppColors.muted, dot: AppColors.greyDot);
  factory StatusPill.green(String label) => StatusPill(label: label, background: AppColors.greenHalo, textColor: AppColors.greenPillText, dot: AppColors.green);
  factory StatusPill.orange(String label) => StatusPill(label: label, background: AppColors.orangePill, textColor: AppColors.orangeText2, dot: AppColors.orange);

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 28,
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(14)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Container(width: 8, height: 8, decoration: BoxDecoration(color: dot, shape: BoxShape.circle)),
        const SizedBox(width: 6),
        Text(label, style: TextStyle(color: textColor, fontSize: 13, fontWeight: FontWeight.w600)),
      ]),
    );
  }
}

/// Full-width pill button (height 56 by default).
class PillButton extends StatelessWidget {
  const PillButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.color,
    this.textColor = Colors.white,
    this.height = 56,
    this.outlined = false,
    this.busy = false,
    this.fontSize = 17,
    this.letterSpacing = 0,
  });

  final String label;
  final VoidCallback? onPressed;
  final IconData? icon;
  final Color? color;
  final Color textColor;
  final double height;
  final bool outlined;
  final bool busy;
  final double fontSize;
  final double letterSpacing;

  @override
  Widget build(BuildContext context) {
    final enabled = onPressed != null && !busy;
    final bg = outlined ? AppColors.card : (enabled || busy ? (color ?? AppColors.primary) : AppColors.disabled);
    final fg = outlined ? (enabled || busy ? AppColors.textStrong : AppColors.muted) : (enabled || busy ? textColor : AppColors.muted);

    return SizedBox(
      width: double.infinity,
      height: height,
      child: Material(
        color: bg,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(height / 2),
          side: outlined ? BorderSide(color: AppColors.border) : BorderSide.none,
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(height / 2),
          onTap: enabled ? onPressed : null,
          child: Center(
            child: busy
                ? SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: fg))
                : Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 20),
                    child: Row(mainAxisSize: MainAxisSize.min, children: [
                      if (icon != null) ...[Icon(icon, color: fg, size: 22), const SizedBox(width: 10)],
                      Flexible(
                        child: Text(label,
                            textAlign: TextAlign.center,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(color: fg, fontSize: fontSize, height: 1.2, fontWeight: FontWeight.w700, letterSpacing: letterSpacing)),
                      ),
                    ]),
                  ),
          ),
        ),
      ),
    );
  }
}

/// Green / red / grey card showing distance from the office.
class LocationStatusCard extends StatelessWidget {
  const LocationStatusCard({super.key, required this.inside, this.distance, this.accuracy, this.waiting = false});

  final bool? inside;
  final double? distance;
  final double? accuracy;
  final bool waiting;

  @override
  Widget build(BuildContext context) {
    if (inside == null || distance == null) {
      return AppCard(
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 18),
        child: Row(children: [
          IconBubble(icon: Icons.gps_not_fixed, background: AppColors.greyPill, color: AppColors.muted),
          const SizedBox(width: 14),
          Expanded(child: Text(waiting ? tr('waitingGps') : tr('checkingLocation'), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600))),
        ]),
      );
    }

    final ok = inside!;
    return AppCard(
      color: ok ? AppColors.greenSoft : AppColors.redSoft,
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 18),
      child: Row(children: [
        IconBubble(icon: ok ? Icons.location_on_outlined : Icons.wrong_location_outlined, background: ok ? AppColors.green : AppColors.red, color: Colors.white),
        const SizedBox(width: 14),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(tr('distanceFrom', {'n': distance!.round()}),
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: ok ? AppColors.greenText : AppColors.redText)),
            Text(ok ? tr('insideArea') : tr('outsideArea'),
                style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: ok ? AppColors.greenText2 : AppColors.redText2)),
            if (accuracy != null)
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: Text(tr('accuracy', {'n': accuracy!.round()}),
                    style: TextStyle(fontSize: 12, color: ok ? AppColors.greenText2 : AppColors.redText2)),
              ),
          ]),
        ),
      ]),
    );
  }
}

/// Full-screen message used for "location off" and similar problems.
class StatusScreen extends StatelessWidget {
  const StatusScreen({
    super.key,
    required this.icon,
    required this.title,
    required this.text,
    required this.primaryLabel,
    required this.onPrimary,
    this.secondaryLabel,
    this.onSecondary,
    this.iconColor,
    this.iconBackground,
  });

  final IconData icon;
  final String title;
  final String text;
  final String primaryLabel;
  final VoidCallback onPrimary;
  final String? secondaryLabel;
  final VoidCallback? onSecondary;
  final Color? iconColor;
  final Color? iconBackground;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.card,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(24, 24, 24, 28),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Text(tr('appName'), style: TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: AppColors.primary)),
            Expanded(
              child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                Container(
                  width: 112,
                  height: 112,
                  decoration: BoxDecoration(color: iconBackground ?? AppColors.orangeSoft, shape: BoxShape.circle),
                  child: Icon(icon, size: 52, color: iconColor ?? AppColors.orange),
                ),
                const SizedBox(height: 20),
                Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 24, height: 1.25, fontWeight: FontWeight.w700)),
                const SizedBox(height: 10),
                ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 310),
                  child: Text(text, textAlign: TextAlign.center, style: TextStyle(fontSize: 16, height: 1.5, color: AppColors.muted)),
                ),
              ]),
            ),
            PillButton(label: primaryLabel, onPressed: onPrimary),
            if (secondaryLabel != null) ...[
              const SizedBox(height: 10),
              PillButton(label: secondaryLabel!, onPressed: onSecondary, outlined: true),
            ],
          ]),
        ),
      ),
    );
  }
}

String greeting() {
  final h = DateTime.now().hour;
  if (h < 12) return tr('goodMorning');
  if (h < 17) return tr('goodAfternoon');
  return tr('goodEvening');
}

String initials(String name) {
  final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  final first = String.fromCharCode(parts.first.runes.first);
  final last = parts.length > 1 ? String.fromCharCode(parts.last.runes.first) : '';
  return (first + last).toUpperCase();
}
