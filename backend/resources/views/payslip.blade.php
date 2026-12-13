@php($rtl = app()->getLocale() === 'ar')
@php($h = fn ($m) => $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : '—')
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: sans-serif; font-size: 9.5pt; color: #0F172A; }
    .top { border-bottom: 2pt solid #1D4ED8; padding-bottom: 6pt; margin-bottom: 10pt; }
    h1 { font-size: 16pt; margin: 0; color: #1D4ED8; }
    .muted { color: #64748B; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 2pt 0; }
    .kpis td { border: 0.5pt solid #CBD5E1; text-align: center; padding: 6pt 4pt; width: 16%; }
    .kpis b { display: block; font-size: 14pt; }
    .days th { background: #EEF2F7; text-align: {{ $rtl ? 'right' : 'left' }}; }
    .days th, .days td { border: 0.5pt solid #CBD5E1; padding: 3pt 4pt; }
    .absent { color: #B91C1C; font-weight: bold; }
    .late { color: #C2410C; }
    .off { color: #94A3B8; }
    h2 { font-size: 11pt; margin: 12pt 0 4pt; }
</style>
</head>
<body>
<div class="top">
    <h1>{{ __('Monthly attendance statement') }}</h1>
    <span class="muted">{{ config('app.name') }} · {{ $month->translatedFormat('F Y') }}</span>
</div>

<table class="info">
    <tr><td><b>{{ __('Employee') }}:</b> {{ $user->name }}</td><td><b>{{ __('Code') }}:</b> {{ $user->employee_code ?? '—' }}</td></tr>
    <tr><td><b>{{ __('Department') }}:</b> {{ $user->department?->name ?? '—' }}</td><td><b>{{ __('Job title') }}:</b> {{ $user->job_title ?? '—' }}</td></tr>
</table>

<h2>{{ __('Summary') }}</h2>
<table class="kpis">
    <tr>
        <td><b>{{ $totals['present'] }}/{{ $totals['scheduled'] }}</b>{{ __('Days present') }}</td>
        <td><b>{{ $totals['absent'] }}</b>{{ __('Absent') }}</td>
        <td><b>{{ $totals['late_days'] }}</b>{{ __('Late days') }} ({{ $totals['late_minutes'] }} {{ __('min') }})</td>
        <td><b>{{ $h($totals['worked_minutes']) }}</b>{{ __('Hours worked') }}</td>
        <td><b>{{ $h($totals['overtime_minutes']) }}</b>{{ __('Overtime') }}</td>
        <td><b>{{ $totals['leave_days'] }}</b>{{ __('Leave days') }}</td>
    </tr>
</table>
<p class="muted">{{ __('Annual leave :year: :used used, :left left of :all.', ['year' => $month->year, 'used' => $balance['used'], 'left' => $balance['left'], 'all' => $balance['allowance']]) }}</p>

<h2>{{ __('Day by day') }}</h2>
<table class="days">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th>{{ __('Check-in') }}</th><th>{{ __('Check-out') }}</th><th>{{ __('Hours') }}</th><th>{{ __('Late min.') }}</th><th>{{ __('Overtime') }}</th></tr></thead>
    <tbody>
    @foreach ($days as $d)
        @php($cls = ['absent' => 'absent', 'late' => 'late', 'day_off' => 'off', 'upcoming' => 'off'][$d['status']] ?? '')
        <tr class="{{ $cls }}">
            <td>{{ \Carbon\CarbonImmutable::parse($d['date'])->translatedFormat('D j') }}</td>
            <td>{{ match ($d['status']) {
                'present' => __('Present'), 'late' => __('Late'), 'absent' => __('Absent'), 'holiday' => __('Holiday').($d['holiday'] ? ' · '.$d['holiday'] : ''),
                'leave' => __('On leave'), 'day_off' => __('Day off'), default => '' } }}</td>
            <td>{{ $d['check_in'] ?? '' }}</td>
            <td>{{ $d['check_out'] ?? '' }}</td>
            <td>{{ $d['worked_minutes'] ? $h($d['worked_minutes']) : '' }}</td>
            <td>{{ $d['late_minutes'] ?: '' }}</td>
            <td>{{ $d['overtime_minutes'] ? $h($d['overtime_minutes']) : '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="muted">{{ __('Printed :date', ['date' => now()->format('Y-m-d H:i')]) }}</p>
</body>
</html>
