# لوحة تحكم نظام الحضور — مصلحة السجل التجاري (جنزور)

Laravel 13 web app (Arabic, right-to-left) for admins and department managers.
It has **no database of its own**: every page reads and writes through the backend's admin REST API
(`{SIJIL_API_URL}/api/v1/admin`, Bearer token kept in the session). The Flutter app uses the same backend,
so both always see the same data.

## Run

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --port=8080        # the backend must be running (default http://127.0.0.1:8000)
```

Open http://localhost:8080 — `admin@example.com` / `password`.

## Code map

| File | What |
|---|---|
| `app/Services/SijilApi.php` | The API client (token, Arabic messages, errors → `ApiException`) |
| `bootstrap/app.php` | API errors: 401 → sign-in page, 422 → form errors, server down → clear page |
| `app/Http/Middleware/RequireApiSession.php` | Signed-in pages, admin-only pages, sidebar counters |
| `app/Http/Controllers/*` | One method per page / form; each calls the API |
| `app/Support/Labels.php`, `app/helpers.php` | Arabic labels for API codes, date/time formatting |
| `resources/views/` | Blade pages (`layouts/app.blade.php` = sidebar with the department logo) |
| `public/css/app.css`, `public/js/app.js` | The design (no build step) |
| `public/images/logo.png` | Commercial Registry logo |
| `public/vendor/leaflet`, `public/fonts` | Map library and IBM Plex Sans Arabic, bundled (work offline) |

Tests: `php artisan test` (the API is faked with `Http::fake`).
