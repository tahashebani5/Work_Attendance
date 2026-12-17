@extends('layouts.app')
@section('title', 'الرئيسية')
@section('crumb', fmt_date($o['date'], true))

@section('actions')
    <label class="toggle"><input type="checkbox" data-auto-refresh="60" checked> تحديث تلقائي كل دقيقة</label>
    @if (count($o['locations']) > 1)
        <form method="GET" action="{{ route('dashboard') }}">
            <select class="input" name="area" onchange="this.form.submit()" style="min-width:180px;padding-block:8px">
                <option value="">كل مناطق العمل</option>
                @foreach ($o['locations'] as $l)
                    <option value="{{ $l['id'] }}" @selected($o['area_id'] == $l['id'])>{{ $l['name'] }}</option>
                @endforeach
            </select>
        </form>
    @endif
    <a class="btn sm" href="{{ url()->full() }}"><x-icon name="refresh"/> تحديث</a>
@endsection

@php
    $s = $o['stats'];
    $c = $o['counts'];
    $rows = collect($o['rows']);
    $groups = [
        'all' => ['الكل', $c['all']],
        'inside' => ['داخل المنطقة', $c['inside']],
        'outside' => ['خارج المنطقة', $c['outside'] + $c['signal_lost']],
        'late' => ['متأخرون', $s['late']],
        'absent' => ['غائبون', $c['absent']],
        'not_yet' => ['لم يحضروا بعد', $c['not_yet']],
        'checked_out' => ['انصرفوا', $c['checked_out']],
        'away' => ['إجازة / عطلة / راحة', $c['on_leave'] + $c['holiday'] + $c['day_off']],
    ];
    $shown = $rows->filter(fn ($r) => match ($filter) {
        'all' => true,
        'late' => $r['late'],
        'outside' => in_array($r['state'], ['outside', 'signal_lost'], true),
        'away' => in_array($r['state'], ['on_leave', 'holiday', 'day_off'], true),
        default => $r['state'] === $filter,
    });
    $rate = $s['attendance_rate'];
@endphp

@section('content')
    @if ($o['holiday'])
        <div class="alert info"><x-icon name="star"/><div>اليوم عطلة رسمية: <b>{{ $o['holiday'] }}</b></div></div>
    @endif

    @foreach ($o['escalated'] as $x)
        <div class="alert bad"><x-icon name="alert"/>
            <div><b>{{ $x['user']['name'] ?? '' }}</b> خارج منطقة العمل منذ {{ fmt_minutes($x['minutes']) }} (منذ الساعة {{ fmt_time($x['exited_at']) }})
                — {{ $x['reason'] ? 'السبب: '.$x['reason'] : 'لم يرسل سببًا بعد' }}.</div>
        </div>
    @endforeach

    <div class="kpis">
        <div class="kpi green">
            <div class="l">الحاضرون اليوم</div>
            <div class="v num">{{ $s['present'] }} <small>/ {{ $s['scheduled'] }}</small></div>
            <div class="meter"><i style="width:{{ $rate ?? 0 }}%"></i></div>
            <div class="h">نسبة الحضور {{ $rate !== null ? $rate.'%' : '—' }}</div>
        </div>
        <a class="kpi amber" href="{{ route('dashboard', ['filter' => 'late'] + request()->only('area')) }}">
            <div class="l">المتأخرون</div>
            <div class="v num">{{ $s['late'] }}</div>
            <div class="h">{{ $s['late'] ? 'متوسط التأخير '.$s['avg_late'].' دقيقة' : 'لا يوجد تأخير اليوم' }}</div>
        </a>
        <a class="kpi red" href="{{ route('dashboard', ['filter' => 'absent'] + request()->only('area')) }}">
            <div class="l">الغائبون</div>
            <div class="v num">{{ $s['absent'] }}</div>
            <div class="h">بعد انتهاء فترة السماح</div>
        </a>
        <a class="kpi ink" href="{{ route('dashboard', ['filter' => 'outside'] + request()->only('area')) }}">
            <div class="l">خارج منطقة العمل الآن</div>
            <div class="v num">{{ $s['outside'] }}</div>
            <div class="h">{{ $s['outside_long'] ? $s['outside_long'].' منهم لمدة طويلة' : 'أثناء الدوام' }}</div>
        </a>
        <a class="kpi gold" href="{{ route('requests.index') }}">
            <div class="l">طلبات بانتظار القرار</div>
            <div class="v num">{{ $s['pending_requests'] }}</div>
            <div class="h">إجازات، أذونات، تصحيحات</div>
        </a>
        <a class="kpi blue" href="{{ route('exits.index') }}">
            <div class="l">أسباب خروج للمراجعة</div>
            <div class="v num">{{ $s['pending_reviews'] }}</div>
            <div class="h">أرسلها الموظفون من التطبيق</div>
        </a>
    </div>

    @php
        $attention = array_filter([
            $s['pending_devices'] ? ['phone', $s['pending_devices'].' هاتف جديد بانتظار الموافقة', route('employees.index')] : null,
            $s['missing_check_outs'] ? ['clock', $s['missing_check_outs'].' يوم لم يُسجَّل فيه الانصراف', route('reports.index', ['missing' => 1, 'from' => now()->subMonths(3)->toDateString()])] : null,
            $s['missed_selfies'] ? ['selfie', $s['missed_selfies'].' طلب سيلفي فائت اليوم', route('selfies.index', ['status' => 'missed'])] : null,
            $s['offline_pending'] ? ['wifi-off', $s['offline_pending'].' تسجيل دون إنترنت للمراجعة', route('offline.index')] : null,
        ]);
    @endphp
    @if ($attention)
        <div class="card" style="margin-bottom:18px">
            <div class="card-b" style="padding:12px 18px">
                <div class="split">
                    <span class="bold"><x-icon name="info" style="width:16px;height:16px;vertical-align:-3px;color:var(--gold)"/> بحاجة لانتباهك:</span>
                    @foreach ($attention as [$icon, $text, $href])
                        <a class="btn sm" href="{{ $href }}"><x-icon :name="$icon"/> {{ $text }}</a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="grid g-main">
        <div class="stack">
            <div class="card">
                <div class="card-h">
                    <h2>الموظفون اليوم</h2>
                    <span class="sub">{{ $c['all'] }} موظف نشط</span>
                </div>
                <div class="tabs">
                    @foreach ($groups as $key => [$text, $n])
                        <a href="{{ route('dashboard', ['filter' => $key] + request()->only('area')) }}" @class(['on' => $filter === $key])>{{ $text }} <span class="c">{{ $n }}</span></a>
                    @endforeach
                </div>
                @if ($shown->isEmpty())
                    <x-empty title="لا يوجد موظفون في هذه الحالة" icon="users"/>
                @else
                    <div class="tbl-wrap">
                        <table class="tbl">
                            <thead><tr><th>الموظف</th><th>الحالة</th><th>الحضور</th><th>الانصراف</th><th>الدوام</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($shown as $r)
                                <tr @if ($r['attendance_id']) class="row-link" data-href="{{ route('reports.show', $r['attendance_id']) }}" @endif>
                                    <td>
                                        <div class="person">
                                            <x-avatar :name="$r['user']['name']"/>
                                            <div>
                                                <div class="n">{{ $r['user']['name'] }}</div>
                                                <div class="s">{{ $r['user']['job_title'] ?: ($r['user']['department'] ?: $r['user']['employee_code']) }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <x-pill group="state" :code="$r['state']"/>
                                        @if ($r['late'])<span class="pill amber">متأخر {{ $r['late_minutes'] }} د</span>@endif
                                        @if ($r['state'] === 'outside')<div class="small muted">منذ {{ fmt_minutes($r['exit_minutes']) }}{{ $r['exit_reason'] ? ' · '.$r['exit_reason'] : '' }}</div>@endif
                                    </td>
                                    <td class="num">{{ fmt_time($r['check_in_at']) }}
                                        @if ($r['check_in_method'] && $r['check_in_method'] !== 'gps')<div class="small muted">{{ label('method', $r['check_in_method']) }}</div>@endif
                                    </td>
                                    <td class="num">{{ fmt_time($r['check_out_at']) }}</td>
                                    <td class="small muted nowrap">@if ($r['shift'])<span class="ltr">{{ $r['shift']['start'] }} – {{ $r['shift']['end'] }}</span>@else — @endif</td>
                                    <td class="nowrap">
                                        <a class="btn xs ghost" href="{{ route('employees.show', $r['user']['id']) }}">الملف</a>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="card">
                <div class="card-h">
                    <h2>توقيت الحضور اليوم</h2>
                    @if ($o['shift'])<span class="sub">{{ $o['shift']['name'] }}: <span class="ltr">{{ $o['shift']['start'] }} – {{ $o['shift']['end'] }}</span> · يُحسب التأخير بعد <span class="ltr">{{ $o['shift']['grace_until'] }}</span></span>@endif
                </div>
                <div class="card-b">
                    @php
                        $toMin = fn ($hm) => (int) substr($hm, 0, 2) * 60 + (int) substr($hm, 3, 2);
                        $arrivals = collect($o['arrivals'])->map(fn ($a) => ['name' => $a['name'], 'late' => $a['late'], 'm' => $toMin(fmt_time($a['at']))]);
                        $nowM = $toMin(fmt_time($o['now']));
                        $from = 7 * 60; $to = 16 * 60;
                        if ($o['shift']) { $from = min($from, $toMin($o['shift']['start']) - 60); $to = max($to, $toMin($o['shift']['end']) + 60); }
                        if ($arrivals->isNotEmpty()) { $from = min($from, intdiv($arrivals->min('m'), 60) * 60); }
                        $to = min(24 * 60, max($to, (int) ceil(($nowM + 30) / 60) * 60));
                        $from = max(0, intdiv($from, 60) * 60);
                        $pct = fn ($m) => round(min(100, max(0, ($m - $from) / max(1, $to - $from) * 100)), 2);
                    @endphp
                    <div class="timeline">
                        <div class="axis"></div>
                        @if ($o['shift'])
                            @php $st = $toMin($o['shift']['start']); $en = $toMin($o['shift']['end']); $gr = $toMin($o['shift']['grace_until']); @endphp
                            <div class="shift" style="right:{{ $pct($st) }}%;width:{{ $pct($en) - $pct($st) }}%"></div>
                            <div class="grace" style="right:{{ $pct($st) }}%;width:{{ $pct($gr) - $pct($st) }}%"></div>
                        @endif
                        @foreach ($arrivals as $i => $a)
                            <div class="tick {{ $a['late'] ? 'late' : '' }}" style="right:{{ $pct($a['m']) }}%;height:{{ 22 + ($i * 9) % 34 }}px" title="{{ $a['name'] }} {{ sprintf('%02d:%02d', intdiv($a['m'], 60), $a['m'] % 60) }}"></div>
                        @endforeach
                        @if ($nowM >= $from && $nowM <= $to)
                            <div class="now" style="right:{{ $pct($nowM) }}%"><span>الآن {{ fmt_time($o['now']) }}</span></div>
                        @endif
                        @for ($h = intdiv($from, 60) + (intdiv($from, 60) % 2); $h * 60 <= $to; $h += 2)
                            <div class="hr" style="right:{{ $pct($h * 60) }}%">{{ sprintf('%02d:00', $h % 24) }}</div>
                        @endfor
                    </div>
                    <div class="legend" style="margin-top:10px">
                        <span><i style="background:var(--green)"></i>حضور في الوقت</span>
                        <span><i style="background:var(--amber)"></i>حضور متأخر</span>
                        <span><i style="background:var(--green-soft);border:1px solid #c4e5d1"></i>وقت الدوام</span>
                        <span><i style="background:var(--amber-soft);border:1px solid #f0d7a6"></i>فترة السماح</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-h">
                    <h2>الخريطة المباشرة</h2>
                    @if ($o['map'])<span class="sub">{{ $o['map']['area']['name'] }}</span>@endif
                </div>
                @if ($o['map'])
                    <div id="live-map" class="map"></div>
                    <div class="card-f legend">
                        <span><i style="background:var(--green);border-radius:50%"></i>داخل المنطقة {{ $o['map']['counts']['inside'] ?? 0 }}</span>
                        <span><i style="background:var(--red);border-radius:50%"></i>خارجها {{ $o['map']['counts']['outside'] ?? 0 }}</span>
                        <span><i style="background:var(--amber);border-radius:50%"></i>بدون إشارة {{ $o['map']['counts']['nosignal'] ?? 0 }}</span>
                    </div>
                @else
                    <x-empty title="لا توجد منطقة عمل مفعّلة" icon="pin">
                        @if (is_admin())<a class="btn sm" href="{{ route('locations.create') }}" style="margin-top:10px">إضافة منطقة عمل</a>@endif
                    </x-empty>
                @endif
            </div>

            <div class="card">
                <div class="card-h"><h2>آخر الأحداث</h2><span class="sub">اليوم</span></div>
                @if (empty($o['activity']))
                    <x-empty title="لا توجد أحداث بعد اليوم" icon="clock"/>
                @else
                    <ul class="feed">
                        @foreach ($o['activity'] as $e)
                            @php
                                [$dot, $text] = match ($e['type']) {
                                    'check_in' => ['green', 'سجّل الحضور'],
                                    'late_check_in' => ['amber', 'سجّل الحضور متأخرًا '.$e['value'].' دقيقة'],
                                    'exit_with_reason' => ['red', 'خرج من منطقة العمل وأرسل السبب'],
                                    'exit_no_reason' => ['red', 'خرج من منطقة العمل ولم يرسل سببًا'],
                                    'returned' => ['green', 'عاد إلى منطقة العمل بعد '.$e['value'].' دقيقة'],
                                    'selfie_missed' => ['red', 'لم يرسل صورة التحقق المطلوبة'],
                                    'request' => ['blue', 'أرسل طلب '.(str_starts_with((string) $e['value'], 'leave_') ? label('leave_type', substr($e['value'], 6)) : label('request_type', $e['value']))],
                                    'new_device' => ['gold', 'يحاول الدخول من هاتف جديد ('.$e['value'].')'],
                                    default => ['gold', $e['type']],
                                };
                            @endphp
                            <li>
                                <span class="dot {{ $dot }}"></span>
                                <div><b>{{ $e['name'] }}</b> <span class="muted">{{ $text }}</span></div>
                                <span class="tm num">{{ fmt_time($e['at']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
@endsection

@if ($o['map'])
    @push('head')
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
        <script>
            (function () {
                var data = @json($o['map']);
                var map = L.map('live-map', { scrollWheelZoom: false }).setView([data.area.lat, data.area.lng], 17);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
                var shape = data.area.polygon
                    ? L.polygon(data.area.polygon, { color: '#c9a45c', weight: 2, fillOpacity: .08 })
                    : L.circle([data.area.lat, data.area.lng], { radius: data.area.radius, color: '#c9a45c', weight: 2, fillOpacity: .08 });
                shape.addTo(map);
                var colors = { inside: '#1d8a4b', outside: '#d42a3a', nosignal: '#c27c0e' };
                var bounds = [shape.getBounds()];
                data.points.forEach(function (p) {
                    if (p.lat === null || p.lng === null) { return; }
                    L.circleMarker([p.lat, p.lng], { radius: 8, color: '#fff', weight: 2, fillColor: colors[p.state] || '#666', fillOpacity: 1 })
                        .bindTooltip(p.name + (p.minutes ? ' · خارج المنطقة منذ ' + p.minutes + ' د' : ''), { direction: 'top' })
                        .addTo(map);
                    bounds.push(L.latLngBounds([[p.lat, p.lng], [p.lat, p.lng]]));
                });
                var all = bounds.reduce(function (a, b) { return a.extend(b); }, L.latLngBounds(bounds[0].getSouthWest(), bounds[0].getNorthEast()));
                map.fitBounds(all.pad(0.15), { maxZoom: 18 });
            })();
        </script>
    @endpush
@endif
