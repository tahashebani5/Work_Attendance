# Record Integrity & Admin Actions Implementation Plan (Plan A of 2)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Close the record-keeping gaps between the current system and the proposal: a tamper-evident permanent log, every check-in/out kept as its own unchangeable event, corrections that add entries instead of overwriting, admin check-in/out on behalf with a mandatory reason, early-leave flags, and "check-out not recorded" days sent to admin review instead of being closed silently.

**Architecture:** Two append-only tables (`audit_logs`, new `attendance_events`) are protected by database triggers (`BEFORE UPDATE` / `BEFORE DELETE` abort) and by model guards. `audit_logs` gets a sequence number and a SHA-256 hash chain that `audit:verify` checks. The existing `attendances` row stays as the per-day summary that reports read. Every action that changes it also appends an `attendance_events` row, so the original values are never lost.

**Tech Stack:** Laravel 13 (PHP 8.4), MySQL in production, SQLite `:memory:` in tests (PHPUnit), Blade admin panel, Flutter app.

**Spec:** `C:\Users\ONYX\Downloads\Telegram Desktop\مقترح الحضور والغياب.pdf` (proposal v1.0, 13/12/2026). This plan covers sections 4 (Check In / Check Out details table), 5.2 (on-behalf), 5.3 (audit log), 5.5 and 5.6. Plan B (`2026-12-13-attendance-modes-and-retry.md`) covers 5.7 and the weak-connection risk in section 10.

**Out of scope, needs the user's decision first:** section 7 of the proposal forbids continuous tracking. The current location pings, area exits and signal-lost checks contradict it. Neither plan touches them.

## Global Constraints

- The permanent log can't be deleted or edited by any user, admin included. Corrections are new entries that replace the old one in views and reports, and the original stays saved and visible (5.6).
- Every log entry has a sequence number, a server timestamp, the actor's identity and the written reason (5.6).
- The database blocks UPDATE and DELETE on the log table, and entries are linked by a hash chain that exposes tampering (5.6).
- An on-behalf action runs only after a clear written reason is entered. An empty reason is refused (5.5).
- On-behalf actions show in reports as "تسجيل بالنيابة" (recorded on behalf) with the name of the admin who did it (5.5).
- Saved records are never edited. Any correction is a new entry (section 4).
- Recording method is stored with every action: photo, automatic, or on behalf (section 4). Existing values `gps | qr | field_work | correction` stay. This plan adds `on_behalf`, Plan B adds `auto`, and `system` is used only for legacy auto-closed rows.
- Forgotten check-out: the day is marked "انصراف غير مسجل" (check-out not recorded) at its end and sent to admin review (section 4 table).
- Check-out flags early leave before the scheduled end of work (section 4 table).
- Only the full admin (`admin.full` middleware, `User::ROLE_ADMIN`) can record on behalf. Department managers can't (5.5: "مدير النظام", the system admin).
- Every new admin-facing string needs an Arabic entry in `backend/lang/ar.json`. Every new app string needs both `en` and `ar` in `frontend/lib/i18n.dart`.
- Run backend tests from `backend/` in PowerShell: `php artisan test` (PHP comes from Herd). Run Flutter with `C:\Users\ONYX\dev\flutter\bin\flutter`.

## Review Focus

1. **Arabic text and nested arrays in `changes`.** After a MySQL round trip, `audit:verify` must still pass. The plan stores `changes` as text and hashes the raw stored string, never re-encoded JSON. Pinned in Task 1.
2. **Two log writes in one transaction** (approving a correction writes `corrected` and `approved`). Sequence numbers must be consecutive and the chain valid. Pinned in Task 1.
3. **An employee with yesterday's day marked "check-out not recorded" opens the app today.** They must be able to check in, and check-out must not pick up yesterday's row. Pinned in Task 4.
4. **On-behalf reason made only of spaces.** It must be refused like an empty one. Pinned in Task 5.
5. **A correction approved for a day marked "check-out not recorded".** It must clear the flag and compute worked time, and the original check-in event must stay visible. Pinned in Task 4.

---

### Task 1: Tamper-evident audit log

**Files:**
- Create: `backend/app/Support/AppendOnly.php`
- Create: `backend/database/migrations/2026_12_20_000001_make_audit_logs_append_only.php`
- Create: `backend/app/Services/AuditChain.php`
- Create: `backend/app/Console/Commands/VerifyAuditChain.php`
- Modify: `backend/app/Models/AuditLog.php`, `backend/app/Http/Controllers/Admin/AuditLogController.php`, `backend/resources/views/admin/audit/index.blade.php`, `backend/routes/web.php`, `backend/routes/console.php`, `backend/lang/ar.json`
- Test: `backend/tests/Feature/AuditLogIntegrityTest.php`

**Interfaces:**
- Produces: `AppendOnly::protect(string $table): void` and `AppendOnly::release(string $table): void`. They create or drop triggers `{table}_no_update` and `{table}_no_delete` for drivers `mysql`, `mariadb` and `sqlite`, and throw `RuntimeException` for any other driver.
- Produces: `AuditLog::record(string $action, ?Model $subject = null, array $changes = [], ?string $label = null, ?string $reason = null): AuditLog`. The signature is unchanged except for the new optional 5th parameter, so existing callers keep working.
- Produces: `AuditLog::hashFor(array $raw, string $prevHash): string`, `AuditLog::GENESIS` (64 × `'0'`).
- Produces: `AuditChain::verify(): ?int`. It returns the first broken `seq`, or `null` when the chain is intact.

- [ ] **Step 1: Write the failing tests** in `AuditLogIntegrityTest` (uses `RefreshDatabase`):
  - `test_entries_get_consecutive_seq_and_a_valid_chain`: record three entries. One has `changes = ['الاسم' => ['قديم', 'جديد'], 'nested' => ['a' => [1, 2]]]` and one has `reason: 'سبب التعديل'`. Assert `seq` is `[1, 2, 3]`, `prev_hash` of entry 1 equals `AuditLog::GENESIS`, each next `prev_hash` equals the previous `hash`, and `app(AuditChain::class)->verify()` is `null`.
  - `test_two_writes_in_one_transaction_chain_correctly`: `DB::transaction` with two `record()` calls, then assert seqs are consecutive and `verify()` is `null`.
  - `test_database_refuses_update_and_delete`: `DB::table('audit_logs')->update(['action' => 'x'])` throws `QueryException`, and the same for `->delete()`.
  - `test_model_refuses_update_and_delete`: `$log->update(['action' => 'x'])` throws `LogicException`, and the same for `$log->delete()`.
  - `test_verify_detects_tampering`: `AppendOnly::release('audit_logs')`, change `subject_label` of seq 2 via `DB::table`, then assert `verify()` returns `2`. Also assert `$this->artisan('audit:verify')->expectsOutputToContain('seq 2')->assertFailed()`.
  - `test_audit_page_shows_reason_and_can_verify`: an admin GETs `/admin/audit` and sees the reason text and `#1`. POST `/admin/audit/verify` redirects with session `status` equal to `__('Log chain intact')`.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=AuditLogIntegrityTest`. Expected: FAIL (`seq` column missing).

- [ ] **Step 3: Implement `AppendOnly`.** Use MySQL/MariaDB `CREATE TRIGGER {t}_no_update BEFORE UPDATE ON {t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{t} is append-only'` (and the same for DELETE). SQLite uses `CREATE TRIGGER … BEGIN SELECT RAISE(ABORT, '{t} is append-only'); END`. `release` runs `DROP TRIGGER IF EXISTS`.

- [ ] **Step 4: Write the migration**, in this order:
  1. `changes` → `longText()->nullable()->change()`. MySQL's `json` type rewrites JSON text, which would break hashes.
  2. Add `seq` (unsignedBigInteger, nullable, unique), `prev_hash` and `hash` (char 64, nullable), `reason` (text, nullable) and `actor_name` (string, nullable).
  3. Drop the foreign key on `user_id` but keep the column and index. A `nullOnDelete` cascade would be an UPDATE and would hit the trigger.
  4. Backfill existing rows by ascending `id`: `seq = 1..n`, `actor_name` from `users.name`, then the hash chain via `AuditLog::hashFor`.
  5. `AppendOnly::protect('audit_logs')`.

  `down()` releases the triggers and drops the new columns.

- [ ] **Step 5: Implement the hash and the writer in `AuditLog`.** The hash is SHA-256 of these values, joined with `"\n"` in this exact order, with `null` written as `''`. They are taken from the raw attribute strings (`getAttributes()` before save, `DB::table` rows when verifying):
  `prevHash, seq, user_id, actor_name, action, subject_type, subject_id, subject_label, changes, reason, ip, created_at`

  `record()`:
  - Runs inside `DB::transaction`.
  - Reads the latest row with `orderByDesc('seq')->lockForUpdate()->first()`.
  - Builds the model with `seq = last+1`, `prev_hash = last?->hash ?? GENESIS`, `created_at = now()` and `actor_name` from the acting user.
  - Sets `hash` from `getAttributes()`, then saves.
  - Retries up to 3 times on `Illuminate\Database\UniqueConstraintViolationException`.

  Register `updating` and `deleting` model events that throw `LogicException('Audit log entries cannot be changed.')`.

- [ ] **Step 6: Implement `AuditChain::verify()`.** Read rows ordered by `seq` in chunks of 1000. It's a break when a `seq` is not previous+1, `prev_hash` doesn't equal the previous `hash`, or `hash` doesn't equal `hashFor(row, prev_hash)`.

- [ ] **Step 7: Add the command and the admin page.**
  - `audit:verify` prints `Log chain intact (N entries)` or `Log chain broken at seq X` and returns failure on a break.
  - Schedule it `->daily()` in `routes/console.php`. When it fails, it pushes to every active admin via `PushNotifier::toUser($admin, 'Audit log tampering detected', …, ['type' => 'audit_broken'])`.
  - Add the route `POST admin/audit/verify` inside the `admin.full` group, name `admin.audit.verify`.
  - The page shows columns `#` (seq), actor (`actor_name`) and reason, plus a "Verify chain" button.
  - Add Arabic strings.

- [ ] **Step 8: Run the tests.** Run: `php artisan test --filter=AuditLogIntegrityTest`, then the full suite `php artisan test`. Expected: all PASS, and existing tests that write audit entries still pass.

- [ ] **Step 9: Commit.** `git add` the files above, then `git commit -m "Make the audit log append-only with a verifiable hash chain"`.

---

### Task 2: Attendance event log

**Files:**
- Create: `backend/database/migrations/2026_12_20_000002_create_attendance_events_table.php`
- Create: `backend/app/Models/AttendanceEvent.php`
- Modify: `backend/app/Models/Attendance.php`, `backend/app/Services/AttendanceService.php`
- Test: `backend/tests/Feature/AttendanceEventsTest.php`

**Interfaces:**
- Consumes: `AppendOnly::protect()` (Task 1).
- Produces: table `attendance_events` with these columns:
  - `id`, `attendance_id` (FK restrict), `user_id` (FK restrict)
  - `type` (`check_in|check_out`), `method` (string 20)
  - `occurred_at` (the effective time), `latitude`/`longitude` (decimal 10,7, nullable), `accuracy` (float, nullable), `selfie` (nullable)
  - `device_id` (FK `devices`, nullable, no cascade), `actor_id` (user who acted for the employee, nullable, no cascade), `reason` (text, nullable), `supersedes_id` (self FK, nullable)
  - `created_at` (server stamp)
- Produces: new `attendances` columns `check_out_method` (string 20, nullable), and `check_in_by` / `check_out_by` (FK users, nullable, `nullOnDelete`).
- Produces: `AttendanceEvent::append(Attendance $attendance, string $type, array $data): AttendanceEvent`, constants `TYPE_IN = 'check_in'` and `TYPE_OUT = 'check_out'`, and `Attendance::events(): HasMany`.

- [ ] **Step 1: Write the failing tests.** Copy the setup and `login()`/`position()` helpers from `AttendanceFlowTest`.
  - `test_check_in_and_check_out_each_write_an_event`: check in through the API at 08:05, travel to 16:05, check out. Assert 2 events of types `check_in` then `check_out`, `method` `gps` on both, `device_id` equal to the approved `Device` id, `occurred_at` equal to the attendance's `check_in_at`/`check_out_at`, and a non-null `selfie` on the check-in. Also assert `attendance.check_out_method === 'gps'`.
  - `test_failed_check_in_writes_no_event`: a position 500 m north returns `outside_area`, and `AttendanceEvent::count()` is `0`.
  - `test_events_cannot_be_changed_or_deleted`: `DB::table('attendance_events')` update and delete throw `QueryException`.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=AttendanceEventsTest`. Expected: FAIL (table missing).

- [ ] **Step 3: Write the migration.** Create the table and the new `attendances` columns. Backfill one `check_in` event per existing attendance: method from `check_in_method`, coordinates, selfie and `occurred_at = check_in_at`. Also backfill a `check_out` event where `check_out_at` is set, with method `system` when `auto_checked_out` and `gps` otherwise, and set `check_out_method` to match. Then call `AppendOnly::protect('attendance_events')`.

- [ ] **Step 4: Write the model.** `AttendanceEvent` has `UPDATED_AT = null`, the same `updating`/`deleting` `LogicException` guards as `AuditLog`, and relations `attendance()`, `user()`, `actor()`, `device()`, `supersedes()` and `supersededBy(): HasOne`.

- [ ] **Step 5: Append events in `AttendanceService`.** `checkIn()` and `checkOut()` call `AttendanceEvent::append` inside their existing `DB::transaction`, with `device_id = $proof['device']?->id`. `checkOut()` also stores the method that `assertAtWork` returns into `check_out_method`.

- [ ] **Step 6: Run the tests.** Run: `php artisan test --filter=AttendanceEventsTest`, then `php artisan test`. Expected: all PASS.

- [ ] **Step 7: Check the backfill on real data.** Run `php artisan migrate` against a copy of the local MySQL database. Expected: `SELECT COUNT(*) FROM attendance_events WHERE type='check_in'` equals `SELECT COUNT(*) FROM attendances`.

- [ ] **Step 8: Commit.** `git commit -m "Keep every check-in and check-out as an unchangeable event"`.

---

### Task 3: Corrections add superseding entries, report shows the timeline

**Files:**
- Modify: `backend/app/Services/AttendanceService.php` (`applyCorrection`), `backend/app/Models/Attendance.php`, `backend/resources/views/admin/reports/show.blade.php`, `backend/app/Http/Controllers/Admin/ReportController.php` (eager-load `events.actor`), `backend/lang/ar.json`
- Test: `backend/tests/Feature/AttendanceEventsTest.php`

**Interfaces:**
- Consumes: `AttendanceEvent::append`, `Attendance::events()` (Task 2).
- Produces: `Attendance::currentEvent(string $type): ?AttendanceEvent`. It returns the newest event of that type that no other event supersedes.

- [ ] **Step 1: Write the failing tests.**
  - `test_correction_adds_superseding_event_and_keeps_original`: check in at 08:40 (late). The employee asks for a correction with `start_time` 08:00, an admin approves it (follow the pattern in `RequestsTest`). Assert there are 2 `check_in` events. The newer one has `method` `correction`, `supersedes_id` equal to the first one's id, `actor_id` equal to the approving admin and `reason` equal to the request's reason. `currentEvent('check_in')` is the newer one. The first event's `occurred_at` is still 08:40, and the attendance's `late_minutes` is `0`.
  - `test_report_page_shows_original_and_correction`: an admin GETs `/admin/reports/{id}`. Assert `assertSeeInOrder(['08:40', '08:00'])` and `assertSee(__('Replaced by'))`.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=AttendanceEventsTest`. Expected: the 2 new tests FAIL.

- [ ] **Step 3: Implement.** `applyCorrection()` keeps updating the summary row as today. It also appends one event per changed side: `start_time` gives a `check_in` event and `end_time` gives a `check_out` event. Each has `method: 'correction'`, `occurred_at` set to the corrected time, `actor_id: $request->reviewed_by`, `reason: $request->reason` and `supersedes_id: $attendance->currentEvent($type)?->id`. A day created by a correction has no earlier event, so `supersedes_id` is `null`.

  On the report detail page, add a "Timeline" section listing all events oldest first. Each event shows its time, type, a method pill, the actor name and the reason. A superseded event gets a `superseded` CSS class (line-through) and "Replaced by #{id}".

- [ ] **Step 4: Run the tests.** Run: `php artisan test`. Expected: all PASS, including `RequestsTest`.

- [ ] **Step 5: Commit.** `git commit -m "Corrections add new entries; report shows the full timeline"`.

---

### Task 4: Check-out outcomes: early leave and "check-out not recorded"

**Files:**
- Create: `backend/database/migrations/2026_12_20_000003_add_check_out_outcomes_to_attendances.php`
- Rename: `backend/app/Console/Commands/AutoCheckOut.php` → `MarkMissingCheckOuts.php`
- Modify: `backend/app/Services/AttendanceService.php`, `backend/app/Models/Attendance.php`, `backend/config/attendance.php`, `backend/routes/console.php`, `backend/app/Http/Resources/AttendanceResource.php`, `backend/app/Http/Controllers/Admin/ReportController.php`, `backend/app/Http/Controllers/Admin/DashboardController.php`, `backend/app/Services/MonthlySummary.php`, the report/dashboard/monthly Blade views, `backend/lang/ar.json`
- Test: `backend/tests/Feature/CheckOutOutcomesTest.php`

**Interfaces:**
- Produces: new `attendances` columns `early_leave_minutes` (unsignedSmallInteger, default 0) and `check_out_missing` (boolean, default false).
- Produces: `AttendanceService::earlyLeaveMinutes(?Shift $shift, CarbonInterface $day, CarbonInterface $checkOut): int`. It returns minutes from check-out to `$shift->endsAt($day)` when check-out is earlier, otherwise 0. There's no grace.
- Produces: `AttendanceService::markMissingCheckOut(Attendance $attendance): void`, which replaces `autoCheckOut()`.
- Produces: `Attendance::scopeOpen` becomes `check_out_at IS NULL AND check_out_missing = false`. New `scopeMissingCheckOut`.
- Produces: config key `missing_check_out_after_minutes` (120), which replaces `auto_checkout_after_minutes`. Artisan command `attendance:missing-checkouts`.
- Produces: `AttendanceResource` adds `check_out_method`, `early_leave_minutes` and `check_out_missing`.

- [ ] **Step 1: Write the failing tests.** Day shift is 08:00–16:00, set up like `AttendanceFlowTest`.
  - `test_check_out_before_shift_end_records_early_leave`: check out at 15:30 gives `early_leave_minutes` `30`. On another day, check out at 16:10 gives `0`.
  - `test_night_shift_early_leave`: shift 22:00–06:00, check in at 22:00, check out at 05:00 the next day gives `60`.
  - `test_forgotten_check_out_is_marked_missing_not_closed`: check in at 08:05, travel to 18:01 and run `attendance:missing-checkouts`. Assert `check_out_at` is null, `check_out_missing` is true, `worked_minutes` is null, and an active admin has an `AppNotification` with `data.type` `missing_check_out`.
  - `test_missing_day_does_not_block_the_next_day` (Review Focus 3): after the case above, travel to the next day at 08:00. Check-out returns code `not_checked_in`. Check-in at 08:05 is 201.
  - `test_approved_correction_clears_missing_flag` (Review Focus 5): after the missing case, approve a correction with `end_time` 16:00. Assert `check_out_missing` is false, `worked_minutes` is `475`, there's one `check_out` event with method `correction`, and the original `check_in` event is unchanged.
  - `test_report_marks_missing_and_early_leave`: an admin GETs `/admin/reports` and sees `__('Check-out not recorded')` and `__('Left early')`. `/admin/reports?missing=1` lists only the missing day.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=CheckOutOutcomesTest`. Expected: FAIL.

- [ ] **Step 3: Implement.**
  - `checkOut()` and `applyCorrection()` set `early_leave_minutes`. `applyCorrection()` also sets `check_out_missing = false` whenever it sets a check-out.
  - `markMissingCheckOut()` closes any ongoing exit at the shift end, sets `check_out_missing = true` and `next_selfie_at = null`, marks pending selfie requests `missed`, and pushes `type: missing_check_out` to every active `ROLE_ADMIN` user and to `$attendance->user->managers()`. It doesn't set `check_out_at`.
  - The command keeps the old timing rule, using the renamed config key. Update the schedule in `routes/console.php`.
  - Reports get a `missing` filter, pills "Check-out not recorded" (Arabic "انصراف غير مسجل") and "Left early N min", and export columns `Early leave (min)` and `Check-out missing`.
  - The dashboard gets a "Check-outs to review" count linking to `/admin/reports?missing=1`.
  - `MonthlySummary` rows get `early_leave_minutes` (sum) and `missing_check_outs` (count), shown in the monthly view and export.

- [ ] **Step 4: Run the tests.** Run: `php artisan test`. Expected: all PASS.

- [ ] **Step 5: Commit.** `git commit -m "Flag early leave; send forgotten check-outs to admin review instead of closing them"`.

---

### Task 5: Admin check-in / check-out on behalf

**Files:**
- Create: `backend/app/Http/Controllers/Admin/OnBehalfController.php`
- Modify: `backend/app/Services/AttendanceService.php`, `backend/routes/web.php`, `backend/resources/views/admin/employees/form.blade.php`, the report views and `ReportController` export, `backend/lang/ar.json`
- Test: `backend/tests/Feature/OnBehalfTest.php`

**Interfaces:**
- Consumes: `AttendanceEvent::append`, `currentEvent` (Tasks 2–3), `earlyLeaveMinutes`, `check_out_missing` (Task 4), `AuditLog::record(..., $reason)` (Task 1).
- Produces:
  - `AttendanceService::checkInOnBehalf(User $employee, User $admin, string $reason, ?CarbonImmutable $at = null): Attendance`
  - `AttendanceService::checkOutOnBehalf(User $employee, User $admin, string $reason, ?CarbonImmutable $at = null): Attendance`
- Produces: route `POST admin/employees/{employee}/on-behalf`, name `admin.on-behalf.store`, in the `admin.full` group. Fields: `action` (`check_in|check_out`), `reason` (required, string, at least 10 characters after trimming), `at` (nullable date, `before_or_equal:now`).

- [ ] **Step 1: Write the failing tests.**
  - `test_admin_checks_in_on_behalf_with_reason`: an admin POSTs `action=check_in` with reason `'نسي الموظف هاتفه في المنزل'`. Assert the attendance has `check_in_method` `on_behalf` and `check_in_by` equal to the admin's id. The event has `actor_id` equal to the admin and the same `reason`. The latest `AuditLog` has `action` `checked_in_on_behalf` and that `reason`.
  - `test_reason_is_required_and_whitespace_is_rejected` (Review Focus 4): reasons `''` and `'            '` both give `assertSessionHasErrors('reason')` and `Attendance::count()` is `0`.
  - `test_future_time_is_rejected`: `at` set to now +1 hour gives a session error on `at`.
  - `test_manager_cannot_record_on_behalf`: a department manager gets 403.
  - `test_on_behalf_check_out_resolves_missing_day`: with a day marked missing, POST `check_out` with `at` set to yesterday 16:00. Assert `check_out_missing` is false, `check_out_by` is the admin, `worked_minutes` is set, and `early_leave_minutes` is `0`.
  - `test_check_out_before_check_in_time_is_rejected`: `at` earlier than `check_in_at` gives a session error on `at`.
  - `test_report_shows_on_behalf_badge_with_admin_name`: `/admin/reports` shows `__('On behalf')` and the admin's name. The `export=xlsx` request returns OK.

- [ ] **Step 2: Run them and confirm they fail.** Run: `php artisan test --filter=OnBehalfTest`. Expected: FAIL (route missing).

- [ ] **Step 3: Implement the service methods.** No GPS, mock or device checks, because the admin isn't at the location.

  Check-in:
  - The day is `$at`'s date (default now).
  - Throws `already_checked_in` if a day exists, and `no_shift`/`no_location` from `scheduleOn`.
  - Calculates late minutes the usual way.
  - `check_in_lat/lng` = the location's coordinates, `check_in_method = 'on_behalf'`, `check_in_by = $admin->id`.

  Check-out:
  - Targets the employee's latest attendance that is open or has `check_out_missing`. Throws `not_checked_in` if there's none.
  - `$at` must be at or after `check_in_at`.
  - Sets `check_out_at`, worked, overtime and early-leave minutes, `check_out_missing = false`, `check_out_method = 'on_behalf'` and `check_out_by`.

  Both methods append an event (`actor_id`, `reason`, `supersedes_id` = current event of that type) and call `AuditLog::record('checked_in_on_behalf' | 'checked_out_on_behalf', $attendance, ['at' => …], "{$employee->name} · {date}", $reason)`, all in one transaction. The service also refuses a trimmed reason shorter than 10 characters, so the rule holds outside the form too.

- [ ] **Step 4: Add the controller and UI.** The controller maps `AttendanceException` to a session error on `at` (or on `action` for `already_checked_in` and `not_checked_in`). The employee edit page gets a card "Record attendance on behalf" with the action select, a `datetime-local` field and the reason textarea. Rows in the "Check-outs to review" report link to it. Report index and detail show the "On behalf · {admin name}" pill (Arabic "تسجيل بالنيابة"). The export gets a `Recorded by` column.

- [ ] **Step 5: Run the tests.** Run: `php artisan test`. Expected: all PASS.

- [ ] **Step 6: Commit.** `git commit -m "Let admins record attendance on behalf with a mandatory reason"`.

---

### Task 6: App shows the new day states

**Files:**
- Modify: `frontend/lib/models.dart` (`AttendanceDay`), `frontend/lib/screens/history_screen.dart`, `frontend/lib/i18n.dart`
- Test: `frontend/test/features_test.dart`

**Interfaces:**
- Consumes: `AttendanceResource` fields `check_out_method`, `early_leave_minutes` and `check_out_missing` (Task 4).
- Produces: `AttendanceDay.checkOutMethod` (`String?`), `earlyLeaveMinutes` (`int`, default 0) and `checkOutMissing` (`bool`, default false).

- [ ] **Step 1: Write the failing test.** `AttendanceDay.fromJson` with `{'check_out_missing': true, 'early_leave_minutes': 25, 'check_in_method': 'on_behalf', …}` gives `checkOutMissing == true`, `earlyLeaveMinutes == 25` and `checkInMethod == 'on_behalf'`. JSON without the keys gives `false`, `0` and `null`.

- [ ] **Step 2: Run it and confirm it fails.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test test/features_test.dart` from `frontend/`. Expected: FAIL (getter not defined).

- [ ] **Step 3: Implement.** Add the fields. The history list shows these pills:
  - `checkOutMissing`: red pill, key `checkOutMissing` (en "Check-out not recorded", ar "انصراف غير مسجل")
  - early leave above 0: key `leftEarly` (en "Left early {n} min", ar "انصراف مبكر {n} د"), using the existing parameter style in `i18n.dart`
  - either method `on_behalf`: key `onBehalf` (en "Recorded by admin", ar "سُجّل بالنيابة")

- [ ] **Step 4: Run the tests.** Run: `C:\Users\ONYX\dev\flutter\bin\flutter test`. Expected: all PASS.

- [ ] **Step 5: Commit.** `git commit -m "Show missing check-out, early leave and on-behalf in the app history"`.
