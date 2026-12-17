@extends('layouts.app')
@section('title', 'التقرير الشهري')
@section('crumb', month_name($result['month']))

@php $exportUrl = fn ($f) => request()->fullUrlWithQuery(['export' => $f, 'month' => $result['month']]); @endphp

@section('actions')
    <a class="btn sm" href="{{ $exportUrl('xlsx') }}"><x-icon name="download"/> Excel</a>
    <a class="btn sm" href="{{ $exportUrl('pdf') }}" target="_blank"><x-icon name="printer"/> PDF</a>
@endsection

@section('content')
<div class="card" style="margin-bottom:18px">
    <form method="GET" class="card-b filters">
        <div class="field"><label>الشهر</label><input class="input" type="month" name="month" value="{{ $result['month'] }}"></div>
        <div class="field"><label>القسم</label>
            <select class="input" name="department"><option value="">كل الأقسام</option>
                @foreach ($lookups['departments'] as $d)<option value="{{ $d['id'] }}" @selected(($filters['department'] ?? '') == $d['id'])>{{ $d['name'] }}</option>@endforeach
            </select></div>
        <div class="btns"><button class="btn primary">عرض</button></div>
    </form>
</div>

<div class="card">
    @if (empty($result['data']))
        <x-empty title="لا يوجد موظفون" icon="users"/>
    @else
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr>
            <th>الموظف</th><th>أيام العمل</th><th>حضور</th><th>تأخير</th><th>غياب</th><th>إجازة</th><th>عطلات</th>
            <th>الساعات</th><th>إضافي</th><th>انصراف غير مسجّل</th><th>سيلفي فائت</th><th>نسبة الحضور</th>
        </tr></thead>
        <tbody>
        @foreach ($result['data'] as $row)
            @php $t = $row['totals']; $rate = $t['attendance_rate']; @endphp
            <tr class="row-link" data-href="{{ route('reports.index', ['user_id' => $row['user']['id'], 'from' => $result['month'].'-01', 'to' => \Illuminate\Support\Carbon::parse($result['month'].'-01')->endOfMonth()->toDateString()]) }}">
                <td class="bold">{{ $row['user']['name'] }}<div class="small muted">{{ $row['user']['department'] ?? '' }}</div></td>
                <td class="num">{{ $t['scheduled'] }}</td>
                <td class="num">{{ $t['present'] }}</td>
                <td class="num">@if ($t['late_days']){{ $t['late_days'] }} <span class="small muted">({{ fmt_minutes($t['late_minutes']) }})</span>@else 0 @endif</td>
                <td class="num">@if ($t['absent'])<span class="pill red">{{ $t['absent'] }}</span>@else 0 @endif</td>
                <td class="num">{{ $t['leave_days'] }}</td>
                <td class="num">{{ $t['holidays'] }}</td>
                <td class="num">{{ round($t['worked_minutes'] / 60, 1) }}</td>
                <td class="num">{{ round($t['overtime_minutes'] / 60, 1) }}</td>
                <td class="num">{{ $t['missing_check_outs'] }}</td>
                <td class="num">{{ $t['selfies_missed'] }}</td>
                <td style="min-width:120px">@if ($rate !== null)
                    <div class="split"><b class="num">{{ $rate }}%</b></div>
                    <div class="meter"><i style="width:{{ $rate }}%;background:{{ $rate >= 90 ? 'var(--green)' : ($rate >= 75 ? 'var(--amber)' : 'var(--red)') }}"></i></div>
                @else — @endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
