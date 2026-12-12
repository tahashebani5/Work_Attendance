@extends('admin.layout')
@section('title', $policy->exists ? 'Edit selfie rule' : 'Add selfie rule')

@section('content')
<h1>{{ $policy->exists ? 'Edit '.$policy->name : 'Add selfie rule' }}</h1>

<form method="POST" action="{{ $policy->exists ? route('admin.policies.update', $policy) : route('admin.policies.store') }}">
    @csrf
    @if ($policy->exists) @method('PUT') @endif
    <div class="card">
        <div class="field"><label>Name</label><input type="text" name="name" value="{{ old('name', $policy->name) }}" required placeholder="Every hour"></div>
        <div class="row">
            <div class="field"><label>Ask for a selfie every (minutes)</label>
                <input type="number" name="interval_minutes" min="5" max="720" value="{{ old('interval_minutes', $policy->interval_minutes) }}" required list="intervals">
                <datalist id="intervals"><option value="30"><option value="60"><option value="90"><option value="120"><option value="180"></datalist>
                <div class="help">30 = every half hour, 60 = every hour, 120 = every 2 hours.</div></div>
            <div class="field"><label>Time to respond (minutes)</label><input type="number" name="response_minutes" min="1" max="60" value="{{ old('response_minutes', $policy->response_minutes) }}" required><div class="help">After this the selfie is marked as missed.</div></div>
        </div>
        <label class="check"><input type="checkbox" name="randomize" value="1" @checked(old('randomize', $policy->randomize))> Random time inside each interval (recommended — employees can't prepare)</label>
        <label class="check"><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $policy->is_default))> Default rule for employees without their own rule</label>
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $policy->is_active ?? true))> Active</label>
    </div>
    <button class="btn primary">Save</button>
    <a class="btn" href="{{ route('admin.policies.index') }}">Cancel</a>
</form>
@endsection
