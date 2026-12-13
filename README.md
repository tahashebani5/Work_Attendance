# Employee attendance tracking app

| Folder | What |
|---|---|
| `backend/` | Laravel API + admin panel + MySQL database (see `backend/README.md`) |
| `frontend/` | Flutter mobile app for employees (see `frontend/README.md`) |
| `attendance-app-plan.md` | The project plan |

## Quick start

1. **Backend**: `cd backend` → `composer install` → `copy .env.example .env` → `php artisan key:generate` → set MySQL in `.env` → `php artisan migrate --seed` → `php artisan serve --host=0.0.0.0 --port=8000`, plus `php artisan schedule:work` in a second terminal.
2. **Admin panel**: http://localhost:8000/admin (`admin@example.com` / `password`). Set your real office location in *Work areas*.
3. **App**: `cd frontend` → `flutter create --org com.attendance --project-name attendance_app --platforms android,ios .` → `dart run tool/setup.dart` → `flutter pub get` → copy `.env.example` to `.env` and set `API_URL=http://<your-PC-IP>:8000/api/v1` → `flutter run`.
4. Log in on the phone with `EMP001` / `password`.
