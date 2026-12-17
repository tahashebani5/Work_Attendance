@php
    $a = $r['data'];
    $mapData = ['loc' => $a['location'], 'in' => $a['check_in'], 'out' => $a['check_out'], 'pings' => $a['pings'], 'exits' => $a['exits']];
@endphp
@extends('layouts.app')
@section('title', ($a['user']['name'] ?? '').' · '.fmt_date($a['work_date'], true))
@section('crumb')<a href="{{ route('reports.index', ['user_id' => $a['user']['id'] ?? null]) }}">سجل الحضور</a>@endsection

@section('actions')
    @if ($r['previous_id'])<a class="btn sm" href="{{ route('reports.show', $r['previous_id']) }}"><x-icon name="arrow-r"/> اليوم السابق</a>@endif
    @if ($r['next_id'])<a class="btn sm" href="{{ route('reports.show', $r['next_id']) }}">اليوم التالي <x-icon name="arrow"/></a>@endif
    <button class="btn sm" onclick="window.print()"><x-icon name="printer"/> طباعة</button>
@endsection

@section('content')
<div class="kpis" style="grid-template-columns:repeat(5,minmax(0,1fr))">
    <div class="kpi green"><div class="l">الحضور</div><div class="v num">{{ fmt_time($a['check_in_at']) }}</div><div class="h">{{ label('method', $a['check_in_method']) }}</div></div>
    <div class="kpi blue"><div class="l">الانصراف</div><div class="v num">{{ fmt_time($a['check_out_at']) }}</div>
        <div class="h">{{ $a['check_out_missing'] ? 'لم يُسجّل' : ($a['auto_checked_out'] ? 'تلقائي' : label('method', $a['check_out_method'])) }}</div></div>
    <div class="kpi {{ $a['status'] === 'late' ? 'amber' : 'green' }}"><div class="l">الحالة</div><div class="v" style="font-size:22px">{{ label('attendance', $a['status']) }}</div>
        <div class="h">{{ $a['late_minutes'] ? 'تأخير '.$a['late_minutes'].' دقيقة' : 'بدون تأخير' }}</div></div>
    <div class="kpi ink"><div class="l">ساعات العمل</div><div class="v num" style="font-size:22px">{{ fmt_minutes($a['worked_minutes']) }}</div>
        <div class="h">{{ $a['overtime_minutes'] ? 'إضافي '.fmt_minutes($a['overtime_minutes']) : ($a['early_leave_minutes'] ? 'خروج مبكر '.$a['early_leave_minutes'].' د' : '') }}</div></div>
    <div class="kpi red"><div class="l">خارج المنطقة</div><div class="v num" style="font-size:22px">{{ fmt_minutes($a['outside_minutes']) }}</div><div class="h">{{ count($a['exits']) }} مرة</div></div>
</div>

<div class="grid g-main">
    <div class="stack">
        <div class="card">
            <div class="card-h"><h2>المسار على الخريطة</h2><span class="sub">{{ $a['location']['name'] ?? '' }} · {{ count($a['pings']) }} قراءة موقع</span></div>
            <div id="day-map" class="map"></div>
        </div>

        <div class="card">
            <div class="card-h"><h2>الخروج من المنطقة</h2></div>
            @if (empty($a['exits']))<div class="card-b muted small">لم يخرج من المنطقة في هذا اليوم.</div>@else
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>خرج</th><th>عاد</th><th>المدة</th><th>السبب</th><th>القرار</th></tr></thead>
                <tbody>@foreach ($a['exits'] as $x)
                    <tr><td class="num">{{ fmt_time($x['exited_at']) }}</td><td class="num">{{ fmt_time($x['returned_at']) }}</td><td>{{ fmt_minutes($x['minutes']) }}</td>
                        <td class="small">{{ $x['reason'] ?: '—' }}</td><td><x-pill group="exit" :code="$x['status']"/></td></tr>
                @endforeach</tbody>
            </table></div>@endif
        </div>

        <div class="card">
            <div class="card-h"><h2>سجل الأحداث</h2><span class="sub">كل تسجيل وتعديل محفوظ ولا يُحذف</span></div>
            <ul class="feed">
                @foreach ($a['events'] as $ev)
                    <li @if ($ev['superseded']) style="opacity:.55" @endif>
                        <span class="dot {{ $ev['type'] === 'check_in' ? 'green' : 'blue' }}"></span>
                        <div>
                            <b>{{ label('type', $ev['type']) }}</b> <span class="muted">· {{ label('method', $ev['method']) }}</span>
                            @if ($ev['offline'])<span class="pill blue">دون إنترنت</span>@endif
                            @if ($ev['superseded'])<span class="pill">استُبدل</span>@endif
                            @if ($ev['actor'])<div class="small muted">بواسطة {{ $ev['actor']['name'] }}</div>@endif
                            @if ($ev['reason'])<div class="small">{{ $ev['reason'] }}</div>@endif
                            <div class="small faint">سُجّل في {{ fmt_datetime($ev['created_at']) }}</div>
                        </div>
                        <span class="tm num">{{ fmt_time($ev['occurred_at']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-h"><h2>صور الحضور والانصراف</h2></div>
            <div class="card-b grid g-2">
                @foreach (['check_in' => 'الحضور', 'check_out' => 'الانصراف'] as $k => $t)
                    <div>
                        <div class="small muted" style="margin-bottom:6px">{{ $t }} {{ ($a[$k]['photo_kind'] ?? null) === 'office' ? '(مكان العمل)' : '' }}</div>
                        @if ($a[$k]['photo'])<a href="{{ photo_url($a[$k]['photo']) }}" target="_blank"><img class="photo-lg" src="{{ photo_url($a[$k]['photo']) }}" alt=""></a>
                        @else<div class="photo-lg" style="display:grid;place-items:center;background:var(--line-2);color:var(--faint)">لا توجد صورة</div>@endif
                        @if ($k === 'check_in' && $a[$k]['face_score'] !== null)<div class="small muted" style="margin-top:6px">تطابق الوجه: {{ round($a[$k]['face_score'] * 100) }}%</div>@endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card">
            <div class="card-h"><h2>صور التحقق أثناء الدوام</h2><span class="sub">{{ count($a['selfies']) }}</span></div>
            @if (empty($a['selfies']))<div class="card-b muted small">لم تُطلب صور في هذا اليوم.</div>@else
            <ul class="feed">
                @foreach ($a['selfies'] as $s)
                    <li>
                        @if ($s['photo'])<a href="{{ photo_url($s['photo']) }}" target="_blank"><img class="thumb" src="{{ photo_url($s['photo']) }}" alt="" loading="lazy"></a>@else<span class="dot red"></span>@endif
                        <div><x-pill group="selfie" :code="$s['status']"/>
                            @if ($s['inside_area'] === false)<span class="pill red">خارج المنطقة</span>@endif
                            @if ($s['face_ok'] === false)<span class="pill red">الوجه لا يطابق</span>@endif
                            <div class="small muted">طُلبت {{ fmt_time($s['requested_at']) }}{{ $s['taken_at'] ? ' · أُرسلت '.fmt_time($s['taken_at']) : '' }}</div></div>
                    </li>
                @endforeach
            </ul>@endif
        </div>

        <div class="card">
            <div class="card-h"><h2>الدوام</h2></div>
            <div class="card-b">
                <dl class="kv">
                    <dt>الدوام</dt><dd>{{ $a['shift']['label'] ?? '—' }}</dd>
                    <dt>منطقة العمل</dt><dd>{{ $a['location']['name'] ?? '—' }}</dd>
                    <dt>دقة GPS عند الحضور</dt><dd>{{ $a['check_in']['accuracy'] ? round($a['check_in']['accuracy']).' م' : '—' }}</dd>
                    @if ($a['check_in_by'])<dt>سُجّل الحضور بواسطة</dt><dd>{{ $a['check_in_by']['name'] }}</dd>@endif
                    @if ($a['check_out_by'])<dt>سُجّل الانصراف بواسطة</dt><dd>{{ $a['check_out_by']['name'] }}</dd>@endif
                </dl>
            </div>
        </div>
    </div>
</div>
@endsection

@push('head')<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">@endpush
@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>
(function () {
    var a = @json($mapData);
    var center = a.loc ? [a.loc.latitude, a.loc.longitude] : [a.in.lat, a.in.lng];
    var map = L.map('day-map', { scrollWheelZoom: false }).setView(center, 17);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    var group = L.featureGroup().addTo(map);
    if (a.loc) {
        (a.loc.polygon ? L.polygon(a.loc.polygon, { color: '#c9a45c', weight: 2, fillOpacity: .08 })
            : L.circle([a.loc.latitude, a.loc.longitude], { radius: a.loc.radius_meters, color: '#c9a45c', weight: 2, fillOpacity: .08 })).addTo(group);
    }
    var line = a.pings.map(function (p) { return [p.lat, p.lng]; });
    if (line.length > 1) { L.polyline(line, { color: '#2a64a6', weight: 3, opacity: .7 }).addTo(group); }
    a.pings.forEach(function (p) {
        L.circleMarker([p.lat, p.lng], { radius: 4, color: p.inside ? '#1d8a4b' : '#d42a3a', weight: 1, fillOpacity: .8 })
            .bindTooltip(new Date(p.at).toLocaleTimeString('ar-LY', { hour: '2-digit', minute: '2-digit' }) + (p.inside ? '' : ' · خارج المنطقة')).addTo(group);
    });
    var mark = function (pos, text, color) {
        if (pos && pos.lat !== null && pos.lng !== null) {
            L.circleMarker([pos.lat, pos.lng], { radius: 9, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 }).bindTooltip(text, { permanent: false }).addTo(group);
        }
    };
    mark(a.in, 'الحضور', '#1d8a4b');
    mark(a.out, 'الانصراف', '#2a64a6');
    a.exits.forEach(function (x) { if (x.lat) { mark({ lat: x.lat, lng: x.lng }, 'خروج من المنطقة', '#d42a3a'); } });
    if (group.getLayers().length) { map.fitBounds(group.getBounds().pad(0.2), { maxZoom: 18 }); }
})();
</script>
@endpush
