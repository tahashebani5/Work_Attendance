<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: sans-serif; font-size: 9.5pt; color: #0F172A; }
    h1 { font-size: 15pt; margin: 0 0 2pt; }
    .sub { color: #475569; font-size: 9pt; margin-bottom: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #EEF2F7; text-align: {{ app()->getLocale() === 'ar' ? 'right' : 'left' }}; font-weight: bold; }
    th, td { border: 0.5pt solid #CBD5E1; padding: 4pt 5pt; }
    tr:nth-child(even) td { background: #F8FAFC; }
    .foot { margin-top: 8pt; color: #64748B; font-size: 8pt; }
</style>
</head>
<body>
    <h1>{{ $title }}</h1>
    @if ($subtitle)<div class="sub">{{ $subtitle }}</div>@endif
    <table>
        <thead><tr>@foreach ($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($rows as $row)
            <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
        @endforeach
        </tbody>
    </table>
    <div class="foot">{{ config('app.name') }} · {{ __('Printed :date', ['date' => now()->format('Y-m-d H:i')]) }}</div>
</body>
</html>
