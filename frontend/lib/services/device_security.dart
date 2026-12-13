import 'package:flutter/foundation.dart';
import 'package:network_info_plus/network_info_plus.dart';
import 'package:safe_device/safe_device.dart';

/// Phone checks sent to the server: rooted / jailbroken, emulator, and the office Wi-Fi.
class DeviceSecurity {
  static Map<String, int>? _flags;

  /// is_rooted / is_emulator, read once per app start.
  static Future<Map<String, int>> flags() async {
    if (_flags != null) return _flags!;
    try {
      final rooted = await SafeDevice.isJailBroken;
      final real = await SafeDevice.isRealDevice;
      _flags = {'is_rooted': rooted ? 1 : 0, 'is_emulator': real ? 0 : 1};
    } catch (e) {
      debugPrint('Device check failed: $e');
      _flags = {};
    }
    return _flags!;
  }

  /// The router address (BSSID) of the Wi-Fi the phone is connected to, or null.
  /// Android needs location permission for this; iOS needs the "Access Wi-Fi Information" entitlement.
  static Future<String?> wifiBssid() async {
    try {
      final bssid = await NetworkInfo().getWifiBSSID();
      if (bssid == null || bssid.isEmpty || bssid == '02:00:00:00:00:00') return null;
      return bssid.toLowerCase();
    } catch (e) {
      debugPrint('Wi-Fi read failed: $e');
      return null;
    }
  }
}
