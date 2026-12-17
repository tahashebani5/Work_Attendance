@extends('layouts.app')
@section('title', 'سجل الحضور')
@section('crumb', 'من '.fmt_date($result['from']).' إلى '.fmt_date($result['to']))

@php
    $sum = $result['summary'];
    $exportUrl = fn ($f) => request()->fullUrlWithQuery(['export' => $f, 'page' => null]);
@endphp

@section('actions')
    <a class="btn sm" href="{{ $exportUrl('xlsx') }}"><x-icon name="download"/> Excel</a>
    <a class="btn sm" href="{{ $exportUrl('pdf') }}" target="_blank"><x-icon name="printer"/> PDF</a>
    <a class="btn sm" href="{{ $exportUrl('csv') }}"><x-icon name="file"/> CSV</a>
@endsection

@section('content')
<div class="card" style="margin-bottom:18px">
    <form method="GET" class="card-b filters">
        <div class="field"><label>من</label><input class="input" type="date" name="from" value="{{ $result['from'] }}"></div>
        <div class="field"><label>إلى</label><input class="input" type="date" name="to" value="{{ $result['to'] }}"></div>
        @include('partials.employee-select')
        <div class="field"><label>عرض</label>
            <select class="input" name="status">
                <option value="">كل الأيام</option>
                <option value="late" @selected(($filters['status'] ?? '') === 'late')>أيام التأخير فقط</option>
            </select></div>
        <label class="check" style="padding:9px 12px"><input type="checkbox" name="missing" value="1" @checked($filters['missing'] ?? false)><span class="t">انصراف غير مسجّل فقط</span></label>
        <div class="btns"><button class="btn primary"><x-icon name="search"/> عرض</button></div>
    </form>
</div>

<div class="kpis" style="grid-template-columns:repeat(5,minmax(0,1fr))">
    <div class="kpi ink"><div class="l">أيام الحضور</div><div class="v num">{{ $sum['days'] }}</div>
        @if ($result['work_days'] !== null)<div class="h">من أصل {{ $result['work_days'] }} يوم عمل</div>@endif</div>
    <div class="kpi amber"><div class="l">أيام التأخير</div><div class="v num">{{ $sum['late_days'] }}</div><div class="h">{{ fmt_minutes($sum['late_minutes']) }} إجمالًا</div></div>
    <div class="kpi green"><div class="l">ساعات العمل</div><div class="v num">{{ round($sum['worked_minutes'] / 60, 1) }}</div><div class="h">ساعة</div></div>
    <div class="kpi blue"><div class="l">العمل الإضافي</div><div class="v num">{{ round($sum['overtime_minutes'] / 60, 1) }}</div><div class="h">ساعة</div></div>
    <div class="kpi red"><div class="l">الوقت خارج المنطقة</div><div class="v num">{{ fmt_minutes($sum['outside_minutes']) }}</div></div>
</div>

<div class="card">
    @if (empty($result['data']))
        <x-empty title="لا توجد سجلات في هذه الفترة" icon="chart"/>
    @else
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>التاريخ</th><th>الموظف</th><th>الحضور</th><th>الانصراف</th><th>الحالة</th><th>ساعات العمل</th><th>خروج</th><th>سيلفي</th><th>ملاحظات</th></tr></thead>
            <tbody>
            @foreach ($result['data'] as $a)
                <tr class="row-link" data-href="{{ route('reports.show', $a['id']) }}">
                    <td class="nowrap">{{ fmt_date($a['work_date'], true) }}</td>
                    <td class="bold">{{ $a['user']['name'] ?? '' }}<div class="small muted">{{ $a['work_location']['name'] ?? '' }}</div></td>
                    <td class="num">{{ fmt_time($a['check_in_at']) }}
                        @if ($a['check_in_method'] !== 'gps')<div><x-pill group="method" :code="$a['check_in_method']"/></div>@endif</td>
                    <td class="num">{{ fmt_time($a['check_out_at']) }}
                        @if ($a['check_out_missing'])<div><span class="pill red">لم يُسجّل</span></div>
                        @elseif ($a['auto_checked_out'])<div><span class="pill">تلقائي</span></div>
                        @elseif ($a['check_out_method'] && $a['check_out_method'] !== 'gps')<div><x-pill group="method" :code="$a['check_out_method']"/></div>@endif</td>
                    <td><x-pill group="attendance" :code="$a['status']" :text="$a['status'] === 'late' ? 'متأخر '.$a['late_minutes'].' د' : null"/>
                        @if ($a['early_leave_minutes'])<div class="small muted">خروج مبكر {{ $a['early_leave_minutes'] }} د</div>@endif</td>
                    <td class="num">{{ fmt_minutes($a['worked_minutes']) }}@if ($a['overtime_minutes'])<div class="small muted">+{{ fmt_minutes($a['overtime_minutes']) }} إضافي</div>@endif</td>
                    <td class="num">{{ $a['exits_count'] ?: '—' }}@if ($a['outside_minutes'])<div class="small muted">{{ fmt_minutes($a['outside_minutes']) }}</div>@endif</td>
                    <td class="num small">{{ $a['selfies_taken_count'] }}@if ($a['selfies_missed_count'])<span class="pill red" style="margin-inline-start:4px">{{ $a['selfies_missed_count'] }} فائت</span>@endif</td>
                    <td class="small">
                        @if ($a['corrected'])<span class="pill gold">مُصحّح</span>@endif
                        @if ($a['check_in_offline'] || $a['check_out_offline'])<span class="pill blue">دون إنترنت</span>@endif
                        @if ($a['check_in_by'] || $a['check_out_by'])<div class="muted">بواسطة {{ collect([$a['check_in_by']['name'] ?? null, $a['check_out_by']['name'] ?? null])->filter()->unique()->implode('، ') }}</div>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-pager :meta="$result['meta']"/>
    @endif
</div>
@endsection
