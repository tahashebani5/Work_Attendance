import 'dart:io';

import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:uuid/uuid.dart';

/// A random id created once per installation. The server binds the employee to it,
/// so the same account can't be used from another phone without admin approval.
class DeviceIdentity {
  static const _storage = FlutterSecureStorage();
  static String? _cached;

  static Future<String> id() async {
    if (_cached != null) return _cached!;
    var value = await _storage.read(key: 'device_uid');
    if (value == null) {
      value = const Uuid().v4();
      await _storage.write(key: 'device_uid', value: value);
    }
    return _cached = value;
  }

  static Future<Map<String, String>> info() async {
    final plugin = DeviceInfoPlugin();
    if (Platform.isAndroid) {
      final a = await plugin.androidInfo;
      return {'platform': 'android', 'model': '${a.manufacturer} ${a.model}'};
    }
    if (Platform.isIOS) {
      final i = await plugin.iosInfo;
      return {'platform': 'ios', 'model': i.utsname.machine};
    }
    return {};
  }
}
