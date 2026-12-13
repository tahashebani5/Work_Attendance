@extends('admin.layout')
@section('title', __('Monthly report'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <nav class="crumb" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('admin.reports.index') }}">{{ __('Reports') }}</a> / {{ __('Monthly report') }}</nav>
        <h1>{{ __('Monthly report · :month', ['month' => $month->translatedFormat('F Y')]) }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Holidays and approved leave are not counted as absences. Hours and overtime come from check-in and check-out times.') }}</span>
    </div>
    <form method="GET" class="tools">
        <label class="fl">{{ __('Month') }}<input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()"></label>
        <label class="fl">{{ __('Department') }}
            <select name="department" onchange="this.form.submit()">
                <option value="">{{ __('All departments') }}</option>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach
            </select></label>
        <button class="b2" name="export" value="csv">CSV</button>
        <button class="b2" name="export" value="xlsx">Excel</button>
        <button class="b1" name="export" value="pdf">PDF</button>
    </form>
</header>

<section class="panel">
    <div class="scroll" style="border-top:0">
        <table class="t" style="min-width:1100px">
            <thead><tr>
                <th>{{ __('Employee') }}</th><th class="num">{{ __('Work days') }}</th><th class="num">{{ __('Present') }}</th><th class="num">{{ __('Late') }}</th>
                <th class="num">{{ __('Absent') }}</th><th class="num">{{ __('Leave') }}</th><th class="num">{{ __('Holidays') }}</th>
                <th class="num">{{ __('Hours') }}</th><th class="num">{{ __('Overtime') }}</th><th class="num">{{ __('Early leave (min)') }}</th><th class="num">{{ __('Check-outs not recorded') }}</th><th class="num">{{ __('Min. outside') }}</th><th class="num">{{ __('Missed selfies') }}</th><th class="num">{{ __('Attendance') }}</th><th class="end"></th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php($t = $r['totals'])
                <tr>
                    <th scope="row"><b style="color:var(--text);font-weight:600;display:block">{{ $r['user']->name }}</b><span class="sub">{{ collect([$r['user']->employee_code, $r['user']->department?->name])->filter()->join(' · ') }}</span></th>
                    <td class="num">{{ $t['scheduled'] }}</td>
                    <td class="num">{{ $t['present'] }}</td>
                    <td class="num" style="{{ $t['late_days'] ? 'color:var(--orange);font-weight:600' : '' }}">{{ $t['late_days'] }}@if ($t['late_minutes'])<span class="sub"> · {{ $t['late_minutes'] }}m</span>@endif</td>
                    <td class="num" style="{{ $t['absent'] ? 'color:var(--red2);font-weight:600' : '' }}">{{ $t['absent'] }}</td>
                    <td class="num">{{ $t['leave_days'] }}</td>
                    <td class="num">{{ $t['holidays'] }}</td>
                    <td class="num">{{ round($t['worked_minutes'] / 60, 1) }}</td>
                    <td class="num">{{ $t['overtime_minutes'] ? round($t['overtime_minutes'] / 60, 1) : '—' }}</td>
                    <td class="num">{{ $t['early_leave_minutes'] ?: '—' }}</td>
                    <td class="num" style="{{ $t['missing_check_outs'] ? 'color:var(--red2);font-weight:600' : '' }}">{{ $t['missing_check_outs'] ?: '—' }}</td>
                    <td class="num">{{ $t['outside_minutes'] }}</td>
                    <td class="num">{{ $t['selfies_missed'] }}</td>
                    <td class="num">{{ $t['attendance_rate'] !== null ? $t['attendance_rate'].'%' : '—' }}</td>
                    <td class="end"><a class="b2 bs" href="{{ route('admin.reports.index', ['user_id' => $r['user']->id, 'from' => $month->startOfMonth()->toDateString(), 'to' => $month->endOfMonth()->toDateString()]) }}">{{ __('Days') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="15" class="muted">{{ __('No employees.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
