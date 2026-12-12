@php
    $pendingReviews = \App\Models\AreaExit::where('status', 'pending_review')->count();
    $pendingDevices = \App\Models\Device::where('is_approved', false)->count();
    $menu = [
        ['admin.dashboard', 'admin.dashboard', __('Dashboard'), 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z', 0],
        ['admin.employees.index', 'admin.employees.*', __('Employees'), 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75', $pendingDevices],
        ['admin.locations.index', 'admin.locations.*', __('Work areas'), 'M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 0],
        ['admin.shifts.index', 'admin.shifts.*', __('Shifts'), 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2', 0],
        ['admin.policies.index', 'admin.policies.*', __('Selfie rules'), 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6', 0],
        ['admin.exits.index', 'admin.exits.*', __('Area exits'), 'M10 17l-5-5 5-5M5 12h11a5 5 0 0 1 5 5v2', $pendingReviews],
        ['admin.selfies.index', 'admin.selfies.*', __('Selfies'), 'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 0],
        ['admin.reports.index', 'admin.reports.*', __('Reports'), 'M3 3v18h18M8 17v-6M13 17V7M18 17v-4', 0],
    ];
    $admin = auth()->user();
@endphp
<nav class="side" aria-label="{{ __('Main menu') }}">
    <div class="brand">
        <div class="logo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"></path><path d="M9 10l2 2 4-4"></path></svg>
        </div>
        <div><b>{{ config('app.name') }}</b><small>{{ __('Attendance admin') }}</small></div>
    </div>
    <div class="menu">
        <span class="label">{{ __('Menu') }}</span>
        @foreach ($menu as [$route, $pattern, $label, $icon, $badge])
            <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'on' : '' }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"></path></svg>
                <span>{{ $label }}</span>
                @if ($badge > 0)<span class="count">{{ $badge }}</span>@endif
            </a>
        @endforeach
    </div>
    <div class="me">
        <div class="who">
            <span class="av">{{ \Illuminate\Support\Str::of($admin->name)->explode(' ')->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('') }}</span>
            <div style="min-width:0"><b>{{ $admin->name }}</b><small>{{ $admin->job_title ?: __('Administrator') }}</small></div>
        </div>
        <div class="row">
            <a class="lang" href="{{ route('admin.lang', app()->getLocale() === 'ar' ? 'en' : 'ar') }}" lang="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}">{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</a>
            <form method="POST" action="{{ route('admin.logout') }}" style="flex:1;display:flex">
                @csrf
                <button type="submit">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"></path></svg>
                    {{ __('Log out') }}
                </button>
            </form>
        </div>
    </div>
</nav>
