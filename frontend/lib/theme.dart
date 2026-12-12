import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Colors from the Claude Design screens.
class AppColors {
  static const primary = Color(0xFF2563EB);
  static const primaryDark = Color(0xFF1E40AF);
  static const primarySoft = Color(0xFFDBEAFE);
  static const primaryTint = Color(0xFFEFF6FF);
  static const primaryText = Color(0xFF1E3A8A);

  static const background = Color(0xFFF5F7FB);
  static const card = Colors.white;
  static const text = Color(0xFF0F172A);
  static const textStrong = Color(0xFF334155);
  static const muted = Color(0xFF475569);
  static const border = Color(0xFFCBD5E1);
  static const divider = Color(0xFFEEF2F7);
  static const field = Color(0xFFF8FAFC);
  static const greyPill = Color(0xFFF1F5F9);
  static const greyDot = Color(0xFF94A3B8);

  static const green = Color(0xFF16A34A);
  static const greenButton = Color(0xFF15803D);
  static const greenHalo = Color(0xFFDCFCE7);
  static const greenSoft = Color(0xFFECFDF3);
  static const greenText = Color(0xFF14532D);
  static const greenText2 = Color(0xFF15803D);
  static const greenPillText = Color(0xFF166534);

  static const orange = Color(0xFFEA580C);
  static const orangeButton = Color(0xFFC2410C);
  static const orangeSoft = Color(0xFFFFF7ED);
  static const orangeBorder = Color(0xFFFED7AA);
  static const orangePill = Color(0xFFFFEDD5);
  static const orangeText = Color(0xFF7C2D12);
  static const orangeText2 = Color(0xFF9A3412);

  static const red = Color(0xFFDC2626);
  static const redSoft = Color(0xFFFEF2F2);
  static const redText = Color(0xFF7F1D1D);
  static const redText2 = Color(0xFFB91C1C);

  static const slate = Color(0xFF334155);
  static const disabled = Color(0xFFE2E8F0);
}

ThemeData buildTheme({required bool arabic}) {
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(seedColor: AppColors.primary, primary: AppColors.primary, surface: AppColors.background),
    scaffoldBackgroundColor: AppColors.background,
  );

  final textTheme = (arabic ? GoogleFonts.ibmPlexSansArabicTextTheme(base.textTheme) : GoogleFonts.interTextTheme(base.textTheme))
      .apply(bodyColor: AppColors.text, displayColor: AppColors.text);

  return base.copyWith(
    textTheme: textTheme,
    appBarTheme: const AppBarTheme(backgroundColor: AppColors.background, foregroundColor: AppColors.text, elevation: 0, scrolledUnderElevation: 0),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.field,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: const BorderSide(color: AppColors.border)),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: const BorderSide(color: AppColors.border)),
      focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: const BorderSide(color: AppColors.primary, width: 2)),
    ),
    snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
  );
}
