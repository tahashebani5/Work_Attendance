<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin panel language: English or Arabic (right-to-left), remembered in the session. */
class SetLocale
{
    public const LANGUAGES = ['en', 'ar'];

    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->session()->get('lang');

        if (! in_array($lang, self::LANGUAGES, true)) {
            $lang = $request->getPreferredLanguage(self::LANGUAGES) ?? 'en';
        }

        app()->setLocale($lang);
        \Illuminate\Support\Carbon::setLocale($lang);

        return $next($request);
    }
}
