# Deploy the attendance system on Railway

Only the **backend** (Laravel API + admin panel + MySQL) goes on Railway.
The **Flutter app** is installed on phones and just points to the Railway address.

On Railway the project has 3 parts:

| Service | What it does |
|---|---|
| **MySQL** | The database |
| **web** | The API for the app + the admin panel (has a public address) |
| **cron** | Runs the scheduler every minute: selfie requests, exit reminders, auto check-out |

---

## 1. Put the code on GitHub

Railway deploys from a GitHub repository. In PowerShell, in the project folder:

```powershell
cd "C:\Users\ONYX\Desktop\Employee attendance tracking app"
git init
git add .
git commit -m "Attendance system"
```

Create an **empty private repository** on github.com (for example `attendance-app`), then:

```powershell
git branch -M main
git remote add origin https://github.com/YOUR-USER/attendance-app.git
git push -u origin main
```

`.env`, `vendor/` and Flutter build files are not uploaded (they are in `.gitignore`).

## 2. Create the Railway project and the database

1. On railway.com: **New Project → Deploy from GitHub repo** → choose `attendance-app`.
2. Click the new service → **Settings**:
   - **Root Directory**: `/backend`
   - Rename the service to `web`.
3. In the project, click **+ Create → Database → MySQL**.

## 3. Settings of the `web` service

**Settings → Deploy → Pre-deploy command:**

```
chmod +x ./railway/init-app.sh && sh ./railway/init-app.sh
```

(This runs the database migrations on every deploy.)

**Settings → Networking → Generate Domain**: you get an address like `https://web-production-1234.up.railway.app`.

**Volume (keeps the selfie photos):** right-click the `web` service → **Attach volume** → mount path:

```
/app/storage
```

Without a volume, every new deploy deletes the photos.

**Variables** (Variables tab → Raw Editor, paste and edit):

```
APP_NAME="Attendance"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:PUT-YOUR-KEY-HERE
APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}
APP_TIMEZONE=Africa/Tripoli
DB_CONNECTION=mysql
DB_URL=${{MySQL.MYSQL_URL}}
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
LOG_CHANNEL=stderr
ADMIN_EMAIL=you@yourcompany.com
ADMIN_PASSWORD=choose-a-strong-password
RUN_SEED=true
```

To get an `APP_KEY`, run this on your computer in the `backend` folder and paste the result:

```powershell
php artisan key:generate --show
```

Click **Deploy**. When the deploy is green, **delete the `RUN_SEED` variable** (it was only needed once to create the admin account and the demo data).

## 4. The `cron` service (scheduler)

1. **+ Create → GitHub Repo** → the same `attendance-app` repository.
2. **Settings**: Root Directory `/backend`, rename it to `cron`.
3. **Settings → Deploy → Custom Start Command:**

   ```
   chmod +x ./railway/run-cron.sh && sh ./railway/run-cron.sh
   ```

4. **Variables**: copy the same variables as `web`, **without** `RUN_SEED`.
   (Tip: put them in **Project Settings → Shared Variables** once and share them with both services.)
5. No domain and no volume for this service.

## 5. Check it

- The admin panel is now the separate `dashboard/` app: deploy it as a second service with `SIJIL_API_URL=https://YOUR-DOMAIN`, then sign in there with `ADMIN_EMAIL` / `ADMIN_PASSWORD`.
- Go to **Work areas** and move "Main office" to your real office.
- `https://YOUR-DOMAIN/up` should show a green "Application up" page.

## 6. Point the phone app to Railway

In the `frontend` folder, set the address in `.env` (copy `.env.example` the first time):

```
API_URL=https://YOUR-DOMAIN/api/v1
```

Then build:

```powershell
flutter build apk --release
```

The APK is in `frontend\build\app\outputs\flutter-apk\app-release.apk`. Install it on the employees' phones.
For testing on your phone: `flutter run`. The address is packed into the app, so rebuild after changing `.env`.

## Optional: push notifications

Paste the **whole content** of the Firebase service-account JSON file into a variable on both services:

```
FIREBASE_CREDENTIALS_JSON={"type":"service_account", ... }
```

## Automatic check-in and offline mode

Both are off by default. The admin turns them on in **Settings** in the admin panel.

**Automatic check-in** (mode `auto`) needs the phone's location "all the time":

- **Google Play:** the app asks for background location (`ACCESS_BACKGROUND_LOCATION`), so you must fill in Play Console → App content → **Location permissions**. Explain that the location is used only to check the employee in when they arrive at work, only before check-in, and that no route is stored. Play also asks for a short video showing the in-app explanation screen, then the system prompt.
- **App Store:** in the review notes, say that "Always" location is used only in companies that turn on automatic check-in, only to detect arrival at the work area, and that it stops once the employee is checked in.
- After the phone restarts, or after the app is force-closed, the phone stops watching until the employee opens the app once. The reminder push before the shift (`attendance:reminders`) covers this. The employee can always use the **Check in now** button.

**Offline check-in** (setting `offline_check_in`):

- Items older than `ATTENDANCE_OFFLINE_MAX_HOURS` (default `72`) are sent to the admin review page instead of being applied.
- The time of an offline item comes from the phone's time since power-on, never from the phone clock. Changing the phone's date or time does not change the recorded time, and admins see a note when the phone clock was off.
- A modified (hacked) copy of the app could still send made-up times. On Android the satellite time of a recent GPS fix catches this. Otherwise the admin review page and the clock notes are the safety net. Turn offline mode on only where it is needed.

## Updating later

Every `git push` to `main` redeploys both services automatically.

## Costs

Railway charges by usage, and the 3 services (web, cron, MySQL) run all the time. Check your usage in the Railway dashboard.
