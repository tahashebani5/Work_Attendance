<?php

use App\Support\Labels;
use Illuminate\Support\Carbon;

/*
| Small helpers for the Blade views: Arabic labels and date/time formatting.
| The API sends times as ISO-8601 strings; they are shown in the app time zone (Africa/Tripoli).
*/

if (! function_exists('label')) {
    function label(string $group, ?string $code): string
    {
        return Labels::text($group, $code);
    }
}

if (! function_exists('to_local')) {
    function to_local(?string $iso): ?Carbon
    {
        if (! $iso) {
            return null;
        }

        try {
            return Carbon::parse($iso)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}

if (! function_exists('fmt_time')) {
    function fmt_time(?string $iso): string
    {
        return to_local($iso)?->format('H:i') ?? '—';
    }
}

if (! function_exists('fmt_date')) {
    /** 2026-12-17 → "الخميس 17/12/2026" (with the day name) or "17/12/2026". */
    function fmt_date(?string $value, bool $withDay = false): string
    {
        $d = to_local($value);
        if (! $d) {
            return '—';
        }

        return ($withDay ? Labels::DAYS[$d->dayOfWeekIso].' ' : '').$d->format('d/m/Y');
    }
}

if (! function_exists('fmt_datetime')) {
    function fmt_datetime(?string $iso): string
    {
        return to_local($iso)?->format('d/m/Y H:i') ?? '—';
    }
}

if (! function_exists('fmt_minutes')) {
    /** 135 → "2 س 15 د". */
    function fmt_minutes(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }
        $minutes = max(0, $minutes);
        if ($minutes < 60) {
            return $minutes.' د';
        }

        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h.' س'.($m ? ' '.$m.' د' : '');
    }
}

if (! function_exists('ago')) {
    function ago(?string $iso): string
    {
        return to_local($iso)?->locale('ar')->diffForHumans() ?? '—';
    }
}

if (! function_exists('initials')) {
    /** First letters of the first two words, for the round avatars. */
    function initials(?string $name): string
    {
        $words = preg_split('/\s+/u', trim((string) $name)) ?: [];

        return mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1);
    }
}

if (! function_exists('month_name')) {
    function month_name(string $ym): string
    {
        $months = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
        [$y, $m] = array_map('intval', explode('-', $ym));

        return ($months[$m] ?? $m).' '.$y;
    }
}

if (! function_exists('photo_url')) {
    /** Private photos are fetched by the dashboard from the API (with the admin's token) and passed on. */
    function photo_url(?string $path): ?string
    {
        return $path ? route('media.photo', ['path' => $path]) : null;
    }
}

if (! function_exists('is_admin')) {
    function is_admin(): bool
    {
        return (bool) (session('api_user')['is_admin'] ?? false);
    }
}
