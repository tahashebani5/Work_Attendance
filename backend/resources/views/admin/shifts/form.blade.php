@extends('admin.layout')
@section('title', $shift->exists ? 'Edit shift' : 'Add shift')

@section('content')
<h1>{{ $shift->exists ? 'Edit '.$shift->name : 'Add shift' }}</h1>

<form method="POST" action="{{ $shift->exists ? route('admin.shifts.update', $shift) : route('admin.shifts.store') }}">
    @csrf
    @if ($shift->exists) @method('PUT') @endif
    <div class="card">
        <div class="field"><label>Name</label><input type="text" name="name" value="{{ old('name', $shift->name) }}" required placeholder="Morning shift"></div>
        <div class="row">
            <div class="field"><label>Start time</label><input type="time" name="start_time" value="{{ old('start_time', substr((string) $shift->start_time, 0, 5)) }}" required></div>
            <div class="field"><label>End time</label><input type="time" name="end_time" value="{{ old('end_time', substr((string) $shift->end_time, 0, 5)) }}" required><div class="help">If the end is before the start, it's a night shift that ends the next day.</div></div>
            <div class="field"><label>Grace period (minutes)</label><input type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $shift->grace_minutes) }}" required><div class="help">Arriving within this time is not counted as late.</div></div>
        </div>
        <label>Work days</label>
        <div style="display:flex; gap:16px; flex-wrap:wrap">
            @foreach (\App\Models\Shift::DAY_NAMES as $num => $day)
                <label class="check"><input type="checkbox" name="work_days[]" value="{{ $num }}" @checked(in_array($num, old('work_days', $shift->work_days ?? [])))> {{ $day }}</label>
            @endforeach
        </div>
    </div>
    <button class="btn primary">Save</button>
    <a class="btn" href="{{ route('admin.shifts.index') }}">Cancel</a>
</form>
@endsection
