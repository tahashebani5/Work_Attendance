@extends('admin.layout')
@section('title', $employee->exists ? __('Edit employee') : __('Add employee'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <nav class="crumb" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('admin.employees.index') }}">{{ __('Employees') }}</a> / {{ $employee->exists ? __('Edit employee') : __('Add employee') }}</nav>
        <h1>{{ $employee->exists ? $employee->name : __('New employee') }}</h1>
        @if ($employee->exists)
            <span class="sub" style="font-size:13px">{{ collect([$employee->employee_code, $employee->job_title, __('added :date', ['date' => $employee->created_at->translatedFormat('j M Y')])])->filter()->join(' · ') }}</span>
        @endif
    </div>
    <div class="tools">
        <a class="b2" href="{{ route('admin.employees.index') }}">{{ __('Cancel') }}</a>
        <button class="b1" type="submit" form="employeeForm">{{ $employee->exists ? __('Save changes') : __('Create employee') }}</button>
    </div>
</header>

<form id="employeeForm" method="POST" enctype="multipart/form-data" action="{{ $employee->exists ? route('admin.employees.update', $employee) : route('admin.employees.store') }}" class="cols">
    @csrf
    @if ($employee->exists) @method('PUT') @endif

    <div class="wide" style="display:flex;flex-direction:column;gap:16px">
        <section class="card">
            <div><h2>{{ __('Personal info') }}</h2><span class="hint">{{ __('The email and password are what the employee uses to sign in to the app.') }}</span></div>
            <div class="grid2">
                <label class="f">{{ __('Full name') }}<input name="name" value="{{ old('name', $employee->name) }}" required></label>
                <label class="f">{{ __('Employee code') }}<input name="employee_code" value="{{ old('employee_code', $employee->employee_code) }}"><span class="help">{{ __('Can be used instead of email to sign in.') }}</span></label>
                <label class="f">{{ __('Email') }}<input type="email" name="email" value="{{ old('email', $employee->email) }}" required></label>
                <label class="f">{{ __('Password') }}<input type="password" name="password" {{ $employee->exists ? '' : 'required' }} autocomplete="new-password">
                    <span class="help">{{ $employee->exists ? __('Leave empty to keep the current password') : __('At least 6 characters') }}</span></label>
                <label class="f">{{ __('Phone number') }}<input type="tel" name="phone" value="{{ old('phone', $employee->phone) }}"></label>
                <label class="f">{{ __('Department') }}
                    <select name="department_id"><option value="">{{ __('— none —') }}</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $employee->department_id) == $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                    @if ($departments->isEmpty())<span class="help"><a href="{{ route('admin.departments.index') }}">{{ __('Create departments') }}</a></span>@endif</label>
                <label class="f">{{ __('Job title') }}<input name="job_title" value="{{ old('job_title', $employee->job_title) }}"></label>
                <label class="f">{{ __('Annual leave days per year') }}<input type="number" name="annual_leave_days" min="0" max="365" value="{{ old('annual_leave_days', $employee->annual_leave_days ?? 21) }}" required></label>
            </div>
        </section>

        <section class="card">
            <div><h2>{{ __('Reference photo') }}</h2><span class="hint">{{ __('A clear photo of the face, looking at the camera. Every selfie is compared with it when face matching is turned on.') }}</span></div>
            <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
                @if ($employee->face_photo_path)
                    <img src="{{ route('admin.photo', ['path' => $employee->face_photo_path]) }}" alt="{{ __('Reference photo') }}" style="width:96px;height:96px;object-fit:cover;border-radius:12px;border:1px solid var(--line)">
                @else
                    <div class="muted" style="width:96px;height:96px;border:1px dashed var(--input);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:12px;text-align:center">{{ __('No photo') }}</div>
                @endif
                <label class="f" style="flex:1;min-width:220px">{{ $employee->face_photo_path ? __('Replace photo') : __('Upload photo') }}
                    <input type="file" name="face_photo" accept="image/*" style="height:auto;padding:8px">
                    <span class="help">{{ __('JPG or PNG, up to 5 MB.') }}</span></label>
            </div>
        </section>

        <section class="card">
            <div><h2>{{ __('Assignment') }}</h2><span class="hint">{{ __('Where and when this employee works, and how often we ask for a selfie.') }}</span></div>
            <div class="grid2">
                <label class="f">{{ __('Work area') }}
                    <select name="work_location_id"><option value="">{{ __('— none —') }}</option>
                        @foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('work_location_id', $employee->work_location_id) == $l->id)>{{ $l->name }}</option>@endforeach
                    </select></label>
                <label class="f">{{ __('Shift') }}
                    <select name="shift_id"><option value="">{{ __('— none —') }}</option>
                        @foreach ($shifts as $s)<option value="{{ $s->id }}" @selected(old('shift_id', $employee->shift_id) == $s->id)>{{ $s->label() }}</option>@endforeach
                    </select></label>
                <label class="f">{{ __('Selfie rule') }}
                    <select name="selfie_policy_id"><option value="">{{ __('Use the default rule') }}</option>
                        @foreach ($policies as $p)<option value="{{ $p->id }}" @selected(old('selfie_policy_id', $employee->selfie_policy_id) == $p->id)>{{ $p->name }} · {{ __('every :n min', ['n' => $p->interval_minutes]) }}</option>@endforeach
                    </select></label>
                @php($photo = old('check_in_photo', $employee->check_in_photo))
                <label class="f">{{ __('Photo at check-in') }}
                    <select name="check_in_photo"><option value="">{{ __('Follow default') }}</option>
                        <option value="required" @selected($photo === 'required')>{{ __('Required') }}</option>
                        <option value="off" @selected($photo === 'off')>{{ __('Off') }}</option>
                    </select></label>
                @php($kind = old('check_in_photo_kind', $employee->check_in_photo_kind))
                <label class="f">{{ __('Photo kind') }}
                    <select name="check_in_photo_kind"><option value="">{{ __('Follow default') }}</option>
                        <option value="selfie" @selected($kind === 'selfie')>{{ __('Selfie') }}</option>
                        <option value="office" @selected($kind === 'office')>{{ __('Office photo') }}</option>
                    </select></label>
            </div>
        </section>
    </div>

    <div class="narrow" style="display:flex;flex-direction:column;gap:16px">
        <section class="card">
            <h2>{{ __('Options') }}</h2>
            <label class="opt"><div><b>{{ __('No periodic selfies') }}</b><span>{{ __('Only the check-in and check-out selfies are asked.') }}</span></div>
                <input class="switch" type="checkbox" name="selfie_exempt" value="1" @checked(old('selfie_exempt', $employee->selfie_exempt))></label>
            <label class="opt"><div><b>{{ __("Don't alert when leaving the area") }}</b><span>{{ __('For drivers and field staff. No reason is asked.') }}</span></div>
                <input class="switch" type="checkbox" name="tracking_exempt" value="1" @checked(old('tracking_exempt', $employee->tracking_exempt))></label>
            <label class="opt"><div><b>{{ __('Account active') }}</b><span>{{ __('Turn off to block sign-in without deleting history.') }}</span></div>
                <input class="switch" type="checkbox" name="is_active" value="1" @checked(old('is_active', $employee->is_active ?? true))></label>
        </section>
    </div>
</form>

@if ($employee->exists)
<section class="card" id="on-behalf">
    <div><h2>{{ __('Record attendance on behalf') }}</h2><span class="hint">{{ __('Only for exceptional cases. The reason, the time and your name are kept in the permanent log.') }}</span></div>
    <form method="POST" action="{{ route('admin.on-behalf.store', $employee) }}" class="grid2" style="align-items:end">
        @csrf
        <label class="f">{{ __('Action') }}<select name="action" required>
            <option value="check_in" @selected(old('action') === 'check_in')>{{ __('Check-in') }}</option>
            <option value="check_out" @selected(old('action') === 'check_out')>{{ __('Check-out') }}</option>
        </select></label>
        <label class="f">{{ __('Time') }}<input type="datetime-local" name="at" value="{{ old('at') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
            <span class="help">{{ __('Leave empty: now.') }}</span></label>
        <label class="f" style="grid-column:1/-1">{{ __('Reason') }}<textarea name="reason" required minlength="10" maxlength="1000" rows="2">{{ old('reason') }}</textarea></label>
        <div><button class="b1" type="submit" onclick="return confirm('{{ __('Record this on behalf of the employee?') }}')">{{ __('Record') }}</button></div>
    </form>
</section>

<section class="card">
    <div><h2>{{ __('Phones') }}</h2><span class="hint">{{ __('The employee can only check in from an approved phone.') }}</span></div>
    <div class="scroll" style="border:1px solid var(--line);border-radius:10px">
        <table class="t">
            <thead><tr><th>{{ __('Phone') }}</th><th>{{ __('Platform') }}</th><th>{{ __('App') }}</th><th>{{ __('Last seen') }}</th><th>{{ __('Status') }}</th><th class="end"></th></tr></thead>
            <tbody>
            @forelse ($employee->devices as $d)
                <tr>
                    <td><b style="color:var(--text);font-weight:600">{{ $d->model ?? '—' }}</b><div class="sub">{{ \Illuminate\Support\Str::limit($d->device_uid, 18) }}</div></td>
                    <td>{{ $d->platform ?? '—' }}</td>
                    <td>{{ $d->app_version ?? '—' }}</td>
                    <td>{{ $d->last_seen_at?->diffForHumans() ?? '—' }}</td>
                    <td>@if ($d->is_approved)<span class="pill g"><i></i>{{ __('Approved') }}</span>@else<span class="pill o"><i></i>{{ __('Waiting for approval') }}</span>@endif
                        @if ($d->is_rooted)<span class="pill r" title="{{ __('The phone is rooted or jailbroken: security checks can be bypassed on it.') }}"><i></i>{{ __('Rooted') }}</span>@endif
                        @if ($d->is_emulator)<span class="pill r"><i></i>{{ __('Emulator') }}</span>@endif</td>
                    <td class="end" style="white-space:nowrap">
                        @unless ($d->is_approved)
                            <form class="inline" method="POST" action="{{ route('admin.devices.approve', $d) }}">@csrf<button class="b1 bs">{{ __('Approve') }}</button></form>
                        @endunless
                        <form class="inline" method="POST" action="{{ route('admin.devices.destroy', $d) }}" onsubmit="return confirm('{{ __('Remove this phone?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Remove') }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('The employee has not signed in on a phone yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card" id="schedule">
    <div><h2>{{ __('Shift schedule') }}</h2><span class="hint">{{ __('For rotations: between these dates the employee works this shift (and area) instead of the default ones above.') }}</span></div>
    <div class="scroll" style="border:1px solid var(--line);border-radius:10px">
        <table class="t">
            <thead><tr><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Shift') }}</th><th>{{ __('Work area') }}</th><th>{{ __('Note') }}</th><th class="end"></th></tr></thead>
            <tbody>
            @forelse ($employee->shiftAssignments->sortByDesc('starts_on') as $a)
                <tr @if ($a->covers(today())) style="background:#F8FAFF" @endif>
                    <td>{{ $a->starts_on->format('Y-m-d') }}</td>
                    <td>{{ $a->ends_on?->format('Y-m-d') ?? __('Until changed') }}</td>
                    <td>{{ $a->shift?->label() }}</td>
                    <td>{{ $a->workLocation?->name ?? __('Default area') }}</td>
                    <td>{{ $a->note ?? '' }} @if ($a->covers(today()))<span class="pill bl">{{ __('Today') }}</span>@endif</td>
                    <td class="end"><form class="inline" method="POST" action="{{ route('admin.assignments.destroy', $a) }}" onsubmit="return confirm('{{ __('Remove this schedule?') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Remove') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('No dated shifts. The default shift is used every day.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <form method="POST" action="{{ route('admin.assignments.store', $employee) }}" class="grid2" style="align-items:end">
        @csrf
        <label class="f">{{ __('From') }}<input type="date" name="starts_on" required></label>
        <label class="f">{{ __('To') }}<input type="date" name="ends_on"><span class="help">{{ __('Leave empty: until changed.') }}</span></label>
        <label class="f">{{ __('Shift') }}<select name="shift_id" required>@foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->label() }}</option>@endforeach</select></label>
        <label class="f">{{ __('Work area') }}<select name="work_location_id"><option value="">{{ __('Default area') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></label>
        <label class="f">{{ __('Note') }}<input name="note" maxlength="191" placeholder="{{ __('Night rotation') }}"></label>
        <div><button class="b1" type="submit">{{ __('Add to schedule') }}</button></div>
    </form>
</section>
@endif
@endsection
