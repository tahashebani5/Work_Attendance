import 'dart:convert';
import 'dart:io';

import 'trusted_clock.dart';

/// A check-in or check-out made without internet, waiting on this phone to be sent.
/// Everything is taken at the moment of the action: position, photo and the phone's time-since-power-on.
class OfflineItem {
  OfflineItem({
    required this.clientRequestId,
    required this.type,
    required this.latitude,
    required this.longitude,
    required this.accuracy,
    required this.isMocked,
    this.photoPath,
    this.photoKind,
    this.method,
    required this.eventElapsedMs,
    required this.eventBootId,
    required this.deviceWallTime,
    this.autoTimeEnabled,
    this.gpsFixUtcMs,
    this.gpsFixElapsedMs,
    this.anchor,
    required this.capturedAt,
  });

  final String clientRequestId;

  /// check_in | check_out
  final String type;
  final double latitude;
  final double longitude;
  final double? accuracy;
  final bool isMocked;
  final String? photoPath;
  final String? photoKind;

  /// 'auto' for an automatic check-in, else null.
  final String? method;
  final int eventElapsedMs;
  final String? eventBootId;
  final DateTime deviceWallTime;
  final bool? autoTimeEnabled;
  final int? gpsFixUtcMs;
  final int? gpsFixElapsedMs;

  /// The latest signed server time when the action was taken.
  final ClockAnchor? anchor;

  /// Estimated time of the action, for display only (the server decides the real one).
  final DateTime capturedAt;

  OfflineItem withPhoto(String? path) => OfflineItem(
        clientRequestId: clientRequestId,
        type: type,
        latitude: latitude,
        longitude: longitude,
        accuracy: accuracy,
        isMocked: isMocked,
        photoPath: path,
        photoKind: photoKind,
        method: method,
        eventElapsedMs: eventElapsedMs,
        eventBootId: eventBootId,
        deviceWallTime: deviceWallTime,
        autoTimeEnabled: autoTimeEnabled,
        gpsFixUtcMs: gpsFixUtcMs,
        gpsFixElapsedMs: gpsFixElapsedMs,
        anchor: anchor,
        capturedAt: capturedAt,
      );

  Map<String, Object?> toJson() => {
        'client_request_id': clientRequestId,
        'type': type,
        'latitude': latitude,
        'longitude': longitude,
        'accuracy': accuracy,
        'is_mocked': isMocked,
        'photo_path': photoPath,
        'photo_kind': photoKind,
        'method': method,
        'event_elapsed_ms': eventElapsedMs,
        'event_boot_id': eventBootId,
        'device_wall_time': deviceWallTime.toIso8601String(),
        'auto_time_enabled': autoTimeEnabled,
        'gps_fix_utc_ms': gpsFixUtcMs,
        'gps_fix_elapsed_ms': gpsFixElapsedMs,
        'anchor': anchor?.toJson(),
        'captured_at': capturedAt.toIso8601String(),
      };

  factory OfflineItem.fromJson(Map<String, dynamic> j) => OfflineItem(
        clientRequestId: j['client_request_id'] as String,
        type: j['type'] as String,
        latitude: (j['latitude'] as num).toDouble(),
        longitude: (j['longitude'] as num).toDouble(),
        accuracy: (j['accuracy'] as num?)?.toDouble(),
        isMocked: j['is_mocked'] == true,
        photoPath: j['photo_path'] as String?,
        photoKind: j['photo_kind'] as String?,
        method: j['method'] as String?,
        eventElapsedMs: (j['event_elapsed_ms'] as num).toInt(),
        eventBootId: j['event_boot_id'] as String?,
        deviceWallTime: DateTime.parse(j['device_wall_time'] as String),
        autoTimeEnabled: j['auto_time_enabled'] as bool?,
        gpsFixUtcMs: (j['gps_fix_utc_ms'] as num?)?.toInt(),
        gpsFixElapsedMs: (j['gps_fix_elapsed_ms'] as num?)?.toInt(),
        anchor: j['anchor'] == null ? null : ClockAnchor.fromJson(j['anchor'] as Map<String, dynamic>),
        capturedAt: DateTime.parse(j['captured_at'] as String),
      );
}

/// The items waiting to be sent, kept in a file so they survive the app being closed.
/// The file is written to a temporary name first and then renamed, so a crash never leaves it half-written.
class OfflineQueue {
  OfflineQueue(this.dir);

  final Directory dir;
  final List<OfflineItem> _items = [];

  List<OfflineItem> get items => List.unmodifiable(_items);

  File get _file => File('${dir.path}/offline_queue.json');
  File get _temp => File('${dir.path}/offline_queue.json.tmp');
  Directory get _photos => Directory('${dir.path}/photos');

  Future<void> load() async {
    _items.clear();
    // A leftover temp file is an interrupted write: the real file still has the last good state.
    if (await _temp.exists()) await _temp.delete();
    if (!await _file.exists()) return;
    final list = jsonDecode(await _file.readAsString()) as List<dynamic>;
    _items.addAll(list.map((e) => OfflineItem.fromJson(e as Map<String, dynamic>)));
  }

  /// Adds an item. Its photo is copied here, because the camera's file may be deleted by the system.
  Future<void> add(OfflineItem item) async {
    var stored = item;
    final photo = item.photoPath;
    if (photo != null) {
      await _photos.create(recursive: true);
      final copy = await File(photo).copy('${_photos.path}/${item.clientRequestId}.jpg');
      stored = item.withPhoto(copy.path);
    }
    _items.add(stored);
    await _save();
  }

  Future<void> remove(String clientRequestId) async {
    final index = _items.indexWhere((i) => i.clientRequestId == clientRequestId);
    if (index < 0) return;
    final photo = _items[index].photoPath;
    _items.removeAt(index);
    await _save();
    if (photo != null && await File(photo).exists()) await File(photo).delete();
  }

  /// A check-in for that day is waiting to be sent: the employee counts as checked in.
  bool pendingCheckInToday(DateTime estimatedNow) => _items.any((i) => i.type == 'check_in' && _sameDay(i.capturedAt, estimatedNow));

  /// 'in' when the latest waiting action of that day is a check-in, 'out' when it is a check-out, null when none waits.
  String? queuedDayState(DateTime day) {
    final last = _items.lastWhere((i) => _sameDay(i.capturedAt, day), orElse: () => _none);
    if (identical(last, _none)) return null;
    return last.type == 'check_in' ? 'in' : 'out';
  }

  static bool _sameDay(DateTime a, DateTime b) => a.year == b.year && a.month == b.month && a.day == b.day;

  static final _none = OfflineItem(
    clientRequestId: '',
    type: '',
    latitude: 0,
    longitude: 0,
    accuracy: null,
    isMocked: false,
    eventElapsedMs: 0,
    eventBootId: null,
    deviceWallTime: DateTime(0),
    capturedAt: DateTime(0),
  );

  Future<void> _save() async {
    await dir.create(recursive: true);
    await _temp.writeAsString(jsonEncode(_items.map((i) => i.toJson()).toList()), flush: true);
    await _temp.rename(_file.path);
  }
}
