<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin API messages follow the Accept-Language header (the dashboard sends "ar"). */
class SetApiLocale
{
    public const LANGUAGES = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->getPreferredLanguage(self::LANGUAGES) ?? 'ar';

        app()->setLocale($lang);
        \Illuminate\Support\Carbon::setLocale($lang);

        return $next($request);
    }
}
