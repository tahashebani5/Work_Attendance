/// What the check-in photo shows: the employee's face, or the office (back camera, no face check).
enum PhotoKind { selfie, office }

DateTime? _date(dynamic v) => v == null ? null : DateTime.parse(v as String).toLocal();
double _double(dynamic v) => (v as num).toDouble();
int _int(dynamic v, [int fallback = 0]) => v == null ? fallback : (v as num).toInt();

class WorkArea {
  WorkArea({
    required this.id,
    required this.name,
    required this.latitude,
    required this.longitude,
    required this.radius,
    this.polygon = const [],
    this.requireWifi = false,
    this.hasKiosk = false,
  });

  final int id;
  final String name;
  final double latitude;
  final double longitude;
  final double radius;

  /// Corners [lat, lng] when the admin drew the area; empty for a circle.
  final List<List<double>> polygon;
  final bool requireWifi;
  final bool hasKiosk;

  bool get hasPolygon => polygon.length >= 3;

  factory WorkArea.fromJson(Map<String, dynamic> j) => WorkArea(
        id: _int(j['id']),
        name: j['name'] as String,
        latitude: _double(j['latitude']),
        longitude: _double(j['longitude']),
        radius: _double(j['radius_meters']),
        polygon: ((j['polygon'] as List?) ?? const [])
            .map((p) => (p as List).map((v) => _double(v)).toList())
            .where((p) => p.length == 2)
            .toList(),
        requireWifi: j['require_wifi'] == true,
        hasKiosk: j['has_kiosk'] == true,
      );
}

class ShiftInfo {
  ShiftInfo({required this.name, required this.startTime, required this.endTime, required this.graceMinutes, required this.worksToday, this.checkInOpensAt, this.endsAt});

  final String name;
  final String startTime;
  final String endTime;
  final int graceMinutes;
  final bool worksToday;

  /// The earliest moment check-in is accepted today (shift start minus the early window).
  final DateTime? checkInOpensAt;

  /// When today's shift ends: after it, automatic check-in stops trying.
  final DateTime? endsAt;

  factory ShiftInfo.fromJson(Map<String, dynamic> j) => ShiftInfo(
        name: j['name'] as String,
        startTime: j['start_time'] as String,
        endTime: j['end_time'] as String,
        graceMinutes: _int(j['grace_minutes']),
        worksToday: j['works_today'] == true,
        checkInOpensAt: _date(j['check_in_opens_at']),
        endsAt: _date(j['ends_at']),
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
    this.overtimeMinutes = 0,
    this.corrected = false,
    this.checkInMethod = 'gps',
    this.checkOutMethod,
    this.earlyLeaveMinutes = 0,
    this.checkOutMissing = false,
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
  final int overtimeMinutes;
  final bool corrected;
  final String checkInMethod;
  final String? checkOutMethod;
  final int earlyLeaveMinutes;

  /// The employee forgot to check out; the day waits for an admin.
  final bool checkOutMissing;

  bool get isLate => status == 'late';

  /// An admin recorded the check-in or the check-out for the employee.
  bool get onBehalf => checkInMethod == 'on_behalf' || checkOutMethod == 'on_behalf';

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
        overtimeMinutes: _int(j['overtime_minutes']),
        corrected: j['corrected'] == true,
        checkInMethod: j['check_in_method'] as String? ?? 'gps',
        checkOutMethod: j['check_out_method'] as String?,
        earlyLeaveMinutes: _int(j['early_leave_minutes']),
        checkOutMissing: j['check_out_missing'] == true,
      );
}

class AreaExitInfo {
  AreaExitInfo({required this.id, required this.exitedAt, this.returnedAt, required this.minutesOutside, this.reason, required this.status, this.reviewNote});

  final int id;
  final DateTime exitedAt;
  final DateTime? returnedAt;
  final int minutesOutside;
  final String? reason;
  final String status;
  final String? reviewNote;

  bool get needsReason => reason == null;

  factory AreaExitInfo.fromJson(Map<String, dynamic> j) => AreaExitInfo(
        id: _int(j['id']),
        exitedAt: _date(j['exited_at'])!,
        returnedAt: _date(j['returned_at']),
        minutesOutside: _int(j['minutes_outside']),
        reason: j['reason'] as String?,
        status: j['status'] as String,
        reviewNote: j['review_note'] as String?,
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
    this.unreadNotifications = 0,
    this.department,
    this.dayStatus = 'work',
    this.holidayName,
    this.leaveType,
    this.awayType,
    this.awayUntil,
    this.isManager = false,
    this.attendanceMode = 'manual',
    this.checkInPhoto = PhotoKind.selfie,
    this.offlineAllowed = false,
    this.maxGpsAccuracy = 80,
    this.userId = 0,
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
  int unreadNotifications;
  final String? department;

  /// work | holiday | leave | day_off
  final String dayStatus;
  final String? holidayName;
  final String? leaveType;

  /// Approved permission / field work in force now: leaving the area raises no alarm.
  final String? awayType;
  final String? awayUntil;
  final bool isManager;

  /// manual (the employee presses the button) | auto (checked in on arrival).
  final String attendanceMode;

  /// The photo taken at check-in; null = no photo.
  final PhotoKind? checkInPhoto;

  /// The admin allows check-in without internet (saved on the phone, sent later).
  final bool offlineAllowed;

  /// Worst GPS accuracy (metres) the server accepts.
  final double maxGpsAccuracy;

  final int userId;

  bool get onFieldWork => awayType == 'field_work';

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
      unreadNotifications: _int(j['unread_notifications']),
      department: user['department'] as String?,
      dayStatus: (j['day'] as Map?)?['status'] as String? ?? 'work',
      holidayName: (j['day'] as Map?)?['holiday'] as String?,
      leaveType: (j['day'] as Map?)?['leave_type'] as String?,
      awayType: (j['away_allowed'] as Map?)?['type'] as String?,
      awayUntil: (j['away_allowed'] as Map?)?['until'] as String?,
      isManager: j['is_manager'] == true,
      attendanceMode: settings['attendance_mode'] as String? ?? 'manual',
      // Older servers don't send the rule: they always wanted a selfie.
      checkInPhoto: !settings.containsKey('check_in_photo')
          ? PhotoKind.selfie
          : switch (settings['check_in_photo']) { 'office' => PhotoKind.office, 'selfie' => PhotoKind.selfie, _ => null },
      offlineAllowed: settings['offline_check_in'] == true,
      userId: _int(user['id']),
      maxGpsAccuracy: (settings['max_gps_accuracy'] as num?)?.toDouble() ?? 80,
    );
  }
}

/// One item of the notification list (GET /notifications).
class AppNotification {
  AppNotification({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    required this.data,
    required this.read,
    required this.createdAt,
  });

  final int id;
  final String type;
  final String title;
  final String body;
  final Map<String, dynamic> data;
  final bool read;
  final DateTime createdAt;

  int? intData(String key) {
    final v = data[key];
    return v is num ? v.toInt() : int.tryParse('${v ?? ''}');
  }

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
        id: _int(j['id']),
        type: j['type'] as String,
        title: j['title'] as String? ?? '',
        body: j['body'] as String? ?? '',
        data: j['data'] is Map ? Map<String, dynamic>.from(j['data'] as Map) : const {},
        read: j['read'] == true,
        createdAt: _date(j['created_at'])!,
      );
}

class NotificationPage {
  NotificationPage({required this.items, required this.page, required this.lastPage, required this.unreadCount});

  final List<AppNotification> items;
  final int page;
  final int lastPage;
  final int unreadCount;

  factory NotificationPage.fromJson(Map<String, dynamic> j) {
    final meta = (j['meta'] as Map<String, dynamic>?) ?? const {};
    return NotificationPage(
      items: ((j['data'] as List?) ?? const []).map((e) => AppNotification.fromJson(e as Map<String, dynamic>)).toList(),
      page: _int(meta['current_page'], 1),
      lastPage: _int(meta['last_page'], 1),
      unreadCount: _int(j['unread_count']),
    );
  }
}

/// Leave, permission, field work or attendance correction (GET /requests).
class EmployeeRequest {
  EmployeeRequest({
    required this.id,
    required this.type,
    this.leaveType,
    required this.startsOn,
    required this.endsOn,
    this.startTime,
    this.endTime,
    this.place,
    required this.reason,
    required this.days,
    required this.hasAttachment,
    required this.status,
    this.reviewNote,
    required this.createdAt,
  });

  static const types = ['leave', 'permission', 'field_work', 'correction'];
  static const leaveTypes = ['annual', 'sick', 'emergency', 'unpaid'];

  final int id;
  final String type;
  final String? leaveType;
  final DateTime startsOn;
  final DateTime endsOn;
  final String? startTime;
  final String? endTime;
  final String? place;
  final String reason;
  final int days;
  final bool hasAttachment;

  /// pending | approved | rejected | cancelled
  final String status;
  final String? reviewNote;
  final DateTime createdAt;

  bool get isPending => status == 'pending';
  bool get oneDay => startsOn == endsOn;

  factory EmployeeRequest.fromJson(Map<String, dynamic> j) => EmployeeRequest(
        id: _int(j['id']),
        type: j['type'] as String,
        leaveType: j['leave_type'] as String?,
        startsOn: DateTime.parse(j['starts_on'] as String),
        endsOn: DateTime.parse(j['ends_on'] as String),
        startTime: j['start_time'] as String?,
        endTime: j['end_time'] as String?,
        place: j['place'] as String?,
        reason: j['reason'] as String? ?? '',
        days: _int(j['days']),
        hasAttachment: j['has_attachment'] == true,
        status: j['status'] as String,
        reviewNote: j['review_note'] as String?,
        createdAt: _date(j['created_at'])!,
      );
}

class LeaveBalance {
  LeaveBalance({required this.allowance, required this.used, required this.pending, required this.left, required this.year});

  final int allowance;
  final int used;
  final int pending;
  final int left;
  final int year;

  factory LeaveBalance.fromJson(Map<String, dynamic> j) => LeaveBalance(
        allowance: _int(j['allowance']),
        used: _int(j['used']),
        pending: _int(j['pending']),
        left: _int(j['left']),
        year: _int(j['year'], DateTime.now().year),
      );
}

/// One day of the monthly stats (GET /stats).
class StatsDay {
  StatsDay({required this.date, required this.status, this.holiday, this.checkIn, this.checkOut, required this.lateMinutes, this.workedMinutes, required this.overtimeMinutes});

  final DateTime date;

  /// present | late | absent | upcoming | leave | holiday | day_off
  final String status;
  final String? holiday;
  final String? checkIn;
  final String? checkOut;
  final int lateMinutes;
  final int? workedMinutes;
  final int overtimeMinutes;

  factory StatsDay.fromJson(Map<String, dynamic> j) => StatsDay(
        date: DateTime.parse(j['date'] as String),
        status: j['status'] as String,
        holiday: j['holiday'] as String?,
        checkIn: j['check_in'] as String?,
        checkOut: j['check_out'] as String?,
        lateMinutes: _int(j['late_minutes']),
        workedMinutes: j['worked_minutes'] == null ? null : _int(j['worked_minutes']),
        overtimeMinutes: _int(j['overtime_minutes']),
      );
}

class MonthStats {
  MonthStats({required this.totals, required this.days, required this.previous, required this.pdfUrl});

  final Map<String, dynamic> totals;
  final List<StatsDay> days;
  final Map<String, dynamic> previous;
  final String pdfUrl;

  int total(String key) => (totals[key] as num?)?.toInt() ?? 0;
  int? rate(String key) => (totals[key] as num?)?.toInt();
  int? previousRate(String key) => (previous[key] as num?)?.toInt();

  factory MonthStats.fromJson(Map<String, dynamic> j) => MonthStats(
        totals: Map<String, dynamic>.from(j['totals'] as Map),
        days: (j['days'] as List).map((e) => StatsDay.fromJson(e as Map<String, dynamic>)).toList(),
        previous: Map<String, dynamic>.from((j['previous'] as Map?) ?? const {}),
        pdfUrl: j['pdf_url'] as String,
      );
}

/// A person in the manager's departments (GET /team).
class TeamMember {
  TeamMember({required this.name, this.jobTitle, this.department, required this.status, this.checkIn, this.checkOut, required this.lateMinutes, this.shift});

  final String name;
  final String? jobTitle;
  final String? department;

  /// present | late | outside | left | absent | not_yet | on_leave | holiday | day_off
  final String status;
  final String? checkIn;
  final String? checkOut;
  final int lateMinutes;
  final String? shift;

  factory TeamMember.fromJson(Map<String, dynamic> j) => TeamMember(
        name: j['name'] as String,
        jobTitle: j['job_title'] as String?,
        department: j['department'] as String?,
        status: j['status'] as String,
        checkIn: j['check_in'] as String?,
        checkOut: j['check_out'] as String?,
        lateMinutes: _int(j['late_minutes']),
        shift: j['shift'] as String?,
      );
}
