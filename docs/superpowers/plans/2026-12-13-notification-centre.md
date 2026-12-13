# Notification Centre Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Save every server push as a notification, list them behind the home-screen bell, and let admins send announcements.

**Architecture:** `PushNotifier::toUser` becomes the single place that both saves an `AppNotification` row and pushes. The API serves the list; the app renders text per `type` + `data` in its own language. Admin announcements reuse `toUser` for each recipient.

**Tech Stack:** Laravel 12 (PHP 8.4, PHPUnit, sqlite in tests), Blade admin, Flutter (provider, dio).

**Spec:** `docs/superpowers/specs/2026-12-13-notification-centre-design.md`

## Global Constraints
- List shows the last 30 days; rows older than 90 days are deleted.
- Types: `selfie_request`, `area_exit`, `area_exit_reminder`, `signal_lost`, `exit_reviewed`, `announcement`.
- Every user-facing string exists in English and Arabic (app: `i18n.dart`; admin: `lang/ar.json`).
- Run backend tests with `php vendor/bin/phpunit` (`php artisan test` fails: no `tests/Unit` folder).

## Review Focus
- Employee with no approved device / no FCM token → notification still saved (test in Task 1).
- Announcement to one area must not reach other areas or inactive employees (test in Task 3).
- Tapping an old selfie/exit notification whose request is no longer pending → expands, does not open the camera (Task 4 logic: compare ids with `profile`).
- Notifications of another employee never listed (test in Task 2).
- Unknown future `type` → app falls back to server title/body (Flutter unit test in Task 4).

---

### Task 1: Table, model, saving in PushNotifier

**Files:**
- Create: `backend/database/migrations/2026_12_13_000001_create_announcements_and_app_notifications_tables.php`
- Create: `backend/app/Models/AppNotification.php`, `backend/app/Models/Announcement.php`
- Modify: `backend/app/Services/PushNotifier.php`, `backend/app/Models/User.php` (`appNotifications(): HasMany`)
- Modify send sites so `data` carries what the app needs: `SelfieService` (`minutes`), `CheckAreaExits` (reminder → type `area_exit_reminder`), `AreaExitController::review` (`decision`, `note`, `exit_time` H:i)
- Modify: `backend/routes/console.php` (schedule `model:prune` daily for `AppNotification`)
- Test: `backend/tests/Feature/NotificationCentreTest.php`

**Interfaces — Produces:**
- `announcements`: id, title(191), body(text), work_location_id nullable FK nullOnDelete, sent_by FK users nullOnDelete, timestamps.
- `app_notifications`: id, user_id FK cascade, type(40), title(191), body(text), data json nullable, announcement_id nullable FK cascade, read_at nullable, timestamps; index (user_id, created_at).
- `AppNotification` uses `MassPrunable`, `prunable()` = created_at < now()-90 days; casts data array, read_at datetime.
- `PushNotifier::toUser(User $user, string $title, string $body, array $data = []): AppNotification` — saves row (`type` = `$data['type'] ?? 'info'`, `data` = rest, `announcement_id` from data), then pushes with `notification_id` added to data.

- [ ] Test `test_every_push_is_saved_even_without_a_device`: toUser(employee without device, 'T','B',['type'=>'signal_lost']) → 1 row, type `signal_lost`, read_at null.
- [ ] Test `test_exit_review_saves_decision_and_note`: admin POST review rejected with note "Too long" → row type `exit_reviewed`, data.decision `rejected`, data.note `Too long`.
- [ ] Test `test_old_notifications_are_pruned`: row 91 days old + 1 fresh, `artisan model:prune --model=App\Models\AppNotification` → 1 left.
- [ ] Run, see fail; implement; run, see pass.

### Task 2: Employee API

**Files:** `backend/app/Http/Controllers/Api/NotificationController.php`, `backend/app/Http/Resources/AppNotificationResource.php`, `backend/routes/api.php`, `ProfileController::me` (adds `unread_notifications`).

**Produces:**
- `GET /api/v1/notifications?page=N` → `{data:[{id,type,title,body,data,read,created_at}], meta:{current_page,last_page}, unread_count}`; 20 per page; own rows only; last 30 days; newest first.
- `POST /api/v1/notifications/read-all` → `{unread_count:0}`.

- [ ] Test `test_list_shows_only_own_recent_notifications`: own fresh, own 31 days old, other user's → 1 item, unread_count 1.
- [ ] Test `test_read_all_clears_unread_count`: after POST, `/me` → `unread_notifications` 0.
- [ ] Fail → implement → pass.

### Task 3: Admin announcements page

**Files:** `backend/app/Http/Controllers/Admin/AnnouncementController.php` (index, store), `resources/views/admin/announcements/index.blade.php` (list + form, same layout as policies page), sidebar entry, `routes/web.php`, `lang/ar.json`.

**Produces:** routes `admin.announcements.index` (GET), `admin.announcements.store` (POST: title required max 191, body required max 2000, work_location_id nullable exists). Recipients: active employees, filtered by area if set. Each gets `toUser(..., ['type'=>'announcement','announcement_id'=>id])`. List shows audience, date, "read by X of Y".

- [ ] Test `test_announcement_reaches_only_active_employees_of_that_area`: 3 employees (area A, area B, area A inactive) → only first gets a row.
- [ ] Test `test_announcements_page_shows_read_count`: GET index as admin → 200, sees title.
- [ ] Fail → implement → pass.

### Task 4: Flutter notifications screen

**Files:**
- Modify: `frontend/lib/models.dart` (`AppNotification`, `Profile.unreadNotifications`)
- Create: `frontend/lib/notification_text.dart` — `({String title, String body}) notificationText(AppNotification n)`
- Create: `frontend/lib/screens/notifications_screen.dart`
- Modify: `state/app_state.dart` (`Future<NotificationPage> notifications(int page)`, `Future<void> markNotificationsRead()`), `screens/home_screen.dart` (bell tappable + count badge), `services/push.dart` (`onReceived` callback, payloads `exit` for reminder, `notifications` for review/announcement), `main.dart` (open screen for `notifications` payload), `i18n.dart` (en + ar keys).
- Test: `frontend/test/notification_text_test.dart`

Behaviour: grouped Today / Yesterday / Earlier; unread bold; opening screen marks all read; infinite scroll; tap → selfie camera if `data.selfie_request_id == profile.pendingSelfie.id`, reason form if `data.area_exit_id == profile.openExit.id`, else expand full text.

- [ ] Test: `signal_lost` maps to translated title; `announcement` returns server title/body; unknown type returns server title/body; `exit_reviewed` with empty note uses "Exit at {t}" body.
- [ ] `flutter test` and `flutter analyze` pass.
