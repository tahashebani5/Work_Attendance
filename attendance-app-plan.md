# Employee Attendance App – Project Plan

**Stack:** Laravel (API + Admin) · Flutter (Mobile) · MySQL

An attendance app where employees can only register attendance when they are **inside the work area** and **inside their shift time**. The app alerts them if they leave the area during work time, and it asks for **periodic selfies** at an interval the admin sets.

---

## 1. Main Features

### Employee App (Flutter)
- Login, bound to one phone (a new phone needs admin approval)
- **Check-in / Check-out**: allowed only inside the work area and inside the shift time (with a grace period, e.g. ±15 min)
- Selfie at check-in
- **Out-of-area alert**: if the employee leaves the area during work time, a notification tells him to go back or write the reason
- **Periodic selfies**: every 30 min / 1 h / 2 h / custom, set by the admin
- Personal history: days, hours, late arrivals, missed selfies
- Leave / permission requests (optional)

### Admin Panel (Laravel)
- Draw work areas on Google Maps (circle = center + radius, or polygon); supports multiple branches
- Shifts and schedules, assigned to employees or departments
- Selfie rules: interval, response time, who the rule applies to
- Live dashboard: who is in, late, outside the area, pending reasons
- Accept or reject employee reasons
- Reports (Excel / PDF): attendance, lateness, overtime, time outside the area

---

## 2. Architecture

```
Flutter app  ──REST API (Sanctum)──►  Laravel API  ──►  MySQL
     │                                   │
     │◄──── Firebase push (FCM) ─────────┤  Queues + Scheduler (Redis)
     │                                   │  Storage (S3 / local) for selfies
     └── OS geofencing + GPS             └── Admin panel (Filament) + Reverb (live dashboard)
```

### Laravel Packages
| Package | Use |
|---|---|
| Laravel Sanctum | API authentication |
| Filament | Admin panel |
| Queues + Scheduler (Redis) | Selfie requests, missed checks, reminders |
| Laravel Reverb | Real-time admin dashboard |
| spatie/laravel-permission | Roles (admin / manager / employee) |
| maatwebsite/excel | Report export |
| kreait/laravel-firebase | Push notifications (FCM) |

### Flutter Packages
| Package | Use |
|---|---|
| `geolocator` | GPS position + mock location detection |
| `google_maps_flutter` | Map display |
| `flutter_background_geolocation` (paid for Android release) **or** `geofence_service` / `native_geofence` (free) | Background geofencing |
| `firebase_messaging` + `flutter_local_notifications` | Notifications |
| `camera` + `google_mlkit_face_detection` | Live selfie + liveness (blink) check |
| `safe_device` | Root / jailbreak / fake GPS detection |
| `dio`, `riverpod` or `bloc`, `hive` | HTTP, state management, offline queue |

---

## 3. Database (MySQL)

| Table | Key Columns |
|---|---|
| `users` | name, role, department_id, face_reference_path |
| `devices` | user_id, device_id, platform, fcm_token, approved |
| `work_locations` | name, lat, lng, radius_m, polygon (JSON or POLYGON) |
| `shifts` | name, start_time, end_time, grace_minutes, days |
| `employee_shifts` | user_id, shift_id, work_location_id, from_date, to_date |
| `attendances` | user_id, date, check_in_at, check_out_at, in_lat, in_lng, accuracy, is_mocked, selfie_path, status (on_time / late / absent) |
| `location_pings` | user_id, lat, lng, accuracy, inside_area, recorded_at |
| `area_exits` | user_id, attendance_id, exit_at, return_at, reason, status (pending / accepted / rejected) |
| `selfie_policies` | scope (company / department / user), scope_id, interval_minutes, response_minutes, random (bool) |
| `selfie_requests` | user_id, requested_at, deadline_at, taken_at, photo_path, lat, lng, face_score, status (pending / taken / missed / failed) |
| `leave_requests` | user_id, type, from, to, reason, status |
| `audit_logs` | user_id, action, model, changes, created_at |

### Server-side area check
The **server is the final judge**. Never trust only the phone.

```sql
SELECT id FROM work_locations
WHERE ST_Distance_Sphere(POINT(lng, lat), POINT(?, ?)) <= radius_m;
```

---

## 4. How Each Part Works

### A) Check-in
1. The app gets the GPS position and checks that accuracy is under ~50 m and the location is not mocked.
2. The app checks the area locally for fast feedback, then sends position + selfie + device_id to the API.
3. Laravel checks again: correct device, inside the area, inside the shift time (uses **server time**, not phone time), then saves the record.

### B) Leaving the Area During Work
- Use **OS geofencing** (region monitoring) instead of continuous GPS to save battery.
- **On exit event:**
  1. Show a local notification right away: *"You left the work area. Go back or write the reason."*
  2. Send the event to the API, which creates an `area_exits` record.
  3. No reason and no return within X minutes (set by the admin) → send a reminder, then notify the manager.
- **On enter event:** close the exit record (`return_at`).
- **Heartbeat:** the app sends a location ping every 10–15 minutes. No ping for a long time (GPS off, phone off, app killed) → flagged.
- Tracking runs **only during the shift** and stops after check-out.

### C) Periodic Selfies
1. The Laravel Scheduler runs every minute and finds checked-in employees due for a selfie by policy.
2. It creates a `selfie_request` and sends a push: *"Take your selfie within 5 minutes."*
3. **Random times** inside the interval (not fixed times), so employees can't prepare.
4. The app opens the **front camera only** (no gallery). ML Kit checks for one real face plus a blink or head turn (liveness), and records GPS at the same moment.
5. The server compares the face with the registered photo:
   - Easy option: **AWS Rekognition `CompareFaces`**
   - Free option: self-hosted Python service with **InsightFace / face_recognition**
6. Deadline passes → status `missed` and the manager is notified.

---

## 5. Risks and Problems to Plan For

1. **iOS background limits.** iOS can kill background apps and can't open the camera by itself, so selfies always need the user to tap the notification. Geofencing works but needs heavy testing.
2. **Android background.** Requires a **foreground service** (fixed notification "Tracking during work time"). Guide users to disable battery optimization; Xiaomi, Huawei and Oppo kill apps aggressively.
3. **Weak GPS indoors.** Use a radius of at least 100–150 m, and only trigger an exit after 2–3 minutes outside, to avoid false alarms.
4. **Fake GPS.** Block mock locations, rooted or jailbroken phones and emulators; bind each account to one device; optionally verify the office **Wi-Fi BSSID**.
5. **No internet.** Queue events offline (Hive) and sync later; the server marks them as "offline submitted".
6. **Privacy and law.** Written consent, tracking **only during work hours**, secure selfie storage with automatic deletion (e.g. after 90 days), and a clear explanation in the app of what is collected. Face data is sensitive, so check local labor and data rules.

---

## 6. Development Phases

| Phase | Scope | Estimate (1 dev) |
|---|---|---|
| **1. MVP** | Auth, device binding, admin areas on map, shifts, check-in/out with geofence + selfie, basic reports | 4–6 weeks |
| **2. Tracking** | Background geofence, exit/enter events, reason form, reminders, heartbeat, live dashboard | 3–4 weeks |
| **3. Selfie System** | Policies, scheduler, push, liveness, face match, missed handling | 3–4 weeks |
| **4. Extras** | Leave requests, overtime, payroll export, multi-company (SaaS), Arabic/English (RTL) | 3+ weeks |

> Test background tracking on **real devices early** (several Android brands + iPhone). It is the hardest part.

---

## 7. Recommendations

- **Arabic + English with RTL** from day one.
- **QR kiosk backup:** a tablet at the office door shows a QR code that changes every 30 seconds; the employee scans it and takes a selfie. Works even with weak GPS.
- **Flexible admin settings:** different selfie intervals per department; exempt groups (drivers, field staff).
- **"Work outside" request:** a manager approves a client visit in advance, so no alarm fires.
- **Build as SaaS** (multi-company) if you plan to sell it.
- Study existing apps for UX ideas: **Jibble, Connecteam, Hubstaff**.

---

## 8. Similar App Ideas (Same Tech Stack)

1. **Field sales visits:** reps check in at client locations with photos and notes.
2. **Security guard patrol:** QR / NFC checkpoints on a route at set times.
3. **Construction site attendance:** many sites, supervisor approval, daily progress photos.
4. **School / university attendance:** classroom geofence + rotating QR shown by the teacher.
5. **Delivery / driver shifts:** shift start/end with route tracking.
6. **Home-care / cleaning staff:** proof of visit at the client's home with duration.
7. **Event or gym check-in:** geofence + membership QR.
