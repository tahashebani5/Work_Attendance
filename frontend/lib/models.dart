DateTime? _date(dynamic v) => v == null ? null : DateTime.parse(v as String).toLocal();
double _double(dynamic v) => (v as num).toDouble();
int _int(dynamic v, [int fallback = 0]) => v == null ? fallback : (v as num).toInt();

class WorkArea {
  WorkArea({required this.id, required this.name, required this.latitude, required this.longitude, required this.radius});

  final int id;
  final String name;
  final double latitude;
  final double longitude;
  final double radius;

  factory WorkArea.fromJson(Map<String, dynamic> j) => WorkArea(
        id: _int(j['id']),
        name: j['name'] as String,
        latitude: _double(j['latitude']),
        longitude: _double(j['longitude']),
        radius: _double(j['radius_meters']),
      );
}

class ShiftInfo {
  ShiftInfo({required this.name, required this.startTime, required this.endTime, required this.graceMinutes, required this.worksToday});

  final String name;
  final String startTime;
  final String endTime;
  final int graceMinutes;
  final bool worksToday;

  factory ShiftInfo.fromJson(Map<String, dynamic> j) => ShiftInfo(
        name: j['name'] as String,
        startTime: j['start_time'] as String,
        endTime: j['end_time'] as String,
        graceMinutes: _int(j['grace_minutes']),
        worksToday: j['works_today'] == true,
      );
}

class AttendanceDay {
  AttendanceDay({
    required this.id,
    required this.workDate,
    required this.checkInAt,
    this.checkOutAt,
    required this.status,
    required this.lateMinutes,
    this.workedMinutes,
    required this.outsideMinutes,
    required this.isOpen,
    required this.autoCheckedOut,
    this.location,
  });

  final int id;
  final DateTime workDate;
  final DateTime checkInAt;
  final DateTime? checkOutAt;
  final String status;
  final int lateMinutes;
  final int? workedMinutes;
  final int outsideMinutes;
  final bool isOpen;
  final bool autoCheckedOut;
  final String? location;

  bool get isLate => status == 'late';

  factory AttendanceDay.fromJson(Map<String, dynamic> j) => AttendanceDay(
        id: _int(j['id']),
        workDate: DateTime.parse(j['work_date'] as String),
        checkInAt: _date(j['check_in_at'])!,
        checkOutAt: _date(j['check_out_at']),
        status: j['status'] as String,
        lateMinutes: _int(j['late_minutes']),
        workedMinutes: j['worked_minutes'] == null ? null : _int(j['worked_minutes']),
        outsideMinutes: _int(j['outside_minutes']),
        isOpen: j['is_open'] == true,
        autoCheckedOut: j['auto_checked_out'] == true,
        location: j['location'] as String?,
      );
}

class AreaExitInfo {
  AreaExitInfo({required this.id, required this.exitedAt, this.returnedAt, required this.minutesOutside, this.reason, required this.status});

  final int id;
  final DateTime exitedAt;
  final DateTime? returnedAt;
  final int minutesOutside;
  final String? reason;
  final String status;

  bool get needsReason => reason == null;

  factory AreaExitInfo.fromJson(Map<String, dynamic> j) => AreaExitInfo(
        id: _int(j['id']),
        exitedAt: _date(j['exited_at'])!,
        returnedAt: _date(j['returned_at']),
        minutesOutside: _int(j['minutes_outside']),
        reason: j['reason'] as String?,
        status: j['status'] as String,
      );
}

class SelfieRequestInfo {
  SelfieRequestInfo({required this.id, required this.dueAt});

  final int id;
  final DateTime dueAt;

  Duration get timeLeft {
    final left = dueAt.difference(DateTime.now());
    return left.isNegative ? Duration.zero : left;
  }

  factory SelfieRequestInfo.fromJson(Map<String, dynamic> j) =>
      SelfieRequestInfo(id: _int(j['id']), dueAt: _date(j['due_at'])!);
}

class Profile {
  Profile({
    required this.name,
    this.employeeCode,
    this.jobTitle,
    this.area,
    this.shift,
    this.today,
    this.openExit,
    this.pendingSelfie,
    required this.trackingEnabled,
    required this.pingIntervalMinutes,
    this.selfieIntervalMinutes,
  });

  final String name;
  final String? employeeCode;
  final String? jobTitle;
  final WorkArea? area;
  final ShiftInfo? shift;
  AttendanceDay? today;
  AreaExitInfo? openExit;
  SelfieRequestInfo? pendingSelfie;
  final bool trackingEnabled;
  final int pingIntervalMinutes;
  final int? selfieIntervalMinutes;

  bool get checkedIn => today?.isOpen ?? false;
  bool get finishedToday => today != null && !today!.isOpen;

  factory Profile.fromJson(Map<String, dynamic> j) {
    final user = j['user'] as Map<String, dynamic>;
    final settings = j['settings'] as Map<String, dynamic>;
    return Profile(
      name: user['name'] as String,
      employeeCode: user['employee_code'] as String?,
      jobTitle: user['job_title'] as String?,
      area: j['work_location'] == null ? null : WorkArea.fromJson(j['work_location'] as Map<String, dynamic>),
      shift: j['shift'] == null ? null : ShiftInfo.fromJson(j['shift'] as Map<String, dynamic>),
      today: j['today'] == null ? null : AttendanceDay.fromJson(j['today'] as Map<String, dynamic>),
      openExit: j['open_exit'] == null ? null : AreaExitInfo.fromJson(j['open_exit'] as Map<String, dynamic>),
      pendingSelfie: j['pending_selfie'] == null ? null : SelfieRequestInfo.fromJson(j['pending_selfie'] as Map<String, dynamic>),
      trackingEnabled: settings['tracking_enabled'] == true,
      pingIntervalMinutes: _int(settings['ping_interval_minutes'], 10),
      selfieIntervalMinutes: settings['selfie_interval_minutes'] == null ? null : _int(settings['selfie_interval_minutes']),
    );
  }
}
