@extends('admin.layout')
@section('title', __('Reports'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Reports') }}</h1>
        <span class="sub" style="font-size:13px">
            {{ $employee ? collect([$employee->name, $employee->employee_code, $employee->shift?->name])->filter()->join(' · ').' · ' : __('All employees').' · ' }}{{ \Illuminate\Support\Carbon::parse($from)->translatedFormat('j M') }} – {{ \Illuminate\Support\Carbon::parse($to)->translatedFormat('j M Y') }}
        </span>
    </div>
    <form method="GET" class="tools">
        <label class="fl">{{ __('From') }}<input type="date" name="from" value="{{ $from }}"></label>
        <label class="fl">{{ __('To') }}<input type="date" name="to" value="{{ $to }}"></label>
        <label class="fl">{{ __('Employee') }}
            <select name="user_id"><option value="">{{ __('All employees') }}</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('user_id') == $e->id)>{{ $e->name }}</option>@endforeach
            </select></label>
        <button class="b2" type="submit">{{ __('Show') }}</button>
        <button class="b1" type="submit" name="export" value="csv">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"></path></svg>
            {{ __('Export to Excel') }}</button>
    </form>
</header>

<section class="kpis" aria-label="{{ __('Summary') }}">
    <div class="kpi"><span class="k">{{ __('Days present') }}</span><span class="v">{{ (int) $summary->days }}@if ($workDays !== null)<small> {{ __('of :n work days', ['n' => $workDays]) }}</small>@endif</span></div>
    <div class="kpi"><span class="k">{{ __('Late days') }}</span><span class="v" style="color:var(--orange)">{{ (int) $summary->late_days }}</span></div>
    <div class="kpi"><span class="k">{{ __('Late minutes') }}</span><span class="v">{{ (int) $summary->late_minutes }}</span></div>
    <div class="kpi"><span class="k">{{ __('Hours worked') }}</span><span class="v">{{ number_format(($summary->worked_minutes ?? 0) / 60, 1) }}<small> {{ __('h') }}</small></span></div>
    <div class="kpi"><span class="k">{{ __('Minutes outside') }}</span><span class="v">{{ (int) $summary->outside_minutes }}</span></div>
</section>

<section class="panel">
    <div class="scroll" style="border-top:0">
        <table class="t" style="min-width:1050px">
            <thead><tr>
                <th>{{ __('Date') }}</th>
                @unless ($employee)<th>{{ __('Employee') }}</th>@endunless
                <th>{{ __('Check-in') }}</th><th>{{ __('Check-out') }}</th>
                <th class="end">{{ __('Late min.') }}</th><th class="end">{{ __('Hours') }}</th><th class="end">{{ __('Min. outside') }}</th>
                <th class="end">{{ __('Exits') }}</th><th class="end">{{ __('Missed selfies') }}</th>
                <th>{{ __('Status') }}</th><th class="end"></th>
            </tr></thead>
            <tbody>
            @forelse ($attendances as $a)
                <tr>
                    <th scope="row" style="white-space:nowrap">{{ $a->work_date->translatedFormat('D, j M') }}</th>
                    @unless ($employee)<td><b style="color:var(--text);font-weight:600">{{ $a->user?->name }}</b></td>@endunless
                    <td class="num">{{ $a->check_in_at->format('H:i') }}</td>
                    <td class="num">{{ $a->check_out_at?->format('H:i') ?? '—' }}{{ $a->auto_checked_out ? ' '.__('(auto)') : '' }}</td>
                    <td class="end num" style="{{ $a->late_minutes ? 'color:var(--orange);font-weight:600' : '' }}">{{ $a->late_minutes ?: '—' }}</td>
                    <td class="end num">{{ $a->worked_minutes !== null ? number_format($a->worked_minutes / 60, 1) : '—' }}</td>
                    <td class="end num">{{ $a->outside_minutes ?: '—' }}</td>
                    <td class="end num">{{ $a->area_exits_count ?: '—' }}</td>
                    <td class="end num" style="{{ $a->selfies_missed_count ? 'color:var(--red2);font-weight:600' : '' }}">{{ $a->selfies_missed_count ?: '—' }}</td>
                    <td>@if ($a->status === 'late')<span class="pill o"><i></i>{{ __('Late :n m', ['n' => $a->late_minutes]) }}</span>@else<span class="pill g"><i></i>{{ __('On time') }}</span>@endif</td>
                    <td class="end"><a class="b2 bs" href="{{ route('admin.reports.show', $a) }}">{{ __('Details') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="11" class="muted">{{ __('No attendance in this period.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($attendances->hasPages())<div class="pagination">{{ $attendances->links() }}</div>@endif
</section>
@endsection
