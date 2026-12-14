@extends('admin.layout')
@section('title', __('Dashboard'))

@push('head')
<style>
.day{padding:18px 24px;gap:22px}
.day .head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:8px 24px}
.kpis .kpi .v{font-size:30px;align-self:flex-start}
.key{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:8px 20px;font-size:13px;color:var(--muted)}
.key li{display:flex;align-items:center;gap:8px}
.sw{width:10px;height:10px;border-radius:2px;display:inline-block}
.sw.ok{background:var(--primary)}.sw.late{background:var(--amber)}
.ribbon{position:relative;height:96px;margin-top:4px;direction:ltr}
[dir=rtl] .ribbon{direction:rtl}
.ribbon .band{position:absolute;top:0;bottom:22px;background:#EEF4F0;border-radius:6px}
.ribbon .grace{position:absolute;top:0;bottom:22px;background:repeating-linear-gradient(135deg,#D7E8DF 0 4px,#EEF4F0 4px 8px)}
.ribbon .band-label{position:absolute;top:6px;margin-inline-start:8px;font-size:12.5px;color:#3D5A50;white-space:nowrap}
.ribbon .axis{position:absolute;inset-inline:0;bottom:22px;height:1px;background:var(--input)}
.ribbon .tick{position:absolute;bottom:22px;width:3px;margin-inline-start:-1px;border-radius:2px 2px 0 0}
.ribbon .tick.ok{background:var(--primary)}.ribbon .tick.late{background:var(--amber)}
.ribbon .now{position:absolute;top:-6px;bottom:16px;width:2px;background:var(--text)}
.ribbon .now span{position:absolute;top:-2px;inset-inline-start:8px;font-size:12.5px;font-weight:600;white-space:nowrap;background:#fff;padding:0 4px}
.ribbon .hours{position:absolute;inset-inline:0;bottom:0;height:18px;font-size:12px;color:var(--muted)}
.ribbon .hours span{position:absolute;transform:translateX(-50%)}
[dir=rtl] .ribbon .hours span{transform:translateX(50%)}
.decide ul{list-style:none;margin:0;padding:0}
.decide li a,.decide li .idle{display:flex;align-items:center;gap:12px;min-height:46px;border-bottom:1px solid var(--line2);text-decoration:none;color:var(--text);font-size:14px}
.decide li:last-child a,.decide li:last-child .idle{border-bottom:0}
.decide li a:hover .l{text-decoration:underline}
.decide .cnt{min-width:30px;font-size:20px;font-weight:700}
.decide .cnt.r{color:var(--red)}.decide .cnt.o{color:#B45309}.decide .cnt.g{color:var(--primary)}
.decide .idle{color:var(--muted)}.decide .idle .cnt{color:#8A958F}
.decide .l{flex-grow:1}.decide .go{font-size:13px;font-weight:600;color:var(--primary)}
.decide .urgent{display:flex;align-items:flex-start;gap:12px;padding:12px;border-radius:10px;background:#FDECEA;color:#7A1A10;text-decoration:none;font-size:14px;line-height:1.45}
.decide .urgent:hover{background:#FBE0DC;color:#7A1A10}
</style>
@endpush

@section('content')

@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('');
    $isAdmin = auth()->user()->isAdmin();
    // [count, label, link, action, tone]: tone colours the number.
    $decisions = array_values(array_filter([
        [$stats['pending_reviews'], __('Reasons to review'), route('admin.exits.index'), __('Review'), 'r'],
        [$stats['missing_check_outs'], __('Check-outs to review'), route('admin.reports.index', ['missing' => 1, 'from' => now()->subYear()->toDateString()]), __('Review'), 'r'],
        $isAdmin ? [$stats['offline_pending'], __('Offline items to review'), route('admin.offline.index'), __('Review'), 'o'] : null,
        [$stats['pending_requests'], __('Requests to answer'), route('admin.requests.index'), __('Answer'), 'o'],
        $isAdmin ? [$stats['pending_devices'], __('Phones to approve'), route('admin.employees.index'), __('Approve'), 'g'] : null,
        [$stats['missed_selfies'], __('Missed selfies'), route('admin.selfies.index', ['status' => 'missed']), __('See selfies'), 'r'],
    ]));
    $onTime = max(0, $stats['present'] - $stats['late']);
@endphp

<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ now()->translatedFormat('l, j F') }}</h1>
        <span class="sub" style="display:flex;align-items:center;gap:8px;font-size:14px"><span class="live"></span>{{ __('Updated :t, refreshes every 30 seconds', ['t' => now()->format('H:i')]) }}</span>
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
        <span class="k">{{ __('Here today') }}</span>
        <span class="v num" dir="ltr">{{ $stats['present'] }}<small> / {{ $stats['scheduled'] }}</small></span>
        <div class="meter"><div style="width: {{ $stats['scheduled'] ? round($stats['present'] / $stats['scheduled'] * 100) : 0 }}%"></div></div>
    </div>
    <div class="kpi">
        <span class="k">{{ __('On time') }}</span>
        <span class="v num" style="color:var(--primary)">{{ $onTime }}</span>
    </div>
    <div class="kpi">
        <span class="k">{{ __('Late') }}</span>
        <span class="v num" style="color:#B45309">{{ $stats['late'] }}</span>
        <span class="x">{{ $stats['late'] ? __('Avg. :n min late', ['n' => $stats['avg_late']]) : __('Everyone on time') }}</span>
    </div>
    <div class="kpi">
        <span class="k">{{ __('Not checked in') }}</span>
        <span class="v num" style="color:var(--red2)">{{ $stats['absent'] }}</span>
    </div>
    <div class="kpi {{ $stats['outside'] ? 'alarm' : '' }}">
        <span class="k">{{ __('Outside area now') }}</span>
        <span class="v num" style="color:var(--red2)">{{ $stats['outside'] }}</span>
        @if ($stats['outside_long'])<span class="x" style="color:var(--red2);font-weight:600">{{ __(':n over :m min', ['n' => $stats['outside_long'], 'm' => config('attendance.exit_escalate_minutes')]) }}</span>@endif
    </div>
    <div class="kpi">
        <span class="k">{{ __('On leave or holiday') }}</span>
        <span class="v num" style="color:#2F4A5E">{{ $counts['away'] }}</span>
    </div>
</section>

<section class="card day" aria-labelledby="dayTitle">
    <div class="head">
        <h2 id="dayTitle">{{ __('Today\'s arrivals') }}</h2>
        <ul class="key">
            <li><i class="sw ok" aria-hidden="true"></i>{{ __('On time') }}</li>
            <li><i class="sw late" aria-hidden="true"></i>{{ __('Late') }}</li>
        </ul>
    </div>
    <div class="ribbon" role="img" aria-label="{{ __('Check-in times today: :a on time, :b late', ['a' => $onTime, 'b' => $stats['late']]) }}">
        @if ($timeline['shift'])
            <div class="band" style="inset-inline-start:{{ $timeline['shift']['left'] }}%;width:{{ $timeline['shift']['width'] }}%"></div>
            <div class="grace" style="inset-inline-start:{{ $timeline['shift']['left'] }}%;width:{{ $timeline['shift']['grace'] }}%"></div>
            <span class="band-label" style="inset-inline-start:{{ $timeline['shift']['left'] }}%">{{ $timeline['shift']['label'] }}</span>
        @endif
        <div class="axis"></div>
        @foreach ($timeline['ticks'] as $t)
            <span class="tick {{ $t['late'] ? 'late' : 'ok' }}" title="{{ $t['title'] }}" style="inset-inline-start:{{ $t['left'] }}%;height:{{ $t['height'] }}px"></span>
        @endforeach
        @if ($timeline['now'])
            <div class="now" style="inset-inline-start:{{ $timeline['now']['left'] }}%"><span>{{ $timeline['now']['label'] }}</span></div>
        @endif
        <div class="hours num">
            @foreach ($timeline['hours'] as $h)<span style="inset-inline-start:{{ $h['left'] }}%">{{ $h['label'] }}</span>@endforeach
        </div>
    </div>
</section>

<div class="cols">
    <section class="card wide" style="padding:18px 20px;gap:12px">
        @if ($map)
            <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px 16px;flex-wrap:wrap">
                <div>
                    <h2>{{ __('Where people are now') }}</h2>
                    <span class="sub">{{ ! empty($map['area']['polygon']) ? __(':n employees on this site', ['n' => $map['employees']]) : __('Work area radius :r m · :n employees on this site', ['r' => $map['area']['r'], 'n' => $map['employees']]) }}</span>
                </div>
                <div class="legend">
                    <span><i style="background:#0B6B5C"></i>{{ __('In area :n', ['n' => $map['counts']['inside'] ?? 0]) }}</span>
                    <span><i style="background:#B42318"></i>{{ __('Outside :n', ['n' => $map['counts']['outside'] ?? 0]) }}</span>
                    <span><i style="background:#fff;box-shadow:inset 0 0 0 2px #6B7772"></i>{{ __('No signal :n', ['n' => $map['counts']['nosignal'] ?? 0]) }}</span>
                </div>
            </div>
            <div id="map" class="map" role="img" aria-label="{{ __('Map of the work area with employee positions') }}"></div>
        @else
            <h2>{{ __('Where people are now') }}</h2>
            <p class="muted" style="margin:0">{{ __('Add a work area to see employee positions on the map.') }} <a href="{{ route('admin.locations.create') }}">{{ __('Add work area') }}</a></p>
        @endif
    </section>

    <div class="narrow" style="display:flex;flex-direction:column;gap:20px">
        <section class="card decide" style="padding:18px 20px 8px;gap:8px" aria-labelledby="decideTitle">
            <h2 id="decideTitle">{{ __('Needs your decision') }}</h2>
            @foreach ($escalated as $x)
                <a class="urgent" href="{{ route('admin.exits.index', ['status' => 'open']) }}">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#B42318" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l10 18H2zM12 10v4M12 17.5v.5"></path></svg>
                    <span>{!! __(':name has been outside the area for :n min and gave no reason', ['name' => '<b>'.e($x->user->name).'</b>', 'n' => $x->minutesOutside()]) !!}</span>
                </a>
            @endforeach
            <ul>
                @foreach ($decisions as [$n, $label, $link, $action, $tone])
                    <li>
                        @if ($n > 0)
                            <a href="{{ $link }}"><span class="cnt num {{ $tone }}">{{ $n }}</span><span class="l">{{ $label }}</span><span class="go">{{ $action }}</span></a>
                        @else
                            <div class="idle"><span class="cnt num">0</span><span class="l">{{ $label }}</span></div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card feed" style="padding:18px 20px;gap:4px">
            <div style="display:flex;justify-content:space-between;align-items:baseline;padding-bottom:8px">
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
        const style = { color: '#0B6B5C', weight: 2, fillOpacity: .10 };
        const circle = (a.polygon ? L.polygon(a.polygon, style) : L.circle([a.lat, a.lng], Object.assign({ radius: a.r }, style))).addTo(map);
        const bounds = circle.getBounds();
        const colors = { inside: '#0B6B5C', outside: '#B42318', nosignal: '#FFFFFF' };
        data.points.forEach(p => {
            if (p.lat === null) return;
            const m = L.circleMarker([p.lat, p.lng], {
                radius: 7, weight: p.state === 'nosignal' ? 3 : 2,
                color: p.state === 'nosignal' ? '#6B7772' : '#FFFFFF',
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
