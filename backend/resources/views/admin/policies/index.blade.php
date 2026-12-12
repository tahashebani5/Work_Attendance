@extends('admin.layout')
@section('title', __('Selfie rules'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Selfie rules') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('How often the app asks for a selfie during work time, and how long the employee has to send it.') }}</span>
    </div>
    <a class="b1" href="{{ route('admin.policies.index') }}#ruleForm">{{ __('Add rule') }}</a>
</header>

<div class="cols">
    <section class="panel wide">
        <div class="scroll" style="border-top:0">
            <table class="t">
                <thead><tr><th>{{ __('Rule') }}</th><th>{{ __('Every') }}</th><th>{{ __('Time to respond') }}</th><th>{{ __('Random time') }}</th><th>{{ __('Employees') }}</th><th class="end"></th></tr></thead>
                <tbody>
                @forelse ($policies as $p)
                    <tr @if ($policy->id === $p->id) style="background:#F8FAFF" @endif>
                        <th scope="row"><b style="color:var(--text);font-weight:600">{{ $p->name }}</b>
                            @if ($p->is_default) <span class="pill bl">{{ __('Default') }}</span>@endif
                            @unless ($p->is_active) <span class="pill n">{{ __('Off') }}</span>@endunless</th>
                        <td>{{ __(':n min', ['n' => $p->interval_minutes]) }}</td>
                        <td>{{ __(':n min', ['n' => $p->response_minutes]) }}</td>
                        <td>{{ $p->randomize ? __('On') : __('Off') }}</td>
                        <td class="num">{{ $p->users_count + ($p->is_default ? $employeesWithoutRule : 0) }}</td>
                        <td class="end" style="white-space:nowrap">
                            <a class="b2 bs" href="{{ route('admin.policies.index', ['edit' => $p->id]) }}#ruleForm">{{ __('Edit') }}</a>
                            <form class="inline" method="POST" action="{{ route('admin.policies.destroy', $p) }}" onsubmit="return confirm('{{ __('Delete this rule?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Delete') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('No rules yet — no periodic selfies will be asked.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <form id="ruleForm" class="card narrow" method="POST" action="{{ $policy->exists ? route('admin.policies.update', $policy) : route('admin.policies.store') }}">
        @csrf
        @if ($policy->exists) @method('PUT') @endif
        <h2>{{ $policy->exists ? __('Edit rule · :name', ['name' => $policy->name]) : __('Add rule') }}</h2>
        <label class="f">{{ __('Rule name') }}<input name="name" value="{{ old('name', $policy->name) }}" required placeholder="{{ __('Standard') }}"></label>
        @php($interval = (int) old('interval_minutes', $policy->interval_minutes))
        <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
            <legend class="f" style="padding:0;margin-bottom:8px">{{ __('Ask for a selfie every') }}</legend>
            <div class="segs" id="intervalPresets">
                @foreach ([30, 60, 120] as $n)
                    <label><input type="radio" name="preset" value="{{ $n }}" @checked($interval === $n)><span>{{ __(':n min', ['n' => $n]) }}</span></label>
                @endforeach
                <label><input type="radio" name="preset" value="custom" @checked(! in_array($interval, [30, 60, 120]))><span>{{ __('Other') }}</span></label>
            </div>
            <label class="f" style="font-weight:400">
                <input type="number" id="interval" name="interval_minutes" min="5" max="720" value="{{ $interval }}" required aria-label="{{ __('Minutes between selfies') }}">
                <span class="help">{{ __('Minutes between selfies (5 – 720).') }}</span>
            </label>
        </fieldset>
        <label class="f">{{ __('Time to respond') }}
            <select name="response_minutes">
                @foreach ([2, 3, 5, 10, 15] as $n)<option value="{{ $n }}" @selected((int) old('response_minutes', $policy->response_minutes) === $n)>{{ __(':n minutes', ['n' => $n]) }}</option>@endforeach
            </select>
            <span class="help">{{ __('After this, the selfie is marked Missed.') }}</span></label>
        <label class="opt"><div><b>{{ __('Random time') }}</b><span>{{ __("Ask at a random moment inside each interval, so it can't be predicted.") }}</span></div>
            <input class="switch" type="checkbox" name="randomize" value="1" @checked(old('randomize', $policy->randomize))></label>
        <label class="opt"><div><b>{{ __('Default rule') }}</b><span>{{ __('Used for employees with no rule chosen.') }}</span></div>
            <input class="switch" type="checkbox" name="is_default" value="1" @checked(old('is_default', $policy->is_default))></label>
        <label class="opt"><div><b>{{ __('Active') }}</b><span>{{ __('Turn off to stop asking for selfies with this rule.') }}</span></div>
            <input class="switch" type="checkbox" name="is_active" value="1" @checked(old('is_active', $policy->is_active ?? true))></label>
        <div style="display:flex;gap:8px">
            <button class="b1" type="submit">{{ $policy->exists ? __('Save rule') : __('Add rule') }}</button>
            @if ($policy->exists)<a class="b2" href="{{ route('admin.policies.index') }}">{{ __('Cancel') }}</a>@endif
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('#intervalPresets input').forEach(r => r.addEventListener('change', () => {
    const box = document.getElementById('interval');
    if (r.value === 'custom') { box.focus(); } else { box.value = r.value; }
}));
</script>
@endpush
