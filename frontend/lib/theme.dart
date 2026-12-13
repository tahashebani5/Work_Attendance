import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Colors from the Claude Design screens, with a dark version of each.
/// Read at build time: [ThemeController] switches the palette and rebuilds the app.
class AppColors {
  static bool _dark = false;

  static bool get isDark => _dark;

  static void useDark(bool dark) => _dark = dark;

  static Color get primary => _dark ? const Color(0xFF3B82F6) : const Color(0xFF2563EB);
  static Color get primaryDark => _dark ? const Color(0xFF93C5FD) : const Color(0xFF1E40AF);
  static Color get primarySoft => _dark ? const Color(0xFF1E3A8A) : const Color(0xFFDBEAFE);
  static Color get primaryTint => _dark ? const Color(0xFF172554) : const Color(0xFFEFF6FF);
  static Color get primaryText => _dark ? const Color(0xFFBFDBFE) : const Color(0xFF1E3A8A);
  static Color get background => _dark ? const Color(0xFF0B1220) : const Color(0xFFF5F7FB);
  static Color get card => _dark ? const Color(0xFF131C2E) : Colors.white;
  static Color get text => _dark ? const Color(0xFFE2E8F0) : const Color(0xFF0F172A);
  static Color get textStrong => _dark ? const Color(0xFFCBD5E1) : const Color(0xFF334155);
  static Color get muted => _dark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
  static Color get border => _dark ? const Color(0xFF334155) : const Color(0xFFCBD5E1);
  static Color get divider => _dark ? const Color(0xFF1E293B) : const Color(0xFFEEF2F7);
  static Color get field => _dark ? const Color(0xFF0F172A) : const Color(0xFFF8FAFC);
  static Color get greyPill => _dark ? const Color(0xFF1E293B) : const Color(0xFFF1F5F9);
  static Color get greyDot => _dark ? const Color(0xFF64748B) : const Color(0xFF94A3B8);
  static Color get green => _dark ? const Color(0xFF22C55E) : const Color(0xFF16A34A);
  static Color get greenButton => _dark ? const Color(0xFF16A34A) : const Color(0xFF15803D);
  static Color get greenHalo => _dark ? const Color(0xFF14532D) : const Color(0xFFDCFCE7);
  static Color get greenSoft => _dark ? const Color(0xFF062A17) : const Color(0xFFECFDF3);
  static Color get greenText => _dark ? const Color(0xFFBBF7D0) : const Color(0xFF14532D);
  static Color get greenText2 => _dark ? const Color(0xFF4ADE80) : const Color(0xFF15803D);
  static Color get greenPillText => _dark ? const Color(0xFF86EFAC) : const Color(0xFF166534);
  static Color get orange => _dark ? const Color(0xFFF97316) : const Color(0xFFEA580C);
  static Color get orangeButton => _dark ? const Color(0xFFEA580C) : const Color(0xFFC2410C);
  static Color get orangeSoft => _dark ? const Color(0xFF2A1406) : const Color(0xFFFFF7ED);
  static Color get orangeBorder => _dark ? const Color(0xFF7C2D12) : const Color(0xFFFED7AA);
  static Color get orangePill => _dark ? const Color(0xFF431407) : const Color(0xFFFFEDD5);
  static Color get orangeText => _dark ? const Color(0xFFFED7AA) : const Color(0xFF7C2D12);
  static Color get orangeText2 => _dark ? const Color(0xFFFDBA74) : const Color(0xFF9A3412);
  static Color get red => _dark ? const Color(0xFFEF4444) : const Color(0xFFDC2626);
  static Color get redSoft => _dark ? const Color(0xFF2A0A0A) : const Color(0xFFFEF2F2);
  static Color get redText => _dark ? const Color(0xFFFECACA) : const Color(0xFF7F1D1D);
  static Color get redText2 => _dark ? const Color(0xFFF87171) : const Color(0xFFB91C1C);
  static Color get slate => _dark ? const Color(0xFF334155) : const Color(0xFF334155);
  static Color get disabled => _dark ? const Color(0xFF1E293B) : const Color(0xFFE2E8F0);
}

/// Light / dark / follow the phone, saved on the phone.
class ThemeController extends ChangeNotifier {
  ThemeController._();

  static final ThemeController instance = ThemeController._();
  static const _key = 'theme_mode';

  ThemeMode mode = ThemeMode.system;

  Future<void> load() async {
    final saved = (await SharedPreferences.getInstance()).getString(_key);
    mode = ThemeMode.values.firstWhere((m) => m.name == saved, orElse: () => ThemeMode.system);
  }

  Future<void> setMode(ThemeMode value) async {
    mode = value;
    notifyListeners();
    await (await SharedPreferences.getInstance()).setString(_key, value.name);
  }

  bool isDark(Brightness platform) => mode == ThemeMode.dark || (mode == ThemeMode.system && platform == Brightness.dark);
}

ThemeData buildTheme({required bool arabic, bool dark = false}) {
  AppColors.useDark(dark);
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(
      seedColor: AppColors.primary,
      brightness: dark ? Brightness.dark : Brightness.light,
      primary: AppColors.primary,
      surface: AppColors.background,
    ),
    scaffoldBackgroundColor: AppColors.background,
  );

  final textTheme = (arabic ? GoogleFonts.ibmPlexSansArabicTextTheme(base.textTheme) : GoogleFonts.interTextTheme(base.textTheme))
      .apply(bodyColor: AppColors.text, displayColor: AppColors.text);

  return base.copyWith(
    textTheme: textTheme,
    appBarTheme: AppBarTheme(backgroundColor: AppColors.background, foregroundColor: AppColors.text, elevation: 0, scrolledUnderElevation: 0),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: AppColors.field,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: BorderSide(color: AppColors.border)),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: BorderSide(color: AppColors.border)),
      focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: BorderSide(color: AppColors.primary, width: 2)),
    ),
    snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
  );
}
