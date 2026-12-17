# نظام الحضور والغياب — مصلحة السجل التجاري (جنزور)

| Folder | What |
|---|---|
| `backend/` | Laravel 13 server: database, mobile API (`/api/v1`) and admin API (`/api/v1/admin`). No web pages except the QR kiosk. |
| `dashboard/` | **Admin dashboard** — a separate Laravel web app (Arabic, RTL). Reads and changes data only through the admin API. |
| `frontend/` | Flutter app for employees (Android / iOS). Talks to `backend` through `/api/v1`. |
| `SETUP-MAC.md` | **Step-by-step guide to run and test everything on a Mac (Arabic, all commands).** |

## Quick start (Mac)

```bash
# 1. backend  → http://localhost:8000
cd backend && composer install && cp .env.example .env && php artisan key:generate
sed -i '' 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/; s/^DB_DATABASE=/# DB_DATABASE=/' .env && touch database/database.sqlite
php artisan migrate --seed && php artisan db:seed --class=DemoDataSeeder
php artisan serve --host=0.0.0.0 --port=8000          # + in another terminal: php artisan schedule:work

# 2. dashboard → http://localhost:8080  (admin@example.com / password)
cd ../dashboard && composer install && cp .env.example .env && php artisan key:generate
php artisan serve --port=8080

# 3. app (API_URL in frontend/.env, e.g. http://127.0.0.1:8000/api/v1 for the iOS simulator)
cd ../frontend && flutter create --org com.attendance --project-name attendance_app --platforms android,ios . \
  && dart run tool/setup.dart && flutter pub get && cp .env.example .env && flutter run
```

Phone login: `EMP001` / `password` (or `IT-101`…`IT-107` from the demo data).
