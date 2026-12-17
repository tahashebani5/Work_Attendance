<?php

namespace App\Http\Middleware;

use App\Services\SijilApi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages behind the sign-in: needs the API token in the session.
 * Shares the signed-in user and the sidebar counters with every view.
 */
class RequireApiSession
{
    public function __construct(private SijilApi $api) {}

    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        if (! $request->session()->has('api_token')) {
            return redirect()->guest(route('login'));
        }

        $me = $request->session()->get('api_user', []);

        // Admin-only pages: department managers get a clear message instead of an API error.
        if ($level === 'admin' && ! ($me['is_admin'] ?? false)) {
            abort(403, 'هذه الصفحة للمسؤولين فقط.');
        }

        View::share('me', $me);
        View::share('badges', $request->session()->get('api_badges', []));

        // Counters of things waiting for the admin, refreshed at most once a minute.
        // A form was sent (approve, review…): the counters change, so read them again on the next page.
        if (! $request->isMethod('get')) {
            $request->session()->forget('api_badges');

            return $next($request);
        }

        $badges = $request->session()->get('api_badges');
        if (! $badges || ($badges['at'] ?? 0) < time() - 60) {
            $badges = ['at' => time()] + $this->api->get('badges');
            $request->session()->put('api_badges', $badges);
        }

        View::share('badges', $badges);

        return $next($request);
    }
}
