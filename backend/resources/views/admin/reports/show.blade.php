@extends('admin.layout')
@section('title', __('Day details'))

@section('content')
@php($a = $attendance)
@php($taken = $a->selfieRequests->where('status', 'taken'))
@php($missed = $a->selfieRequests->where('status', 'missed'))
@php($mapArea = $a->workLocation ? ['lat' => $a->workLocation->latitude, 'lng' => $a->workLocation->longitude, 'r' => $a->workLocation->radius_meters] : null)
@php($mapPings = $a->pings->sortBy('recorded_at')->values()->map(fn ($p) => ['lat' => $p->latitude, 'lng' => $p->longitude, 'in' => $p->is_inside, 't' => $p->recorded_at->format('H:i'), 'edge' => in_array($p->source, ['check_in'])]))

<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <nav class="crumb" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('admin.reports.index', ['user_id' => $a->user_id]) }}">{{ __('Reports') }}</a> / {{ $a->user->name }}</nav>
        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <h1>{{ $a->work_date->translatedFormat('l, j M Y') }}</h1>
            @if ($a->status === 'late')<span class="pill o"><i></i>{{ __('Late :n m', ['n' => $a->late_minutes]) }}</span>@else<span class="pill g"><i></i>{{ __('On time') }}</span>@endif
        </div>
        <span class="sub" style="font-size:13px">{{ collect([$a->user->name, $a->user->employee_code, $a->workLocation?->name, $a->shift ? $a->shift->name.' '.substr($a->shift->start_time, 0, 5).'–'.substr($a->shift->end_time, 0, 5) : null])->filter()->join(' · ') }}</span>
    </div>
    <div class="tools">
        @if ($previous)<a class="b2" href="{{ route('admin.reports.show', $previous) }}">{{ app()->getLocale() === 'ar' ? '→' : '←' }} {{ __('Previous day') }}</a>@endif
        @if ($next)<a class="b2" href="{{ route('admin.reports.show', $next) }}">{{ __('Next day') }} {{ app()->getLocale() === 'ar' ? '←' : '→' }}</a>@endif
    </div>
</header>

<section class="kpis" aria-label="{{ __('Day summary') }}">
    <div class="kpi"><span class="k">{{ __('Check-in') }}</span><span class="v num">{{ $a->check_in_at->format('H:i') }}</span>
        <span class="x" style="{{ $a->late_minutes ? 'color:var(--orange);font-weight:600' : '' }}">{{ $a->late_minutes ? __(':n min late', ['n' => $a->late_minutes]) : __('On time') }}</span>
        @if ($a->checkInBy)<span class="x">{{ __('On behalf') }} · {{ $a->checkInBy->name }}</span>@endif</div>
    <div class="kpi"><span class="k">{{ __('Check-out') }}</span><span class="v num">{{ $a->check_out_at?->format('H:i') ?? '—' }}</span>
        <span class="x" @if ($a->check_out_missing) style="color:var(--red2);font-weight:600" @endif>{{ match (true) {
            $a->check_out_missing => __('Check-out not recorded'),
            $a->checkOutBy !== null => __('On behalf').' · '.$a->checkOutBy->name,
            $a->auto_checked_out => __('Closed automatically'),
            $a->check_out_at !== null => $a->early_leave_minutes ? __('Left early').' '.__(':n min', ['n' => $a->early_leave_minutes]) : __('Inside the area'),
            default => __('Still checked in'),
        } }}</span></div>
    <div class="kpi"><span class="k">{{ __('Hours worked') }}</span><span class="v">@if ($a->worked_minutes === null && $a->check_out_missing)—@else{{ number_format(($a->worked_minutes ?? $a->check_in_at->diffInMinutes(now())) / 60, 1) }}<small> {{ __('h') }}</small>@endif</span></div>
    <div class="kpi"><span class="k">{{ __('Minutes outside') }}</span><span class="v">{{ $a->outside_minutes }}</span>
        <span class="x">{{ __(':n exits', ['n' => $a->areaExits->count()]) }}</span></div>
    <div class="kpi"><span class="k">{{ __('Selfies') }}</span><span class="v">{{ $taken->count() }}<small> / {{ $a->selfieRequests->count() }}</small></span>
        @if ($missed->isNotEmpty())<span class="x" style="color:var(--red2);font-weight:600">{{ __(':n missed', ['n' => $missed->count()]) }}</span>@endif</div>
</section>

<div class="cols">
    <section class="card narrow">
        <h2>{{ __('Selfies') }}</h2>
        <div class="gallery" style="grid-template-columns:repeat(auto-fill,minmax(130px,1fr))">
            @foreach ([__('Check-in') => [$a->check_in_selfie, $a->check_in_at, $a->check_in_face_score, $a->check_in_photo_kind], __('Check-out') => [$a->check_out_selfie, $a->check_out_at, null, $a->check_out_photo_kind]] as $label => [$path, $time, $score, $kind])
                @if ($path)
                    <figure class="shot" style="margin:0">
                        <a href="{{ route('admin.photo', ['path' => $path]) }}" target="_blank"><img src="{{ route('admin.photo', ['path' => $path]) }}" alt="{{ $label }}" style="aspect-ratio:3/4"></a>
                        <figcaption class="meta"><b>{{ $label }} · {{ $time?->format('H:i') }}</b>
                            <div class="tags">@if ($kind === 'office')<span class="pill bl"><i></i>{{ __('Office photo') }}</span>@else @include('admin.partials.face-pill', ['score' => $score]) @endif
                                @if ($label === __('Check-in') && $a->check_in_method !== 'gps')<span class="pill bl"><i></i>{{ ['qr' => __('QR kiosk'), 'field_work' => __('Field work'), 'correction' => __('Corrected')][$a->check_in_method] ?? $a->check_in_method }}</span>@endif</div></figcaption>
                    </figure>
                @endif
            @endforeach
            @foreach ($a->selfieRequests->sortBy('requested_at') as $s)
                <figure class="shot" style="margin:0">
                    @if ($s->photo_path)
                        <a href="{{ route('admin.photo', ['path' => $s->photo_path]) }}" target="_blank"><img src="{{ route('admin.photo', ['path' => $s->photo_path]) }}" alt="{{ __('Selfie') }}" style="aspect-ratio:3/4"></a>
                    @else
                        <div class="none" style="aspect-ratio:3/4">{{ $s->status === 'missed' ? __('Missed') : __('Waiting…') }}</div>
                    @endif
                    <figcaption class="meta"><b>{{ $s->requested_at->format('H:i') }}</b>
                        <div class="tags">
                            @if ($s->status === 'taken')
                                @if ($s->inside_area)<span class="pill g"><i></i>{{ __('In area') }}</span>@else<span class="pill r"><i></i>{{ __('Outside area') }}</span>@endif
                                @if ($s->liveness_passed)<span class="pill bl"><i></i>{{ __('Live') }}</span>@endif
                                @include('admin.partials.face-pill', ['score' => $s->face_match_score])
                            @endif
                        </div>
                    </figcaption>
                </figure>
            @endforeach
        </div>
    </section>

    <section class="card wide">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <h2>{{ __('Location trail') }}</h2>
            <div class="legend">
                <span><i style="background:#0B6B5C"></i>{{ __('Inside area') }}</span>
                <span><i style="background:#B42318"></i>{{ __('Outside area') }}</span>
                <span><i style="background:#15211E"></i>{{ __('Check-in') }}</span>
            </div>
        </div>
        @if ($mapArea && $mapPings->isNotEmpty())
            <div id="map" class="map" style="height:380px" role="img" aria-label="{{ __('Map of the day\'s location points') }}"></div>
        @else
            <p class="muted" style="margin:0">{{ __('No location reports for this day.') }}</p>
        @endif
    </section>
</div>

<section class="panel">
    <div class="bar"><h2>{{ __('Timeline') }}</h2></div>
    <div class="scroll">
        <table class="t">
            <thead><tr><th>#</th><th>{{ __('Time') }}</th><th>{{ __('Type') }}</th><th>{{ __('How') }}</th><th>{{ __('By') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Recorded at') }}</th></tr></thead>
            <tbody>
            @forelse ($a->events->sortBy('id') as $e)
                <tr @class(['superseded' => $e->supersededBy]) @if ($e->supersededBy) style="text-decoration:line-through;color:var(--muted)" @endif>
                    <td class="num">#{{ $e->id }}</td>
                    <td class="num">{{ $e->occurred_at->format('H:i') }}</td>
                    <td>{{ $e->type === 'check_in' ? __('Check-in') : __('Check-out') }}</td>
                    <td><span class="pill bl"><i></i>{{ \App\Support\AttendanceLabels::method($e->method) }}</span></td>
                    <td>{{ $e->actor?->name ?? $a->user->name }}</td>
                    <td>{{ $e->reason ?? '—' }}</td>
                    <td class="num">{{ $e->created_at?->format('Y-m-d H:i') }}
                        @if ($e->supersededBy)<span style="text-decoration:none;display:inline-block;margin-inline-start:6px">{{ __('Replaced by') }} #{{ $e->supersededBy->id }}</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('No events recorded.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="bar"><h2>{{ __('Exits from the area') }}</h2></div>
    <div class="scroll">
        <table class="t">
            <thead><tr><th>{{ __('Left at') }}</th><th>{{ __('Back at') }}</th><th>{{ __('Time outside') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @forelse ($a->areaExits as $x)
                <tr>
                    <td class="num">{{ $x->exited_at->format('H:i') }}</td>
                    <td class="num">{{ $x->returned_at?->format('H:i') ?? '—' }}</td>
                    <td class="num">{{ __(':n min', ['n' => $x->minutesOutside()]) }}</td>
                    <td>{{ $x->reason ?? '—' }}</td>
                    <td>
                        @switch($x->status)
                            @case('open') <span class="pill r"><i></i>{{ __('Outside now') }}</span> @break
                            @case('pending_review') <span class="pill o"><i></i>{{ __('Pending review') }}</span> @break
                            @case('accepted') <span class="pill g"><i></i>{{ __('Accepted') }}</span> @break
                            @default <span class="pill r"><i></i>{{ __('Rejected') }}</span>
                        @endswitch
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('The employee stayed inside the area.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel">
    <div class="bar"><h2>{{ __('Location log (:n)', ['n' => $a->pings->count()]) }}</h2></div>
    <div class="scroll" style="max-height:420px;overflow-y:auto">
        <table class="t">
            <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Distance from center') }}</th><th>{{ __('Accuracy') }}</th><th>{{ __('Inside') }}</th><th>{{ __('Source') }}</th></tr></thead>
            <tbody>
            @foreach ($a->pings->sortByDesc('recorded_at') as $p)
                <tr>
                    <td class="num">{{ $p->recorded_at->format('H:i:s') }}</td>
                    <td class="num">{{ $p->distance_meters }} {{ __('m') }}</td>
                    <td class="num">±{{ $p->accuracy ?? '?' }} {{ __('m') }}</td>
                    <td>@if ($p->is_inside)<span class="pill g">{{ __('Yes') }}</span>@else<span class="pill r">{{ __('No') }}</span>@endif
                        @if ($p->is_mocked) <span class="pill r">{{ __('FAKE GPS') }}</span>@endif</td>
                    <td>{{ ['ping' => __('Regular report'), 'geofence_exit' => __('Left the area'), 'geofence_enter' => __('Came back'), 'check_in' => __('Check-in')][$p->source] ?? $p->source }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection

@if ($mapArea && $mapPings->isNotEmpty())
    @include('admin.partials.leaflet')
    @push('scripts')
    <script>
    (function () {
        const area = {!! json_encode($mapArea) !!};
        const pings = {!! json_encode($mapPings) !!};
        const map = L.map('map').setView([area.lat, area.lng], 16);
        osmLayer().addTo(map);
        const circle = L.circle([area.lat, area.lng], { radius: area.r, color: '#0B6B5C', weight: 2, fillOpacity: .1 }).addTo(map);
        L.polyline(pings.map(p => [p.lat, p.lng]), { color: '#64748B', opacity: .6, dashArray: '4 6' }).addTo(map);
        pings.forEach(p => L.circleMarker([p.lat, p.lng], {
            radius: p.edge ? 8 : 6, weight: 2, color: '#fff', fillOpacity: 1,
            fillColor: p.edge ? '#15211E' : (p.in ? '#0B6B5C' : '#B42318'),
        }).bindTooltip(p.t).addTo(map));
        map.fitBounds(circle.getBounds().extend(L.latLngBounds(pings.map(p => [p.lat, p.lng]))), { padding: [20, 20] });
    })();
    </script>
    @endpush
@endif
