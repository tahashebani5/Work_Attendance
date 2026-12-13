# Notification centre — design

Date: 2026-12-13 · Size: medium (one new table, a few endpoints, one admin page, one app screen)

## Why
The bell on the employee home screen does nothing. Every server push (selfie
required, left the area, outside reminder, location lost, reason accepted/rejected)
disappears once dismissed, so employees have no record of what happened. A
notification list gives them that record and makes the app feel complete. Admin
announcements give the list content beyond system warnings.

## Goals
- Every push the server sends is also saved and listed in the app.
- Admins can send announcements to everyone or to one work area.
- Items show in the employee's language (English / Arabic).

## Non-goals
- Notifications for admins (they have the dashboard).
- Push preferences / muting per type.
- Saving the local alerts the phone raises on its own (the server already sends its own copy of the exit alert).

## Approaches considered
1. **Own `app_notifications` table, saved inside `PushNotifier::toUser`** — chosen.
   One choke point, so every current and future push is saved. Stores `type` + `data`
   so the app renders text in its own language.
2. Laravel's built-in `notifications` table + Notification classes — would mean
   rewriting all 5 send sites into classes; more ceremony for no gain here.
3. Store the final English text only — simplest, but Arabic users would see English.

## Design
**Backend**
- Table `app_notifications`: user_id, type, title, body (English fallback), data (JSON),
  announcement_id (nullable), read_at, created_at. Index (user_id, created_at).
- Table `announcements`: title, body, work_location_id (null = everyone), sent_by, created_at.
- `PushNotifier::toUser` saves one row per call, then pushes. Payload `data` gets the
  notification id.
- API: `GET /notifications` (paginated, newest first, last 30 days, includes `unread_count`),
  `POST /notifications/read-all`. `GET /me` includes `unread_notifications`.
- Admin: "Announcements" page — form (title, message, audience) and a list of past
  announcements with "read by X of Y".
- Daily cleanup: delete rows older than 90 days.
- Types: `selfie_request`, `area_exit`, `area_exit_reminder`, `signal_lost`,
  `exit_reviewed` (data.decision, data.note), `announcement`.

**Employee app**
- Bell opens a Notifications screen: grouped Today / Yesterday / Earlier, newest first,
  infinite scroll. Icon + colour per type; unread in bold.
- Opening the screen marks all as read. Bell shows an unread count badge; the existing
  red "action needed" dot logic stays.
- Tap: pending selfie → camera; open exit needing a reason → reason form; others → expand
  to show the full text (admin note / announcement body).
- Titles and bodies come from the app's translations using type + data; announcements
  show the admin's text as written.

## Left to the builder
Exact visuals (follow the existing theme and widgets), pagination size, admin page layout
(follow the existing policies/shifts pages).
