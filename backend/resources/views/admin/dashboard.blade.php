@extends('admin.layout')
@section('title', __('Dashboard'))

@section('content')
@php($initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join(''))

<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <span class="eyebrow">{{ __('Live attendance') }}</span>
        <h1>{{ __('Today') }} — {{ now()->translatedFormat('l, j M Y') }}</h1>
        <span class="sub" style="display:flex;align-items:center;gap:8px"><span class="live"></span>{{ __('Auto-refreshes every 30 seconds · Last update :t', ['t' => now()->format('H:i:s')]) }}</span>
    </div>
    <form method="GET" class="tools">
        <label class="fl">{{ __('Work area') }}
            <select name="area" onchange="this.form.submit()">
                <option value="">{{ __('All work areas (:n)', ['n' => $locations->count()]) }}</option>
                @foreach ($locations as $l)<option value="{{ $l->id }}" @selected($areaId === $l->id)>{{ $l->name }}</option>@endforeach
            </select>
        </label>
        <a class="b2" href="{{ request()->fullUrl() }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"></path></svg>
            {{ __('Refresh now') }}
        </a>
    </form>
</header>

<section class="kpis" aria-label="{{ __('Today in numbers') }}">
    <div class="kpi">
        <span class="k">{{ __('Present') }}</span>
        <span class="v">{{ $stats['present'] }}<small> / {{ $stats['scheduled'] }}</small></span>
        <div class="meter"><div style="width: {{ $stats['scheduled'] ? round($stats['present'] / $stats['scheduled'] * 100) : 0 }}%"></div></div>
    </div>
    <div class="kpi">
        <span class="k">{{ __('Late') }}</span>
        <span class="v" style="color:var(--orange)">{{ $stats['late'] }}</span>
        <span class="x">{{ $stats['late'] ? __('Avg. :n min late', ['n' => $stats['avg_late']]) : __('Everyone on time') }}</span>
    </div>
    <div class="kpi">
        <span class="k">{{ __('Absent') }}</span>
        <span class="v" style="color:var(--red2)">{{ $stats['absent'] }}</span>
        <span class="x">{{ __('No check-in yet') }}</span>
    </div>
    <div class="kpi {{ $stats['outside'] ? 'alarm' : '' }}">
        <span class="k">{{ __('Outside area now') }}</span>
        <span class="v" style="color:var(--red2)">{{ $stats['outside'] }}</span>
        @if ($stats['outside_long'])<span class="x" style="color:var(--red2);font-weight:600">{{ __(':n over :m min', ['n' => $stats['outside_long'], 'm' => config('attendance.exit_escalate_minutes')]) }}</span>@endif
    </div>
    <a class="kpi" href="{{ route('admin.exits.index') }}">
        <span class="k">{{ __('Reasons to review') }}</span>
        <span class="v" style="color:var(--orange)">{{ $stats['pending_reviews'] }}</span>
        <span class="go">{{ __('Review now') }} →</span>
    </a>
    <a class="kpi" href="{{ route('admin.selfies.index', ['status' => 'missed']) }}">
        <span class="k">{{ __('Missed selfies') }}</span>
        <span class="v" style="color:var(--red2)">{{ $stats['missed_selfies'] }}</span>
        <span class="go">{{ __('See selfies') }} →</span>
    </a>
    <a class="kpi" href="{{ route('admin.employees.index') }}">
        <span class="k">{{ __('Phones to approve') }}</span>
        <span class="v" style="color:var(--primary2)">{{ $stats['pending_devices'] }}</span>
        <span class="go">{{ __('Approve') }} →</span>
    </a>
    <a class="kpi" href="{{ route('admin.reports.index', ['missing' => 1, 'from' => now()->subYear()->toDateString()]) }}">
        <span class="k">{{ __('Check-outs to review') }}</span>
        <span class="v" style="color:var(--red2)">{{ $stats['missing_check_outs'] }}</span>
        <span class="go">{{ __('Review now') }} →</span>
    </a>
    @if (auth()->user()->isAdmin())
    <a class="kpi" href="{{ route('admin.offline.index') }}">
        <span class="k">{{ __('Offline items to review') }}</span>
        <span class="v" style="color:var(--orange)">{{ $stats['offline_pending'] }}</span>
        <span class="go">{{ __('Review now') }} →</span>
    </a>
    @endif
</section>

@if ($escalated->isNotEmpty())
    <div class="alertbar" role="alert">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l10 18H2zM12 10v4M12 17.5v.5"></path></svg>
        <span class="txt"><strong>{{ __('Outside too long with no reason:') }}</strong>
            {{ $escalated->map(fn ($x) => $x->user->name.' ('.__(':n min', ['n' => $x->minutesOutside()]).')')->join(', ') }}</span>
        <a class="b1 bs red" href="{{ route('admin.exits.index', ['status' => 'open']) }}">{{ __('Open area exits') }}</a>
    </div>
@endif

<div class="cols">
    <section class="card wide" style="padding:16px 18px;gap:12px">
        @if ($map)
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
                <div>
                    <h2>{{ __('Positions now · :area', ['area' => $map['area']['name']]) }}</h2>
                    <span class="sub">{{ ! empty($map['area']['polygon']) ? __(':n employees on this site', ['n' => $map['employees']]) : __('Work area radius :r m · :n employees on this site', ['r' => $map['area']['r'], 'n' => $map['employees']]) }}</span>
                </div>
                <div class="legend">
                    <span><i style="background:#16A34A"></i>{{ __('In area :n', ['n' => $map['counts']['inside'] ?? 0]) }}</span>
                    <span><i style="background:#DC2626"></i>{{ __('Outside :n', ['n' => $map['counts']['outside'] ?? 0]) }}</span>
                    <span><i style="background:#fff;box-shadow:inset 0 0 0 2px #64748B"></i>{{ __('No signal :n', ['n' => $map['counts']['nosignal'] ?? 0]) }}</span>
                </div>
            </div>
            <div id="map" class="map" role="img" aria-label="{{ __('Map of the work area with employee positions') }}"></div>
        @else
            <h2>{{ __('Positions now') }}</h2>
            <p class="muted" style="margin:0">{{ __('Add a work area to see employee positions on the map.') }} <a href="{{ route('admin.locations.create') }}">{{ __('Add work area') }}</a></p>
        @endif
    </section>

    <section class="card narrow feed" style="padding:16px 18px;gap:4px">
        <div style="display:flex;justify-content:space-between;align-items:center;padding-bottom:8px">
            <h2>{{ __('Live activity') }}</h2>
            <a href="{{ route('admin.exits.index', ['status' => 'all']) }}" style="font-size:13px;font-weight:600;text-decoration:none">{{ __('See all') }}</a>
        </div>
        @forelse ($activity as $e)
            <div class="item">
                <span class="time num">{{ $e['at']->format('H:i') }}</span>
                <span class="what"><strong>{{ $e['name'] }}</strong> {{ $e['text'] }}
                    @if ($e['pill'])<span class="pill {{ $e['pill'][0] }}" style="margin-inline-start:4px"><i></i>{{ $e['pill'][1] }}</span>@endif</span>
            </div>
        @empty
            <p class="muted" style="margin:8px 0">{{ __('Nothing has happened yet today.') }}</p>
        @endforelse
    </section>
</div>

<section class="panel">
    <div class="bar">
        <div style="display:flex;align-items:baseline;gap:10px">
            <h2>{{ __('Employees today') }}</h2>
            <span class="sub" style="font-size:13px">{{ __(':n scheduled', ['n' => $stats['scheduled']]) }}</span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            <div class="segs" role="group" aria-label="{{ __('Filter by status') }}" id="statusFilter">
                @foreach (['all' => __('All'), 'inside' => __('In area'), 'outside' => __('Outside'), 'late' => __('Late'), 'absent' => __('Absent'), 'checked_out' => __('Checked out'), 'away' => __('Leave / holiday')] as $key => $label)
                    <button type="button" data-filter="{{ $key }}" class="{{ $key === 'all' ? 'on' : '' }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}">{{ $label }} {{ $counts[$key] }}</button>
                @endforeach
            </div>
            <label class="search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5B6474" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4.3-4.3"></path></svg>
                <input type="search" id="tableSearch" aria-label="{{ __('Search employees') }}" placeholder="{{ __('Search name or code') }}">
            </label>
        </div>
    </div>
    <div class="scroll">
        <table class="t" style="min-width:980px">
            <thead><tr>
                <th scope="col" style="width:26%">{{ __('Employee') }}</th>
                <th scope="col" style="width:15%">{{ __('Shift') }}</th>
                <th scope="col" style="width:17%">{{ __('Status') }}</th>
                <th scope="col" style="width:9%">{{ __('Check-in') }}</th>
                <th scope="col" style="width:9%">{{ __('Check-out') }}</th>
                <th scope="col" class="end" style="width:12%">{{ __('Min. outside') }}</th>
                <th scope="col" class="end" style="width:12%"><span class="sr" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody id="rows">
            @forelse ($rows as $row)
                @php($a = $row['attendance'])
                @php($u = $row['user'])
                <tr data-groups="{{ implode(' ', $row['groups']) }}" data-search="{{ mb_strtolower($u->name.' '.$u->employee_code) }}">
                    <th scope="row">
                        <div class="person">
                            <span class="av {{ in_array($row['state'], ['outside', 'absent']) ? 'r' : ($row['state'] === 'signal_lost' ? 'n' : '') }}">{{ $initials($u->name) }}</span>
                            <div><b>{{ $u->name }}</b><span class="sub">{{ collect([$u->employee_code, $u->workLocation?->name, $u->tracking_exempt ? __('No exit alerts') : null])->filter()->join(' · ') }}</span></div>
                        </div>
                    </th>
                    <td>{{ $row['shift'] ? $row['shift']->name.' · '.substr($row['shift']->start_time, 0, 5).'–'.substr($row['shift']->end_time, 0, 5) : '—' }}</td>
                    <td>@include('admin.partials.status-pill', ['row' => $row])</td>
                    <td class="num">{{ $a?->check_in_at?->format('H:i') ?? '—' }}</td>
                    <td class="num muted">{{ $a?->check_out_at?->format('H:i') ?? '—' }}{{ $a?->auto_checked_out ? ' '.__('(auto)') : '' }}</td>
                    @php($outside = $a ? $a->outside_minutes + ($row['exit']?->minutesOutside() ?? 0) : null)
                    <td class="end num" style="{{ $row['state'] === 'outside' ? 'font-weight:700;color:var(--red2)' : 'color:var(--muted)' }}">
                        {{ $u->tracking_exempt ? '—' : ($row['state'] === 'signal_lost' ? '?' : ($outside ?? '—')) }}
                    </td>
                    <td class="end">@if ($a)<a class="b2 bs" href="{{ route('admin.reports.show', $a) }}">{{ __('Details') }}</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('No employees yet.') }} @if (auth()->user()->isAdmin())<a href="{{ route('admin.employees.create') }}">{{ __('Add employee') }}</a>@endif</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection

@if ($map)
    @include('admin.partials.leaflet')
    @php($mapJson = ['area' => $map['area'], 'points' => $map['points'], 'labels' => ['min' => __('min')]])
    @push('scripts')
    <script>
    (function () {
        const data = {!! json_encode($mapJson) !!};
        const a = data.area;
        const map = L.map('map', { scrollWheelZoom: false }).setView([a.lat, a.lng], 17);
        osmLayer().addTo(map);
        const style = { color: '#2563EB', weight: 2, fillOpacity: .12 };
        const circle = (a.polygon ? L.polygon(a.polygon, style) : L.circle([a.lat, a.lng], Object.assign({ radius: a.r }, style))).addTo(map);
        const bounds = circle.getBounds();
        const colors = { inside: '#16A34A', outside: '#DC2626', nosignal: '#FFFFFF' };
        data.points.forEach(p => {
            if (p.lat === null) return;
            const m = L.circleMarker([p.lat, p.lng], {
                radius: 7, weight: p.state === 'nosignal' ? 3 : 2,
                color: p.state === 'nosignal' ? '#64748B' : '#FFFFFF',
                fillColor: colors[p.state], fillOpacity: 1,
            }).addTo(map);
            const label = p.name + (p.minutes !== null ? ' · ' + p.minutes + ' ' + data.labels.min : '');
            m.bindTooltip(label, { permanent: p.state === 'outside', direction: 'top' });
            bounds.extend([p.lat, p.lng]);
        });
        map.fitBounds(bounds, { padding: [24, 24], maxZoom: 18 });
    })();
    </script>
    @endpush
@endif

@push('scripts')
<script>
(function () {
    // Status filter + search (kept in the address so the 30-second refresh keeps them).
    const rows = Array.from(document.querySelectorAll('#rows tr[data-groups]'));
    const buttons = Array.from(document.querySelectorAll('#statusFilter button'));
    const search = document.getElementById('tableSearch');
    const params = new URLSearchParams(location.hash.slice(1));
    let filter = params.get('status') || 'all';
    search.value = params.get('q') || '';

    function apply() {
        const q = search.value.trim().toLowerCase();
        rows.forEach(r => {
            const okGroup = filter === 'all' || r.dataset.groups.split(' ').includes(filter);
            const okSearch = !q || r.dataset.search.includes(q);
            r.style.display = okGroup && okSearch ? '' : 'none';
        });
        buttons.forEach(b => {
            const on = b.dataset.filter === filter;
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        history.replaceState(null, '', '#' + new URLSearchParams({ status: filter, q: search.value }).toString());
    }

    buttons.forEach(b => b.addEventListener('click', () => { filter = b.dataset.filter; apply(); }));
    search.addEventListener('input', apply);
    apply();

    setTimeout(() => location.reload(), 30000);
})();
</script>
@endpush
