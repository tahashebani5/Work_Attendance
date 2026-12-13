import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// A clock reading the employee cannot change by setting the phone's date and time.
///
/// [elapsedMs] counts real milliseconds since the phone was switched on (deep sleep included) and
/// [bootId] names that power-on. Within one boot, "elapsed at sync − elapsed at capture" is the real time
/// between two moments, whatever the phone clock says. The server turns it into the real time.
class ClockReading {
  ClockReading({
    required this.elapsedMs,
    required this.bootId,
    required this.wallTime,
    this.autoTimeEnabled,
    this.gpsFixUtcMs,
    this.gpsFixElapsedMs,
  });

  final int elapsedMs;
  final String? bootId;

  /// The phone clock: kept for information only, never trusted.
  final DateTime wallTime;

  /// Android "Automatic date & time" setting; null where it can't be read (iOS).
  final bool? autoTimeEnabled;

  /// Satellite UTC time of the last GPS-provider fix and the [elapsedMs] it was taken at (Android only).
  final int? gpsFixUtcMs;
  final int? gpsFixElapsedMs;
}

class TrustedClock {
  static const _channel = MethodChannel('attendance/clock');

  static Future<ClockReading> read() async {
    final m = await _channel.invokeMapMethod<String, Object?>('read') ?? const {};
    return ClockReading(
      elapsedMs: (m['elapsedMs'] as num).toInt(),
      bootId: m['bootId'] as String?,
      wallTime: DateTime.now(),
      autoTimeEnabled: m['autoTimeEnabled'] as bool?,
      gpsFixUtcMs: (m['gpsFixUtcMs'] as num?)?.toInt(),
      gpsFixElapsedMs: (m['gpsFixElapsedMs'] as num?)?.toInt(),
    );
  }
}

/// A server time signed for this employee, with the phone's elapsed time when it arrived.
/// If the phone reboots before an offline action is sent, the anchor taken in the action's boot dates it.
class ClockAnchor {
  ClockAnchor({required this.serverTime, required this.token, required this.elapsedMs, required this.bootId});

  final String serverTime;
  final String token;
  final int elapsedMs;
  final String? bootId;

  Map<String, Object?> toJson() => {'server_time': serverTime, 'token': token, 'elapsed_ms': elapsedMs, 'boot_id': bootId};

  factory ClockAnchor.fromJson(Map<String, dynamic> j) => ClockAnchor(
        serverTime: j['server_time'] as String,
        token: j['token'] as String,
        elapsedMs: (j['elapsed_ms'] as num).toInt(),
        bootId: j['boot_id'] as String?,
      );
}

class ClockAnchorStore {
  static const _key = 'clock_anchor';

  /// Save the `clock` object of a server response, read against the phone's clock right now.
  static Future<void> save(Map<String, dynamic> clock) async {
    final reading = await TrustedClock.read();
    final anchor = ClockAnchor(
      serverTime: clock['server_time'] as String,
      token: clock['token'] as String,
      elapsedMs: reading.elapsedMs,
      bootId: reading.bootId,
    );
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_key, jsonEncode(anchor.toJson()));
  }

  static Future<ClockAnchor?> latest() async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_key);
    return raw == null ? null : ClockAnchor.fromJson(jsonDecode(raw) as Map<String, dynamic>);
  }
}
