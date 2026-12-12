# Attendance backend (Laravel API + Admin panel)

Laravel 13 · MySQL · Sanctum API tokens · Firebase push (optional) · OpenStreetMap + Leaflet (free maps, no key)

## What's inside

| Part | Where |
|---|---|
| Database tables | `database/migrations` |
| Models | `app/Models` |
| Business logic (geofence, check-in rules, selfies, push) | `app/Services` |
| Mobile API (`/api/v1/...`) | `routes/api.php`, `app/Http/Controllers/Api` |
| Admin panel (`/admin`) | `routes/web.php`, `app/Http/Controllers/Admin`, `resources/views/admin` |
| Scheduled jobs (selfie requests, exit reminders, auto check-out) | `app/Console/Commands`, `routes/console.php` |
| Settings | `config/attendance.php` and `.env` |
| Tests | `tests/Feature/AttendanceFlowTest.php` |

## Setup on Windows (Laravel Herd)

Open a terminal in this `backend` folder:

```powershell
composer install
copy .env.example .env
php artisan key:generate
```

1. Create an empty MySQL database called `attendance` and put your MySQL user/password in `.env` (`DB_USERNAME`, `DB_PASSWORD`).
2. Create the tables and demo data:
   ```powershell
   php artisan migrate --seed
   ```
3. Run the server so phones on your Wi-Fi can reach it:
   ```powershell
   php artisan serve --host=0.0.0.0 --port=8000
   ```
4. In a **second** terminal, run the scheduler (selfie requests, reminders, auto check-out):
   ```powershell
   php artisan schedule:work
   ```
5. Open the admin panel: http://localhost:8000/admin
   - Admin: `admin@example.com` / `password`
   - Demo employee (for the app): `EMP001` / `password`

> Change both passwords before real use. Also open **Work areas** and move "Main office" to your real office.

Run the tests: `php artisan test`

## Admin panel look and languages

The admin panel follows the Claude Design dashboard: dark navy sidebar, KPI cards, a live map of employee positions, a live activity feed and a status filter on today's table (the dashboard refreshes itself every 30 seconds). It works in **English and Arabic (right-to-left)**: use the language button at the bottom of the sidebar or on the sign-in page. Arabic texts are in `lang/ar.json`. The name in the sidebar comes from `APP_NAME` in `.env`.

## Maps (free, no key)

The admin panel uses **Leaflet** with **OpenStreetMap** maps and **Nominatim** place search. Nothing to set up. They are free community services: fine for an admin panel, but not for heavy traffic. The "© OpenStreetMap" credit on the map is required, so keep it.

## Optional: Push notifications (Firebase)

1. Create a Firebase project → Project settings → Service accounts → **Generate new private key**.
2. Save the file as `storage/app/firebase-service-account.json` (the path is set in `FIREBASE_CREDENTIALS`).

Without it, notifications are only written to `storage/logs/laravel.log`. The app still alerts the employee by itself (it checks its own location and asks the server for pending selfies).

## How the rules work

- **Check-in** is allowed only inside the employee's work area, on a work day of their shift, from 60 min before the start until the shift end. Arriving after the grace period marks the day as **late**.
- The phone's GPS accuracy must be better than `ATTENDANCE_MAX_GPS_ACCURACY` (80 m). Fake-GPS readings are refused.
- Each account is bound to **one phone**. The first phone is approved automatically; a new phone must be approved in *Employees*.
- While checked in, the app reports its location. Leaving the area creates an **exit** → the employee is notified, then reminded after 5 min, and the exit is escalated on the dashboard after 15 min (see `.env`).
- **Selfie rules**: every N minutes (random time inside the interval by default), with M minutes to answer. Unanswered → **missed**.
- Forgotten check-outs are closed automatically 2 hours after the shift ends.
- Location pings older than 90 days are deleted daily.

## API summary (`/api/v1`)

All calls except login need `Authorization: Bearer <token>` and `X-Device-Id: <device id>`.

| Method | Path | Body |
|---|---|---|
| POST | `/auth/login` | login, password, device_uid, platform, model, fcm_token |
| POST | `/auth/logout` | |
| PUT | `/me/fcm-token` | fcm_token |
| GET | `/me` | home screen data |
| POST | `/attendance/check-in` | latitude, longitude, accuracy, is_mocked, selfie (image) |
| POST | `/attendance/check-out` | same, selfie optional |
| GET | `/attendance/history?month=2026-12` | |
| POST | `/location/ping` | latitude, longitude, accuracy, is_mocked, source, recorded_at |
| GET | `/exits` | |
| POST | `/exits/{id}/reason` | reason |
| GET | `/selfies/pending` | |
| POST | `/selfies/{id}` | photo (image), latitude, longitude, accuracy, liveness_passed |

## Production notes

- Use HTTPS, `APP_DEBUG=false`, and a real queue/cache (Redis) if you have many employees.
- Run `php artisan schedule:run` every minute (cron on Linux, Task Scheduler on Windows).
- Face matching against the employee's reference photo is not included yet. A good next step is AWS Rekognition `CompareFaces` or a self-hosted InsightFace service, saving the score in `selfie_requests.face_match_score`.
