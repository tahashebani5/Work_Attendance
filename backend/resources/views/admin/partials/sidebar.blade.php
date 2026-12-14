@php
    $admin = auth()->user();
    $isAdmin = $admin->isAdmin();
    $pendingReviews = \App\Models\AreaExit::visibleTo($admin)->where('status', 'pending_review')->count();
    $pendingRequests = \App\Models\EmployeeRequest::visibleTo($admin)->where('status', 'pending')->count();
    $pendingDevices = $isAdmin ? \App\Models\Device::where('is_approved', false)->count() : 0;
    $pendingOffline = $isAdmin ? \App\Models\OfflineSubmission::pending()->count() : 0;
    // [route, active pattern, label, icon path, badge, admins only, group, quiet badge]
    $menu = [
        ['admin.dashboard', 'admin.dashboard', __('Dashboard'), 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z', 0, false, 'today', false],
        ['admin.employees.index', 'admin.employees.*', __('Employees'), 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75', $pendingDevices, false, 'setup', true],
        ['admin.requests.index', 'admin.requests.*', __('Requests'), 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11', $pendingRequests, false, 'today', true],
        ['admin.exits.index', 'admin.exits.*', __('Area exits'), 'M10 17l-5-5 5-5M5 12h11a5 5 0 0 1 5 5v2', $pendingReviews, false, 'today', false],
        ['admin.selfies.index', 'admin.selfies.*', __('Selfies'), 'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 0, false, 'today', false],
        ['admin.offline.index', 'admin.offline.*', __('Offline check-ins'), 'M1 1l22 22M16.7 11.1A10.9 10.9 0 0 1 19 12.6M5 12.6a10.9 10.9 0 0 1 5.2-2.5M10.7 5.1A16 16 0 0 1 22.6 9M1.4 9a16 16 0 0 1 4.3-2.7M8.5 16.1a6 6 0 0 1 7 0M12 20h.01', $pendingOffline, true, 'today', true],
        ['admin.reports.index', 'admin.reports.*', __('Reports'), 'M3 3v18h18M8 17v-6M13 17V7M18 17v-4', 0, false, 'records', false],
        ['admin.locations.index', 'admin.locations.*', __('Work areas'), 'M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 0, true, 'setup', false],
        ['admin.shifts.index', 'admin.shifts.*', __('Shifts'), 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2', 0, true, 'setup', false],
        ['admin.departments.index', 'admin.departments.*', __('Departments'), 'M3 21h18M5 21V7l7-4 7 4v14M9 9h1M14 9h1M9 13h1M14 13h1M9 17h1M14 17h1', 0, true, 'setup', false],
        ['admin.holidays.index', 'admin.holidays.*', __('Holidays'), 'M3 4h18v18H3zM16 2v4M8 2v4M3 10h18', 0, true, 'setup', false],
        ['admin.policies.index', 'admin.policies.*', __('Selfie rules'), 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6', 0, true, 'setup', false],
        ['admin.announcements.index', 'admin.announcements.*', __('Announcements'), 'M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1zM15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13', 0, true, 'setup', false],
        ['admin.audit.index', 'admin.audit.*', __('Activity log'), 'M12 8v4l3 3M3.05 11a9 9 0 1 1 .5 4M3 4v5h5', 0, true, 'records', false],
        ['admin.settings.edit', 'admin.settings.*', __('Settings'), 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z', 0, true, 'setup', false],
    ];
    $menu = array_filter($menu, fn ($item) => $isAdmin || ! $item[5]);
    $groups = ['today' => __('Today'), 'records' => __('Records'), 'setup' => __('Setup')];
@endphp
<nav class="side" aria-label="{{ __('Main menu') }}">
    <div class="brand">
        <div class="logo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"></path><path d="M9 10l2 2 4-4"></path></svg>
        </div>
        <div><b>{{ config('app.name') }}</b><small>{{ __('Attendance admin') }}</small></div>
    </div>
    @foreach ($groups as $group => $title)
        @php($items = array_filter($menu, fn ($item) => $item[6] === $group))
        @if ($items)
        <div class="menu">
            <span class="label">{{ $title }}</span>
            @foreach ($items as [$route, $pattern, $label, $icon, $badge, , , $quiet])
                <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'on' : '' }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"></path></svg>
                    <span>{{ $label }}</span>
                    @if ($badge > 0)<span class="count {{ $quiet ? 'soft' : '' }}">{{ $badge }}</span>@endif
                </a>
            @endforeach
        </div>
        @endif
    @endforeach
    <div class="me">
        <div class="who">
            <span class="av">{{ \Illuminate\Support\Str::of($admin->name)->explode(' ')->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('') }}</span>
            <div style="min-width:0"><b>{{ $admin->name }}</b><small>{{ $isAdmin ? ($admin->job_title ?: __('Administrator')) : __('Manager') }}</small></div>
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
