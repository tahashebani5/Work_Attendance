@php $editing = isset($shift['id']); $days = old('work_days', $shift['work_days']); @endphp
@extends('layouts.app')
@section('title', 'الدوامات')
@section('crumb', 'أوقات العمل وأيامه وفترة السماح قبل احتساب التأخير')

@section('content')
<div class="grid g-side">
    <div class="card">
        @if (empty($shifts))
            <x-empty title="لا توجد دوامات" icon="clock"/>
        @else
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>الدوام</th><th>الوقت</th><th>السماح</th><th>أيام العمل</th><th>الموظفون</th><th></th></tr></thead>
            <tbody>
            @foreach ($shifts as $s)
                <tr @if (($shift['id'] ?? null) === $s['id']) style="background:var(--gold-soft)" @endif>
                    <td class="bold">{{ $s['name'] }}</td>
                    <td class="num"><span class="ltr">{{ $s['start_time'] }} – {{ $s['end_time'] }}</span></td>
                    <td>{{ $s['grace_minutes'] }} د</td>
                    <td class="small">{{ collect(\App\Support\Labels::DAYS)->only($s['work_days'])->implode('، ') }}</td>
                    <td class="num">{{ $s['users_count'] }}</td>
                    <td class="nowrap">
                        <a class="btn xs" href="{{ route('shifts.index', ['edit' => $s['id']]) }}"><x-icon name="edit"/></a>
                        <form class="inline" method="POST" action="{{ route('shifts.destroy', $s['id']) }}" data-confirm="حذف الدوام؟ الموظفون عليه سيبقون بدون دوام.">@csrf @method('DELETE')<button class="btn xs red"><x-icon name="trash"/></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>

    <form class="card" method="POST" action="{{ $editing ? route('shifts.update', $shift['id']) : route('shifts.store') }}">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="card-h"><h2>{{ $editing ? 'تعديل: '.$shift['name'] : 'دوام جديد' }}</h2>@if ($editing)<a class="btn xs ghost end" href="{{ route('shifts.index') }}">جديد</a>@endif</div>
        <div class="card-b stack">
            <div class="field"><label>الاسم</label><input class="input" name="name" value="{{ old('name', $shift['name']) }}" required placeholder="الدوام الصباحي"><x-field-error name="name"/></div>
            <div class="form-grid">
                <div class="field"><label>يبدأ</label><input class="input" type="time" name="start_time" value="{{ old('start_time', $shift['start_time']) }}" required><x-field-error name="start_time"/></div>
                <div class="field"><label>ينتهي</label><input class="input" type="time" name="end_time" value="{{ old('end_time', $shift['end_time']) }}" required><x-field-error name="end_time"/></div>
            </div>
            <div class="field"><label>دقائق السماح</label><input class="input" type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $shift['grace_minutes']) }}" required>
                <div class="hint">الحضور بعد بداية الدوام + هذه الدقائق يُحسب تأخيرًا.</div></div>
            <div class="field"><label>أيام العمل</label>
                <div class="days">
                    @foreach (\App\Support\Labels::DAYS as $n => $d)
                        <label><input type="checkbox" name="work_days[]" value="{{ $n }}" @checked(in_array($n, array_map('intval', (array) $days)))><span>{{ $d }}</span></label>
                    @endforeach
                </div>
                <x-field-error name="work_days"/>
            </div>
        </div>
        <div class="card-f"><button class="btn primary">{{ $editing ? 'حفظ' : 'إضافة' }}</button></div>
    </form>
</div>
@endsection
