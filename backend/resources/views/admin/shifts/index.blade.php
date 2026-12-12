@extends('admin.layout')
@section('title', __('Shifts'))

@section('content')
@php($days = [7 => __('Su'), 1 => __('Mo'), 2 => __('Tu'), 3 => __('We'), 4 => __('Th'), 5 => __('Fr'), 6 => __('Sa')])
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Shifts') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('When employees are expected to work. Late = after start time + grace minutes.') }}</span>
    </div>
    <a class="b1" href="{{ route('admin.shifts.index') }}#shiftForm">{{ __('Add shift') }}</a>
</header>

<div class="cols">
    <section class="panel wide">
        <div class="scroll" style="border-top:0">
            <table class="t">
                <thead><tr><th>{{ __('Shift') }}</th><th>{{ __('Time') }}</th><th>{{ __('Grace') }}</th><th>{{ __('Work days') }}</th><th>{{ __('Employees') }}</th><th class="end"></th></tr></thead>
                <tbody>
                @forelse ($shifts as $s)
                    <tr @if ($shift->id === $s->id) style="background:#F8FAFF" @endif>
                        <th scope="row"><b style="color:var(--text);font-weight:600">{{ $s->name }}</b></th>
                        <td class="num" style="white-space:nowrap">{{ substr($s->start_time, 0, 5) }} – {{ substr($s->end_time, 0, 5) }}{{ $s->end_time <= $s->start_time ? ' '.__('+1 day') : '' }}</td>
                        <td>{{ __(':n min', ['n' => $s->grace_minutes]) }}</td>
                        <td style="white-space:nowrap">@foreach ($days as $num => $d)<span class="d {{ in_array($num, $s->work_days ?? []) ? 'on' : 'off' }}">{{ $d }}</span>@endforeach</td>
                        <td class="num">{{ $s->users_count }}</td>
                        <td class="end" style="white-space:nowrap">
                            <a class="b2 bs" href="{{ route('admin.shifts.index', ['edit' => $s->id]) }}#shiftForm">{{ __('Edit') }}</a>
                            <form class="inline" method="POST" action="{{ route('admin.shifts.destroy', $s) }}" onsubmit="return confirm('{{ __('Delete this shift?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Delete') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('No shifts yet. Add the first one with the form.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <form id="shiftForm" class="card narrow" method="POST" action="{{ $shift->exists ? route('admin.shifts.update', $shift) : route('admin.shifts.store') }}">
        @csrf
        @if ($shift->exists) @method('PUT') @endif
        <div><h2>{{ $shift->exists ? __('Edit shift') : __('Add shift') }}</h2>
            @if ($shift->exists)<span class="hint">{{ __('Changes apply to the next check-in.') }}</span>@endif</div>
        <label class="f">{{ __('Shift name') }}<input name="name" value="{{ old('name', $shift->name) }}" required placeholder="{{ __('Morning') }}"></label>
        <div class="grid2" style="grid-template-columns:1fr 1fr">
            <label class="f">{{ __('Start time') }}<input type="time" name="start_time" value="{{ old('start_time', substr((string) $shift->start_time, 0, 5)) }}" required></label>
            <label class="f">{{ __('End time') }}<input type="time" name="end_time" value="{{ old('end_time', substr((string) $shift->end_time, 0, 5)) }}" required></label>
        </div>
        <label class="f">{{ __('Grace minutes') }}<input type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $shift->grace_minutes) }}" required>
            <span class="help">{{ __('Arriving within this time after the start is not counted as late. If the end is before the start, the shift ends the next day.') }}</span></label>
        <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
            <legend class="f" style="padding:0;margin-bottom:8px">{{ __('Work days') }}</legend>
            <div class="segs">
                @foreach ($days as $num => $d)
                    <label><input type="checkbox" name="work_days[]" value="{{ $num }}" @checked(in_array($num, old('work_days', $shift->work_days ?? [])))><span>{{ $d }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <div style="display:flex;gap:8px">
            <button class="b1" type="submit">{{ $shift->exists ? __('Save shift') : __('Add shift') }}</button>
            @if ($shift->exists)<a class="b2" href="{{ route('admin.shifts.index') }}">{{ __('Cancel') }}</a>@endif
        </div>
    </form>
</div>
@endsection
