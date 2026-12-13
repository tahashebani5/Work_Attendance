import 'package:flutter/material.dart';

import '../i18n.dart';
import '../theme.dart';
import 'history_screen.dart';
import 'home_screen.dart';
import 'profile_screen.dart';
import 'requests_screen.dart';

/// Bottom navigation: Home · History · Requests · Profile.
class Shell extends StatefulWidget {
  const Shell({super.key});

  static const requestsTab = 2;

  /// Selected tab; notification taps can switch it.
  static final tab = ValueNotifier<int>(0);

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  @override
  void initState() {
    super.initState();
    Shell.tab.value = 0;
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: Shell.tab,
      builder: (context, tab, _) => Scaffold(
        body: IndexedStack(index: tab, children: [
          const HomeScreen(),
          // Rebuilt when opened so the lists are fresh.
          tab == 1 ? const HistoryScreen() : const SizedBox.shrink(),
          tab == 2 ? const RequestsScreen() : const SizedBox.shrink(),
          const ProfileScreen(),
        ]),
        bottomNavigationBar: NavigationBarTheme(
          data: NavigationBarThemeData(
            backgroundColor: AppColors.card,
            indicatorColor: AppColors.primarySoft,
            surfaceTintColor: Colors.transparent,
            labelTextStyle: WidgetStateProperty.resolveWith((states) => TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w600,
                  color: states.contains(WidgetState.selected) ? AppColors.primaryDark : AppColors.muted,
                )),
            iconTheme: WidgetStateProperty.resolveWith((states) => IconThemeData(
                  color: states.contains(WidgetState.selected) ? AppColors.primaryDark : AppColors.muted,
                )),
          ),
          child: Container(
            decoration: BoxDecoration(border: Border(top: BorderSide(color: AppColors.divider))),
            child: NavigationBar(
              height: 72,
              selectedIndex: tab,
              onDestinationSelected: (i) => Shell.tab.value = i,
              destinations: [
                NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home_rounded), label: tr('home')),
                NavigationDestination(icon: const Icon(Icons.calendar_month_outlined), selectedIcon: const Icon(Icons.calendar_month), label: tr('history')),
                NavigationDestination(icon: const Icon(Icons.event_note_outlined), selectedIcon: const Icon(Icons.event_note), label: tr('requests')),
                NavigationDestination(icon: const Icon(Icons.person_outline), selectedIcon: const Icon(Icons.person), label: tr('profile')),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
