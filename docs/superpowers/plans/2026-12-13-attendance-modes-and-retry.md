# Attendance Modes, Photo Rules & Offline Check-In Implementation Plan (Plan B of 2)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the admin control over how employees check in:
- **Mode:** button or automatic.
- **Photo:** required or off, for everyone or per employee.
- **Photo kind:** a selfie or a photo of the office.
- **Offline:** employees can check in or out with no internet, and the app syncs later. The recorded time stays trustworthy even if the employee changes the phone clock, and a check-in made from the wrong place is caught.

**Architecture:**
- **Settings:** a key/value `settings` table holds the system defaults. Nullable columns on `users` hold per-employee overrides. One method, `User::checkInPhotoRule()`, decides the effective rule.
- **Offline time is never taken from the phone clock.** At capture the app stores the phone's **monotonic elapsed-since-boot time** and the **boot id**, both read through a small native channel. Changing the clock doesn't affect either.
- At sync the server works out the true time in one of two ways:
  - **Same boot:** server receive time − (elapsed at sync − elapsed at capture).
  - **Signed anchor:** if the phone rebooted before syncing, it uses a server-signed time from the last online contact in the capture's boot.
  - If neither works, the submission goes to admin review and is not applied.
- **Two extra checks on Android:**
  - Whether "Automatic date & time" was switched off. This is shown to admins as a note and doesn't block.
  - The satellite time of the last GPS fix. The phone clock doesn't control it, so it cross-checks the computed time. A mismatch sends the item to review, which also catches a modified app sending made-up elapsed values.
- **Location:** the server re-checks every offline position against the area assigned for that date. A mocked or outside position is rejected.
- **Storage:** every offline submission is kept in `offline_submissions` with its result (`applied`, `pending_review` or `rejected`). Retries are idempotent through `client_request_id`.

**Tech Stack:** Laravel 13, Blade, Flutter (`geolocator` 13, `camera`, `dio`, `uuid`, add `path_provider`), Kotlin and Swift method channel, PHPUnit, `flutter_test`.

**Spec:** `C:\Users\ONYX\Downloads\Telegram Desktop\مقترح الحضور والغياب.pdf`, sections 4, 5.4, 5.7, 7 and 10. Also the user's additions of 2026-12-14: photo on/off per employee or for everyone, office photo as an alternative to a selfie, and offline check-in with sync.

**Depends on:** Plan A (`2026-12-13-record-integrity-and-admin-actions.md`), specifically `AuditLog::record(..., $reason)`, `AttendanceEvent::append`, `check_out_missing`, `earlyLeaveMinutes` and the on-behalf service methods.

**Open decision, default chosen:** check-out in automatic mode is **manual**. Automatic check-out on leaving the area clashes with the one-attendance-per-day rule: a noon step-out would end the day.

## Global Constraints

- **Mode** (`attendance_mode`): `manual` (the employee presses the button) or `auto` (checked in on arrival, no button, no photo). The default is `manual`. Every change is written to the permanent log with the admin's name, the time and a reason (5.7).
- **Photo rule:** a system default `check_in_photo` (`required` | `off`, default `required`), overridable per employee (`users.check_in_photo`: `null` = follow the default, `required` or `off`). The admin can change many employees at once.
- **Photo kind:** a system default `check_in_photo_kind` (`selfie` | `office`, default `selfie`), overridable per employee (`users.check_in_photo_kind`: `null`, `selfie` or `office`). Office photos are taken with the back camera, with no face or liveness check, and are **never** sent to `FaceMatcher`.
- In `auto` mode no photo is taken, whatever the photo rule says (5.7).
- **Offline:** `offline_check_in` (`on` | `off`, default `off`) and server config `attendance.offline_max_hours` = 72. When it's off, the app doesn't queue. A queued item that reaches the server after the admin turned offline off goes to review.
- **Offline time:** the server computes the official time of an offline action. The phone's wall clock is stored for information only and never decides the time. A gap of more than 5 minutes between it and the computed time is shown to admins as "Phone clock was off by N min".
- **"Automatic date & time" off** at capture (Android only; iOS doesn't let apps read it): a non-blocking note shown to admins, "Automatic date & time was off".
- **GPS satellite time** (Android only): when a GPS-provider fix is at most 10 minutes older than the capture, the server works out the satellite time of the capture. If it differs from the computed time by more than 120 s, the blocking flag `gps_time_mismatch` sends the item to review. An older fix, or none, is ignored and never blocks.
- Offline positions go through the same checks as online ones: fake location, accuracy (`attendance.max_gps_accuracy`) and the area assigned for that date. QR and field-work exceptions don't apply offline.
- In automatic mode, location only detects arrival. No route is stored (section 7).
- Every admin decision on offline submissions, bulk photo changes and settings changes needs a reason (at least 10 characters after trimming) and is written to the permanent log.
- Arabic for every new admin string in `backend/lang/ar.json`. Both `en` and `ar` for every new app string in `frontend/lib/i18n.dart`.
- Backend tests run from `backend/` with `php artisan test`. Flutter commands use `C:\Users\ONYX\dev\flutter\bin\flutter`.

## Review Focus

1. **The employee changes the phone clock while offline, then syncs.** The recorded time must be the real time (from elapsed-since-boot), and admins see the clock note. Pinned in Task 5.
2. **The phone reboots between an offline check-in and the sync, with no signed anchor from that boot.** The submission must go to review, not be applied with a guessed time. Pinned in Task 5.
3. **An offline check-out syncs after Plan A's job already marked the day "check-out not recorded".** It must apply and clear the flag. Pinned in Task 5.
4. **An office photo goes through face matching.** Every office photo would be flagged as a face mismatch. The rule is "only selfies are scored". Pinned in Task 2.
5. **The sync is cut off after the server saved the item but before the app removed it from its queue.** The resend must return the same result and create nothing new. Pinned in Tasks 5 and 6.

---

### Task 1: Settings, per-employee photo overrides, bulk change

**Files:**
- Create: `backend/database/migrations/2026_12_21_000001_create_settings_and_photo_overrides.php`
- Create: `backend/app/Models/Setting.php`
- Create: `backend/app/Http/Controllers/Admin/SettingsController.php`
- Create: `backend/resources/views/admin/settings/edit.blade.php`
- Modify: `backend/app/Models/User.php`, `backend/app/Http/Controllers/Admin/EmployeeController.php`, `backend/resources/views/admin/employees/form.blade.php`, `backend/resources/views/admin/employees/index.blade.php`, `backend/resources/views/admin/partials/sidebar.blade.php`, `backend/routes/web.php`, `backend/lang/ar.json`
- Test: `backend/tests/Feature/CheckInSettingsTest.php`

**Interfaces:**
- Produces: table `settings` (`key` string primary, `value` text nullable, `updated_at`), and new `users` columns `check_in_photo` and `check_in_photo_kind` (string 10, nullable).
- Produces: `Setting::get(string $key, ?string $default = null): ?string` and `Setting::put(string $key, string $value, string $reason): void`. `put` does nothing when the value is unchanged. Otherwise it upserts and writes `AuditLog::record('setting_changed', null, [$key => [$old, $new]], $key, $reason)`.
- Produces: constants `Setting::ATTENDANCE_MODE`, `CHECK_IN_PHOTO`, `CHECK_IN_PHOTO_KIND` and `OFFLINE_CHECK_IN`, plus helpers `attendanceMode(): string` (`manual`), `offlineAllowed(): bool` (`false`).
- Produces: `User::checkInPhotoRule(): ?string`. It returns `null` (no photo), `'selfie'` or `'office'`. It's `null` when the mode is `auto` or the effective rule is `off`. Otherwise it returns the user's kind override or the system kind.
- Produces: routes in the `admin.full` group:
  - `GET admin/settings` (`admin.settings.edit`) and `PUT admin/settings` (`admin.settings.update`). Fields: `attendance_mode` (`in:manual,auto`), `check_in_photo` (`in:required,off`), `check_in_photo_kind` (`in:selfie,office`), `offline_check_in` (`in:on,off`) and `reason`.
  - `POST admin/employees/photo-rule` (`admin.employees.photo-rule`). Fields: `employee_ids[]` (required, exist in users), `check_in_photo` (`in:default,required,off`), `check_in_photo_kind` (`in:default,selfie,office`) and `reason`. `default` stores `null`.

- [ ] **Step 1: Write the failing tests.**
  - `test_defaults`: mode `manual`, photo rule `'selfie'` for a new employee, and offline off.
  - `test_admin_changes_settings_with_reason_and_each_change_is_logged`: PUT changes the photo kind to `office` and offline to `on` with reason `'المكتب يطلب صورة المقر بدل السيلفي'`. There are 2 new `AuditLog` rows with `action` `setting_changed`, that reason, and `changes` like `['check_in_photo_kind' => ['selfie', 'office']]`. An unchanged field writes no row.
  - `test_reason_required_and_spaces_rejected`: a session error on `reason`, and nothing changes.
  - `test_employee_override_beats_default`: with the system rule `required`/`selfie`, an employee override `off` gives `null`. With the system rule `off`, an override `required` and kind `office` gives `'office'`.
  - `test_auto_mode_means_no_photo`: in `auto` mode every employee gets `null`.
  - `test_bulk_change_updates_selected_employees_only_and_logs_each`: for 2 of 3 employees, POST `off` with a reason. Those 2 get `check_in_photo` `'off'` and the 3rd is unchanged. There are 2 `AuditLog` rows with the reason. Setting `default` stores `null`.
  - `test_manager_cannot_change_settings_or_bulk`: both give 403.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=CheckInSettingsTest`. Expected: FAIL.

- [ ] **Step 3: Implement the settings page.** It has:
  - Mode radio cards: "Button check-in (recommended)" and "Automatic check-in", with the 5.7 warnings under automatic.
  - A photo switch "Require a photo at check-in".
  - A photo-kind radio "Selfie" / "Photo of the office".
  - A switch "Allow offline check-in", with the note that offline times are computed by the server and odd cases go to review.
  - The reason field, and a sidebar link "Settings".

  The employee edit form gets two selects: "Photo at check-in: Follow default / Required / Off" and "Photo kind: Follow default / Selfie / Office photo". These go through the existing `Audited` log.

  The employee list gets checkboxes, a "Select all" box and a bulk bar with the two selects, a reason and "Apply". The bulk action writes one `AuditLog::record('photo_rule_changed', $employee, $diff, null, $reason)` per changed employee, in one transaction.

  The list shows a small pill per employee with the effective rule ("Selfie", "Office photo" or "No photo").

- [ ] **Step 4: Run the tests.** Run: `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit.** `git commit -m "Admin settings for mode, photo rule, photo kind and offline; per-employee and bulk overrides"`.

---

### Task 2: Server: shared recording core, photo rule, automatic check-in, idempotency

**Files:**
- Create: `backend/database/migrations/2026_12_21_000002_add_photo_kind_and_request_id.php`
- Modify: `backend/app/Services/AttendanceService.php`, `backend/app/Http/Controllers/Api/AttendanceController.php`, `backend/app/Http/Controllers/Api/ProfileController.php`, `backend/app/Http/Resources/AttendanceResource.php`, `backend/resources/views/admin/reports/show.blade.php`
- Test: `backend/tests/Feature/CheckInRulesTest.php`

**Interfaces:**
- Consumes: `User::checkInPhotoRule()`, `Setting::attendanceMode()` (Task 1), `AttendanceEvent::append` (Plan A).
- Produces: new columns:
  - `attendance_events.photo_kind` (string 10, nullable)
  - `attendance_events.client_request_id` (string 64, nullable, unique with `user_id`)
  - `attendance_events.offline` (boolean, default false)
  - `attendances.check_in_photo_kind` and `check_out_photo_kind` (nullable)
  - `attendances.check_in_offline` and `check_out_offline` (boolean, default false)
- Produces: `AttendanceService::recordCheckIn(User $user, CarbonImmutable $at, array $position, ?UploadedFile $photo, string $method, array $meta = []): Attendance` and `recordCheckOut(Attendance $attendance, CarbonImmutable $at, array $position, ?UploadedFile $photo, string $method, array $meta = []): Attendance`.
  - They hold the shift, window, late, overtime and early-leave rules, the event append and the summary update, computed for `$at` instead of `now()`.
  - `$meta` keys: `device_id`, `actor_id`, `reason`, `client_request_id`, `photo_kind` and `offline` (bool).
  - `recordCheckOut` accepts an attendance that is open **or** has `check_out_missing` and clears the flag.
  - The online `checkIn`/`checkOut`, Plan A's `checkInOnBehalf`/`checkOutOnBehalf` and Task 5's offline sync all call these.
- Produces: `POST /attendance/check-in` and `/check-out` accept `method` (nullable, `in:auto`, check-in only) and `client_request_id` (nullable, max 64). `selfie` is required when `checkInPhotoRule()` isn't null and `method` isn't `auto`.
- Produces: `/me` adds `settings.attendance_mode`, `settings.check_in_photo` (`null` | `'selfie'` | `'office'`), `settings.offline_check_in` (bool) and `shift.check_in_opens_at` (start minus `early_check_in_minutes`, ISO-8601). It also adds `clock` = `{server_time, token}`, where `token = hash_hmac('sha256', server_time.'|'.user_id, config('app.key'))`. Check-in and check-out responses include the same `clock` object.

- [ ] **Step 1: Write the failing tests.** Copy the setup and helpers from `AttendanceFlowTest`.
  - `test_photo_required_by_default`: no selfie gives a validation error on `selfie`.
  - `test_photo_off_for_employee_allows_check_in_without_photo`: override `off` with no selfie gives 201, and `check_in_selfie` is null.
  - `test_office_photo_is_stored_with_kind_and_not_face_matched` (Review Focus 4): rule `office`, with a spy on `FaceMatcher` (bind a fake in the container). The check-in has `check_in_photo_kind` `office`, the event's `photo_kind` is `office`, and `scoreLater` is never called. With rule `selfie`, it's called once.
  - `test_auto_check_in_without_photo_in_auto_mode`: 201 with `check_in_method` `auto`.
  - `test_auto_check_in_refused_in_manual_mode`: 422 with `code` `auto_mode_off`.
  - `test_auto_check_in_runs_location_checks`: a mocked position gives `mock_location`, accuracy 200 gives `low_accuracy`, and 500 m away gives `outside_area`, even with approved field work today.
  - `test_repeated_client_request_id_returns_saved_result` (Review Focus 5, online half): an identical POST twice gives 201 then 200, the same attendance id, and 1 event. The same holds for check-out.
  - `test_me_exposes_settings_window_and_signed_clock`: the token equals `hash_hmac` of the returned `server_time` and the user id.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=CheckInRulesTest`. Expected: FAIL.

- [ ] **Step 3: Implement.**
  - Extract `recordCheckIn`/`recordCheckOut` from the existing methods.
  - `FaceMatcher::scoreLater` runs only when `photo_kind === 'selfie'`.
  - An idempotency lookup goes at the top of the online methods.
  - In auto mode, `assertAtWork` is called with a new `bool $requireArea = true` argument, which skips QR and field work.
  - The report detail page labels the photo as "Selfie" or "Office photo".

- [ ] **Step 4: Run the tests.** Run: `php artisan test`. Expected: all PASS, including Plan A's tests, since on-behalf now goes through the shared core.

- [ ] **Step 5: Commit.** `git commit -m "Shared check-in core with photo rule, office photos, auto check-in and idempotent requests"`.

---

### Task 3: App: photo rule, office photo capture, weak-connection retry

**Files:**
- Create: `frontend/lib/services/retry.dart`
- Modify: `frontend/lib/models.dart` (`Profile.attendanceMode`, `Profile.checkInPhoto`, `Profile.offlineAllowed`, `ShiftInfo.checkInOpensAt`), `frontend/lib/screens/selfie_screen.dart`, `frontend/lib/actions.dart`, `frontend/lib/state/app_state.dart`, `frontend/lib/i18n.dart`
- Test: `frontend/test/retry_test.dart`, `frontend/test/features_test.dart`

**Interfaces:**
- Consumes: `/me` fields from Task 2.
- Produces: `SelfieScreen({required String title, DateTime? dueAt, PhotoKind kind = PhotoKind.selfie})` with `enum PhotoKind { selfie, office }`. `office` uses `CameraLensDirection.back`, skips the smile/liveness step, and returns `SelfieResult(file, livenessPassed: false)`.
- Produces: `Future<T> withRetry<T>(Future<T> Function() call, {List<Duration> delays = const [Duration(seconds: 2), Duration(seconds: 5), Duration(seconds: 10)], void Function(int attempt, int total)? onRetry})`. It retries only on `ApiException` with `status == null`.
- Produces: `AppState.checkIn`/`checkOut` take `File? photo` and `PhotoKind? kind`, generate one UUID v4 per action and send it as `client_request_id` on every attempt. They rebuild the `FormData` and `MultipartFile` on each attempt.

- [ ] **Step 1: Write the failing tests.**
  - `retry_test.dart`: two status-null failures and then success gives 3 calls and `onRetry` calls `(1,2)` then `(2,2)`. Status 422 is rethrown after 1 call. Always failing is rethrown after 3 calls. Use `delays: [Duration.zero, Duration.zero]`.
  - `features_test.dart`: `Profile.fromJson` with `settings.check_in_photo: 'office'` gives `checkInPhoto == PhotoKind.office`, `null` gives `null`, and a missing key gives `PhotoKind.selfie` (old servers).

- [ ] **Step 2: Run them and confirm they fail.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test` from `frontend/`. Expected: FAIL.

- [ ] **Step 3: Implement the flow.** In `actions.dart` check-in/out:
  - Photo rule `null`: skip the camera.
  - `office`: open `SelfieScreen` with `kind: PhotoKind.office` and title `officePhotoTitle` (en "Take a photo of the office", ar "التقط صورة للمقر").
  - `selfie`: the current behaviour.
  - While retrying, show `weakConnectionRetry` (en "Weak connection, trying again ({n}/{total})…", ar "الاتصال ضعيف، جارٍ إعادة المحاولة ({n}/{total})…").

- [ ] **Step 4: Run the tests and analyzer.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter analyze` and `C:\Users\ONYX\dev\flutter\bin\flutter test`. Expected: clean, all PASS.

- [ ] **Step 5: Commit.** `git commit -m "App follows the photo rule, supports office photos and retries on weak connection"`.

---

### Task 4: App: trusted clock native channel

**Files:**
- Create: `frontend/lib/services/trusted_clock.dart`
- Modify: `frontend/android/app/src/main/kotlin/com/attendance/attendance_app/MainActivity.kt`, `frontend/ios/Runner/AppDelegate.swift`
- Test: `frontend/test/trusted_clock_test.dart`

**Interfaces:**
- Produces: `class ClockReading { final int elapsedMs; final String? bootId; final DateTime wallTime; final bool? autoTimeEnabled; final int? gpsFixUtcMs; final int? gpsFixElapsedMs; }` and `TrustedClock.read(): Future<ClockReading>` over `MethodChannel('attendance/clock')`, method `read`. It returns `{elapsedMs: int, bootId: String?, autoTimeEnabled: bool?, gpsFixUtcMs: int?, gpsFixElapsedMs: int?}`.
  - Android: `SystemClock.elapsedRealtime()` (counts deep sleep). `bootId` = `Settings.Global.getInt(contentResolver, Settings.Global.BOOT_COUNT)` as a string, or `null` if that throws.
  - Android: `autoTimeEnabled` = `Settings.Global.getInt(contentResolver, Settings.Global.AUTO_TIME, 0) == 1`.
  - Android: the GPS fix comes from `LocationManager.getLastKnownLocation(LocationManager.GPS_PROVIDER)`. `gpsFixUtcMs = location.time` (satellite UTC for this provider) and `gpsFixElapsedMs = location.elapsedRealtimeNanos / 1_000_000`. Both are `null` when there's no GPS fix or no permission. Use the GPS provider only, never the fused or network one, because their time can come from the phone clock.
  - iOS: `mach_continuous_time()` converted to ms with `mach_timebase_info` (counts sleep). `bootId` = `sysctlbyname("kern.bootsessionuuid")`, or `null` on failure. `autoTimeEnabled`, `gpsFixUtcMs` and `gpsFixElapsedMs` are always `null`, because `CLLocation.timestamp` follows the phone clock.
- Produces: `class ClockAnchor { String serverTime; String token; int elapsedMs; String? bootId; }` and `ClockAnchorStore.save(Map clockJson)` / `ClockAnchorStore.latest(): Future<ClockAnchor?>` (SharedPreferences). `AppState` saves an anchor from every `/me`, check-in and check-out response's `clock`, read at the moment the response arrives.

- [ ] **Step 1: Write the failing test.** Mock the channel with `TestDefaultBinaryMessengerBinding`. `read()` maps `{elapsedMs: 1234, bootId: '7', autoTimeEnabled: false, gpsFixUtcMs: 1765700000000, gpsFixElapsedMs: 1200}` to the right `ClockReading`. Missing or `null` values stay `null`. `ClockAnchorStore` round-trips through `SharedPreferences.setMockInitialValues({})`.

- [ ] **Step 2: Run it and confirm it fails.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test test/trusted_clock_test.dart`. Expected: FAIL.

- [ ] **Step 3: Implement** the Dart side and both native handlers.

- [ ] **Step 4: Run the tests.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test`. Expected: PASS.

- [ ] **Step 5: Check on real devices**, one Android and one iPhone, and write the results into the commit message:
  - Read the clock, change the phone date by 2 hours, and read again: `elapsedMs` grows by the real seconds only.
  - Kill and reopen the app: the `bootId` is the same.
  - Reboot: the `bootId` changes and `elapsedMs` restarts near 0.
  - Android: switch "Automatic date & time" off, and `autoTimeEnabled` becomes `false`.
  - Android: outdoors with GPS on, after changing the phone time by 2 hours, `gpsFixUtcMs` still matches the real UTC time within a few seconds.

  If iOS doesn't give `kern.bootsessionuuid`, return `null`. The server then treats every iOS reboot as unverified, which is safe.

- [ ] **Step 6: Commit.** `git commit -m "Trusted clock: elapsed-since-boot and boot id from native code"`.

---

### Task 5: Server: offline sync with time and location verification, admin review

**Files:**
- Create: `backend/database/migrations/2026_12_21_000003_create_offline_submissions_table.php`
- Create: `backend/app/Models/OfflineSubmission.php`
- Create: `backend/app/Services/OfflineClock.php`, `backend/app/Services/OfflineSyncService.php`
- Create: `backend/app/Http/Controllers/Api/OfflineSyncController.php`
- Create: `backend/app/Http/Controllers/Admin/OfflineReviewController.php`
- Create: `backend/resources/views/admin/offline/index.blade.php`
- Modify: `backend/routes/api.php`, `backend/routes/web.php`, `backend/config/attendance.php`, `backend/resources/views/admin/partials/sidebar.blade.php`, `backend/resources/views/admin/dashboard.blade.php`, the report views (pill "Offline · synced HH:MM"), `backend/lang/ar.json`
- Test: `backend/tests/Unit/OfflineClockTest.php`, `backend/tests/Feature/OfflineSyncTest.php`

**Interfaces:**
- Consumes: `recordCheckIn`/`recordCheckOut` (Task 2), `User::checkInPhotoRule()` and `Setting::offlineAllowed()` (Task 1), `PushNotifier::toUser`, `AuditLog::record`.
- Produces: table `offline_submissions` with:
  - `id`, `user_id`, `device_id`, `client_request_id` (unique with `user_id`), `type`
  - `position` (json: lat, lng, accuracy, is_mocked), `photo`, `photo_kind`, `clock` (json: the raw values sent)
  - `resolved_at` (nullable), `time_source` (`same_boot` | `anchor` | null), `phone_clock_offset_seconds` (int, nullable), `gps_offset_seconds` (int, nullable), `flags` (json array, blocking), `notes` (json array, informational: `phone_clock_changed`, `auto_time_off`)
  - `status` (`applied` | `pending_review` | `rejected`), `reject_code`, `attendance_id`
  - `reviewed_by`, `reviewed_at`, `review_note`, timestamps
- Produces: `OfflineClock::resolve(array $clock, CarbonImmutable $receivedAt, int $userId): array{at: ?CarbonImmutable, source: ?string, flags: list<string>, notes: list<string>, phone_offset: ?int, gps_at: ?CarbonImmutable, gps_offset: ?int}`. It must follow this algorithm exactly:
  1. **Same boot:** if `sync_boot_id` and `event_boot_id` are both non-null, equal, and `sync_elapsed_ms ≥ event_elapsed_ms`, then `same = receivedAt − (sync_elapsed_ms − event_elapsed_ms)`.
  2. **Anchor:** if `anchor` is present, its token equals `hash_hmac('sha256', anchor.server_time.'|'.userId, app.key)`, `anchor.boot_id` equals `event_boot_id` (non-null), and `event_elapsed_ms ≥ anchor.elapsed_ms`, then `anchored = anchor.server_time + (event_elapsed_ms − anchor.elapsed_ms)`. A bad token adds the flag `anchor_invalid`.
  3. `at = same ?? anchored`, and `source` is set to match. If both exist and differ by more than 120 s, add `clock_mismatch`. If neither exists, add `time_unverified`.
  4. If `at > receivedAt` or `at < receivedAt − offline_max_hours`, add `time_out_of_range`.
  5. **GPS time:** if `gps_fix_utc_ms` and `gps_fix_elapsed_ms` are present and `0 ≤ event_elapsed_ms − gps_fix_elapsed_ms ≤ 600000`, then `gpsAt = gps_fix_utc_ms + (event_elapsed_ms − gps_fix_elapsed_ms)`. When `at` is set, `gps_offset = at − gpsAt` in seconds. If `|gps_offset| > 120`, add `gps_time_mismatch`. `gpsAt` is always returned as `gps_at`. When `at` is null, it's the suggested time for the admin review form. Otherwise the GPS values are ignored.
  6. **Notes (never blocking):** `phone_offset = device_wall_time − at` in seconds. If `|phone_offset| > 300`, add the note `phone_clock_changed`. If `auto_time_enabled === false`, add the note `auto_time_off`.
- Produces: `OfflineSyncService::sync(User $user, Device $device, array $data, ?UploadedFile $photo, CarbonImmutable $receivedAt): OfflineSubmission` and `OfflineSyncService::approve(OfflineSubmission $s, User $admin, string $reason, CarbonImmutable $at): OfflineSubmission` / `reject(OfflineSubmission $s, User $admin, string $reason): OfflineSubmission`.
- Produces: `POST /api/v1/attendance/offline` (inside the `auth:sanctum` + `device` group, `throttle:30,1`), multipart. Fields: `client_request_id` (required), `type` (`check_in|check_out`), the position fields, `photo` (nullable image ≤ 5 MB), `photo_kind` (nullable, `in:selfie,office`), `event_elapsed_ms`, `event_boot_id`, `sync_elapsed_ms`, `sync_boot_id`, `device_wall_time`, `auto_time_enabled` (nullable boolean), `gps_fix_utc_ms` and `gps_fix_elapsed_ms` (nullable integers), and `anchor[server_time|token|elapsed_ms|boot_id]` (nullable). It returns `{status, reject_code, resolved_at, attendance}` with 200 in every decided case.
- Produces: admin routes `GET admin/offline`, `POST admin/offline/{submission}/approve` (`reason`, `at`) and `POST admin/offline/{submission}/reject` (`reason`), all `admin.full`.

**Decision order in `sync()`**, all inside one transaction:
1. An existing `client_request_id` for this user returns that submission unchanged.
2. Resolve the time.
3. **Reject** (`reject_code`, push to the employee: "Your offline check-in of {time} was refused: {reason}") if the position is mocked (`mock_location`), its accuracy is above the max (`low_accuracy`), it's outside the area assigned on `at`'s date (`outside_area`), or a photo is required by the rule but missing (`photo_required`).
4. **Pending review** if `flags` contains `time_unverified`, `time_out_of_range`, `clock_mismatch`, `anchor_invalid` or `gps_time_mismatch`, or offline is turned off (`offline_disabled`), or the record can't be applied cleanly (`conflict`: a check-in for a day that already has one, or a check-out with no matching open or missing day, or `at` earlier than that day's check-in). Admins get a push "Offline check-in needs review".
5. Otherwise **apply**: `recordCheckIn` or `recordCheckOut` at `at`, keeping the original method, with `meta.offline = true`. Shift-window errors (`too_early`, `shift_ended`, `not_work_day`) become **rejected** with that code.

**Approve and reject:**
- **Approve:** apply at the admin-chosen `at` (defaults to `resolved_at`, else the GPS time from step 5, else `device_wall_time`), with `actor_id` = the admin and `reason`. It writes `AuditLog::record('offline_approved', $submission, [...], label, $reason)`.
- **Reject:** writes `offline_rejected` with the reason and pushes the employee.

- [ ] **Step 1: Write the failing unit tests** in `OfflineClockTest`. Create the `tests/Unit` folder (the suite is already in `phpunit.xml`). The test extends `Tests\TestCase` because `resolve` reads `app.key`. Tests:
  - `test_same_boot_uses_receipt_minus_elapsed`: event at 1,000,000 ms, sync at 1,600,000 ms, received 09:10:00 gives `at` 09:00:00 with source `same_boot`.
  - `test_phone_clock_change_does_not_move_the_time` (Review Focus 1): the same values with `device_wall_time` 11:00 still give 09:00:00. `phone_offset` is 7200, `notes` is `['phone_clock_changed']`, and `flags` is empty.
  - `test_auto_time_off_is_a_note_only`: `auto_time_enabled: false` gives `notes` containing `auto_time_off`, `flags` empty, and `at` unchanged.
  - `test_gps_time_agrees`: a GPS fix 60,000 ms before the event whose UTC equals 08:59:00 gives `gps_offset` 0 and no flag.
  - `test_gps_time_mismatch_flags_for_review`: the same fix with UTC 08:49:00 gives `gps_offset` 600 and `flags` containing `gps_time_mismatch`.
  - `test_old_or_missing_gps_fix_is_ignored`: a fix 700,000 ms before the event, or no fix, gives `gps_offset` null and no GPS flag.
  - `test_gps_time_suggested_when_time_unverified`: reboot with no anchor but a recent fix gives `at` null and `gps_at` equal to the GPS-derived time.
  - `test_reboot_with_valid_anchor_uses_anchor`: sync boot `'8'`, event and anchor boot `'7'`, anchor at 08:30:00 with elapsed 500,000, event elapsed 2,300,000 gives 09:00:00 with source `anchor`.
  - `test_reboot_without_anchor_is_unverified` (Review Focus 2): the flags contain `time_unverified` and `at` is null.
  - `test_forged_anchor_is_ignored`: a wrong token gives the flags `anchor_invalid` and `time_unverified`.
  - `test_null_boot_ids_never_match`: both null with no anchor gives `time_unverified`.
  - `test_mismatch_and_range_flags`: same-boot and anchor results 5 minutes apart give `clock_mismatch`. An `at` 80 h before receipt gives `time_out_of_range`.

- [ ] **Step 2: Write the failing feature tests** in `OfflineSyncTest`. Use the `AttendanceFlowTest` setup with offline turned on. Build the clock values with same boot `'7'` unless the test says otherwise.
  - `test_offline_check_in_applies_with_computed_time`: captured at 08:05, synced at 10:00 gives `applied`, `check_in_at` 08:05, `late_minutes` 0 (grace 15), `check_in_offline` true, and the event's `offline` true.
  - `test_offline_check_in_outside_area_is_rejected_and_employee_notified`: 500 m away gives `rejected` with `outside_area`, no attendance, and an `AppNotification` for the employee. A mocked position gives `mock_location`.
  - `test_unverified_time_goes_to_review_and_admin_approves`: reboot with no anchor gives `pending_review` and no attendance. The admin approves at 08:05 with a reason: the attendance exists with `check_in_by` equal to the admin, and an `AuditLog` row `offline_approved` has the reason.
  - `test_offline_check_out_clears_missing_flag` (Review Focus 3): the day was marked missing by `attendance:missing-checkouts`. An offline check-out captured at 16:00 gives `applied`, `check_out_missing` false and `worked_minutes` 475.
  - `test_second_check_in_same_day_is_conflict`: an online check-in at 08:05 plus an offline check-in captured at 08:10 gives `pending_review` with flag `conflict`.
  - `test_resend_returns_same_submission` (Review Focus 5): the same `client_request_id` twice gives the same submission id, 1 event, and the same JSON.
  - `test_offline_disabled_goes_to_review`.
  - `test_auto_time_off_still_applies_with_note`: `auto_time_enabled=0` gives `applied`, and the submission's `notes` contains `auto_time_off`.
  - `test_gps_mismatch_goes_to_review`: elapsed values that put the event at 08:05 but GPS time saying 07:30 give `pending_review`, flag `gps_time_mismatch`, and no attendance.
  - `test_review_page_lists_pending_with_flags_and_notes`: the admin sees `__('Phone clock was off by :n min', ['n' => 120])`, `__('Automatic date & time was off')` and `__('GPS time differs by :n min', ['n' => 35])`.

- [ ] **Step 3: Run them and confirm they fail.** Run: `php artisan test --filter=Offline`. Expected: FAIL.

- [ ] **Step 4: Implement** `OfflineClock`, `OfflineSyncService`, the endpoint, and the review page. The review page lists pending and rejected items, newest first. Each shows the employee, type, computed time vs phone time vs GPS time (when present), flags and notes in plain words, a map link for the position, and the photo. It has approve (with time and reason) and reject (with reason) forms. The dashboard shows a "Offline items to review" count, and there's a sidebar link.

- [ ] **Step 5: Run the tests.** Run: `php artisan test`. Expected: all PASS.

- [ ] **Step 6: Commit.** `git commit -m "Offline sync: server-computed time, location re-check, admin review"`.

---

### Task 6: App: offline queue and sync

**Files:**
- Create: `frontend/lib/services/offline_queue.dart`, `frontend/lib/services/offline_sync.dart`
- Modify: `frontend/pubspec.yaml` (add `path_provider`), `frontend/lib/state/app_state.dart`, `frontend/lib/actions.dart`, `frontend/lib/screens/home_screen.dart`, `frontend/lib/i18n.dart`
- Test: `frontend/test/offline_queue_test.dart`, `frontend/test/offline_sync_test.dart`

**Interfaces:**
- Consumes: `TrustedClock.read`, `ClockAnchorStore.latest` (Task 4), `withRetry` (Task 3), `POST /attendance/offline` (Task 5).
- Produces: `class OfflineItem` (JSON-serialisable) with these fields:
  - `clientRequestId`, `type` (`check_in|check_out`)
  - `latitude`, `longitude`, `accuracy`, `isMocked`
  - `photoPath`, `photoKind`
  - `eventElapsedMs`, `eventBootId`, `deviceWallTime`, `autoTimeEnabled`, `gpsFixUtcMs`, `gpsFixElapsedMs` (all from the `ClockReading` taken at capture)
  - `anchor` (`ClockAnchor?`, taken from the latest anchor **at capture time**)
  - `capturedAt` (estimated time, display only)
- Produces: `OfflineQueue(Directory dir)` with `load()`, `add(OfflineItem)` (it copies the photo into `dir/photos/`), `items` (in capture order), `remove(String clientRequestId)` (it deletes the photo) and `pendingCheckInToday(DateTime estimatedNow): bool`. Storage is `dir/offline_queue.json`, written atomically (write a temp file, then rename).
- Produces: `OfflineSync(OfflineQueue queue, Future<Map<String, dynamic>> Function(OfflineItem item, ClockReading syncClock) send)` with `Future<List<SyncResult>> flush()`.
  - It sends items one by one in order, reading `TrustedClock` right before each send.
  - Any server answer (applied, pending or rejected) removes the item.
  - A no-response `ApiException` stops the flush and keeps the rest.
  - A second `flush()` while one is running returns immediately.

**Flow:**
- The clock reading, position and photo are taken at **capture** (when the photo is taken, or when the position is read if there's no photo), not after the network fails.
- On Android, read the capture position with `AndroidSettings(accuracy: LocationAccuracy.high, forceLocationManager: true)`. This runs the GPS provider, so `TrustedClock.read()` right after it gets a fresh GPS fix. The default fused provider may leave no GPS-provider fix at all.
- Online check-in/out first tries the normal call with `withRetry`. If the last error has no response and `profile.offlineAllowed` is true, the app enqueues the captured item and shows `savedOffline` (en "No connection. Your check-in is saved on this phone and will be sent automatically.", ar "لا يوجد اتصال. تم حفظ تسجيلك على الهاتف وسيُرسل تلقائياً.").
- **Local checks before queuing:** inside the cached area, accuracy within the cached max, not mocked, and no queued or online check-in today. If the phone itself shows the position outside the area or mocked, nothing is queued and the usual error shows.
- **When the queue flushes:** at app start, on resume, every 60 s while items wait, and **before** any online check-in/out.
- After a flush, the app refreshes `/me` and shows a local notification for each `rejected` (with the reason) or `pending_review` item.
- **Home screen:** a "Waiting to send (N)" chip. Queued check-ins count as "checked in", so an offline check-out is possible the same day.

- [ ] **Step 1: Write the failing tests** (use a temp directory and a fake `send`):
  - `offline_queue_test`: items survive `load()` in a new instance in the same order. `remove` deletes the photo file. A crash mid-write (a leftover temp file) doesn't corrupt the queue.
  - `offline_sync_test`:
    - `sends_in_capture_order`: the check-in is sent before the check-out.
    - `stops_on_network_error_and_keeps_rest`: with fake results `[applied, ApiException(status null)]`, 1 item is left.
    - `removes_on_rejected_and_pending`.
    - `resend_after_crash_is_safe` (Review Focus 5, app half): `send` succeeds but the app "crashes" before `remove` (simulated by not calling it). On a new instance `flush()` sends the same `clientRequestId` again.
    - `concurrent_flush_runs_once`.

- [ ] **Step 2: Run them and confirm they fail.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test test/offline_queue_test.dart test/offline_sync_test.dart`. Expected: FAIL.

- [ ] **Step 3: Implement** the queue, the sync and the wiring described above.

- [ ] **Step 4: Run the tests and analyzer.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter analyze` and `C:\Users\ONYX\dev\flutter\bin\flutter test`. Expected: clean, all PASS.

- [ ] **Step 5: Run these scenarios on a real device** with offline turned on:
  1. Airplane mode, check in, wait 10 min, turn data on: the attendance shows the capture time with an "Offline" pill.
  2. Airplane mode, check in, change the phone time by +2 h, turn data on: the time is correct, and admins see "Phone clock was off by 120 min".
  3. Airplane mode, check in, reboot, turn data on: it lands on the admin review page as "time unverified" if no anchor exists in that boot, or is applied via the anchor if the app talked to the server earlier in that boot.
  4. Airplane mode at home (outside the area): the app refuses locally and nothing is queued.

- [ ] **Step 6: Commit.** `git commit -m "Offline check-in/out queue that syncs safely when back online"`.

---

### Task 7: App: automatic-mode arrival watcher

**Files:**
- Create: `frontend/lib/services/arrival_watcher.dart`, `frontend/lib/screens/background_location_screen.dart`
- Modify: `frontend/lib/state/app_state.dart`, `frontend/lib/screens/home_screen.dart`, `frontend/lib/services/location.dart`, `frontend/lib/i18n.dart`, `frontend/android/app/src/main/AndroidManifest.xml`, `DEPLOY-RAILWAY.md` (or `README.md`, wherever store/build notes live)
- Test: `frontend/test/arrival_watcher_test.dart`

**Interfaces:**
- Consumes: `Profile.attendanceMode`, `ShiftInfo.checkInOpensAt` (Task 3), the check-in call with `method=auto` (Task 2), the offline queue (Task 6). In auto mode with no connection, the watcher's check-in is queued like a manual one, with no photo.
- Produces: `ArrivalWatcher({required Stream<Position> positions, required WorkArea area, required DateTime opensAt, required DateTime closesAt, required double maxAccuracy, required Future<bool> Function(Position) checkIn, DateTime Function()? now})` with `start()`, `stop()` and `bool get done`.
  - It calls `checkIn` for the first position that is inside the area, has accuracy ≤ `maxAccuracy`, isn't mocked, and falls within `[opensAt, closesAt)`.
  - It ignores positions while a call is in flight.
  - `true` sets `done` and stops. `false` keeps watching.
- Produces: `LocationHelper.ensureAlwaysPermission(): Future<bool>`.

- [ ] **Step 1: Write the failing tests** with a `StreamController<Position>` and a fake clock:
  - `ignores_positions_before_the_window`: 06:30 gives no call. 07:01 gives 1 call.
  - `one_request_in_flight`: 2 inside positions while pending give 1 call.
  - `skips_outside_inaccurate_and_mocked_fixes`.
  - `stops_after_success_keeps_watching_after_refusal`.

- [ ] **Step 2: Run them and confirm they fail.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test test/arrival_watcher_test.dart`. Expected: FAIL.

- [ ] **Step 3: Implement the watcher.** `AppState` runs it while all of these hold: `attendanceMode == 'auto'`, the day is a work day, there's no `today` attendance and no queued check-in, and the "Always" permission is granted. It stops when any of them stops holding, and on server code `auto_mode_off`.

  The stream reuses the `Tracker` settings: Android foreground notification "Automatic check-in is on", iOS `allowBackgroundLocationUpdates`, and a `distanceFilter` of 25 m. Positions go nowhere except the single check-in (section 7).

- [ ] **Step 4: Add the permission screen, home card, manifest and docs.**
  - The permission screen explains that only arrival is detected, no route is stored, and the battery cost, with a button to `Geolocator.openAppSettings()`.
  - The home card `autoModeOn` (en "Automatic check-in is on: you'll be checked in when you arrive", ar "التسجيل التلقائي مفعّل: سيتم تسجيل حضورك عند وصولك") sits above the fallback button `checkInWithPhoto`.
  - Add `<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />` to the manifest.
  - Deploy notes cover:
    - The Play Console background-location declaration and the App Store review note.
    - After a reboot or force-close, the employee opens the app once, and the pre-shift reminder push covers this.
    - Offline mode can't fully stop a modified (hacked) copy of the app from sending made-up elapsed times. On Android the GPS satellite time catches it when a recent GPS fix exists. Otherwise the admin review page and the clock notes are the safety net.

- [ ] **Step 5: Run the tests and analyzer, then check on devices.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter analyze` and `C:\Users\ONYX\dev\flutter\bin\flutter test`. On one Android and one iPhone, walk into the area in auto mode: exactly one `auto` check-in arrives. Switch to manual in the admin panel and refresh: the watcher notification disappears.

- [ ] **Step 6: Commit.** `git commit -m "Automatic check-in on arrival when the admin enables auto mode"`.
