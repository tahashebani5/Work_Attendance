@extends('admin.layout')
@section('title', __('Employees'))

@section('content')
@php($isAdmin = auth()->user()->isAdmin())
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Employees') }}</h1>
        <span class="sub" style="font-size:13px">{{ __(':total employees · :active active · :disabled disabled', ['total' => $total, 'active' => $active, 'disabled' => $total - $active]) }}</span>
    </div>
    <div class="tools">
        @if ($isAdmin)
        <a class="b1" href="{{ route('admin.employees.create') }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
            {{ __('Add employee') }}
        </a>
        @endif
    </div>
</header>

@if ($total === 0)
    <section class="card empty">
        <svg width="120" height="96" viewBox="0 0 120 96" aria-hidden="true">
            <rect x="8" y="14" width="104" height="70" rx="10" fill="#F1F4F8" stroke="#D5DBE5"></rect>
            <circle cx="44" cy="42" r="11" fill="#FFFFFF" stroke="#94A3B8" stroke-width="2"></circle>
            <path d="M26 70a18 18 0 0 1 36 0" fill="none" stroke="#94A3B8" stroke-width="2"></path>
            <path d="M72 40h26M72 52h18" stroke="#CBD5E1" stroke-width="4" stroke-linecap="round"></path>
            <circle cx="96" cy="20" r="14" fill="#0B6B5C"></circle><path d="M96 13v14M89 20h14" stroke="#fff" stroke-width="2.5" stroke-linecap="round"></path>
        </svg>
        <div>
            <h2>{{ __('No employees yet') }}</h2>
            <p style="margin-top:8px">{{ __('Add your team so they can sign in to the mobile app and check in from their work area.') }}</p>
        </div>
        @if ($isAdmin)<a class="b1" href="{{ route('admin.employees.create') }}">{{ __('Add first employee') }}</a>@endif
        <div class="check">
            <span class="sub" style="font-weight:600;text-transform:uppercase;letter-spacing:.05em">{{ __('Setup checklist') }}</span>
            <div class="step">
                <span class="dot {{ $hasLocation ? 'done' : 'next' }}">{{ $hasLocation ? '✓' : '1' }}</span>
                <span>{{ __('Create a work area') }}</span>
                @if ($hasLocation)<span class="sub">{{ __('Done') }}</span>@else<a href="{{ route('admin.locations.create') }}">{{ __('Next step') }}</a>@endif
            </div>
            <div class="step">
                <span class="dot {{ $hasShift ? 'done' : 'next' }}">{{ $hasShift ? '✓' : '2' }}</span>
                <span>{{ __('Create a shift') }}</span>
                @if ($hasShift)<span class="sub">{{ __('Done') }}</span>@else<a href="{{ route('admin.shifts.create') }}">{{ __('Next step') }}</a>@endif
            </div>
            <div class="step">
                <span class="dot next">3</span>
                <span>{{ __('Add employees') }}</span>
                <a href="{{ route('admin.employees.create') }}">{{ __('Next step') }}</a>
            </div>
        </div>
    </section>
@else
    @foreach ($pendingDevices as $d)
        <div class="notice">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0B6B5C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"></rect><path d="M11 18h2"></path></svg>
            <span class="txt"><strong>{{ __('A phone is waiting for approval.') }}</strong>
                {{ __(':name signed in from a new :model. They can\'t check in until you approve it.', ['name' => $d->user->name, 'model' => $d->model ?? $d->platform ?? __('phone')]) }}</span>
            <form class="inline" method="POST" action="{{ route('admin.devices.approve', $d) }}">@csrf<button class="b1 bs">{{ __('Approve phone') }}</button></form>
        </div>
    @endforeach

    <section class="panel">
        <form method="GET" class="bar" style="justify-content:flex-start">
            <label class="search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5B6474" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4.3-4.3"></path></svg>
                <input type="search" name="q" value="{{ request('q') }}" aria-label="{{ __('Search employees') }}" placeholder="{{ __('Search by name, email or code') }}">
            </label>
            <select class="sel" name="area" aria-label="{{ __('Work area') }}" onchange="this.form.submit()">
                <option value="">{{ __('All work areas') }}</option>
                @foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('area') == $l->id)>{{ $l->name }}</option>@endforeach
            </select>
            <select class="sel" name="shift" aria-label="{{ __('Shift') }}" onchange="this.form.submit()">
                <option value="">{{ __('All shifts') }}</option>
                @foreach ($shifts as $s)<option value="{{ $s->id }}" @selected(request('shift') == $s->id)>{{ $s->name }}</option>@endforeach
            </select>
            <select class="sel" name="status" aria-label="{{ __('Status') }}" onchange="this.form.submit()">
                <option value="">{{ __('Active and disabled') }}</option>
                <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                <option value="disabled" @selected(request('status') === 'disabled')>{{ __('Disabled') }}</option>
            </select>
            <span style="flex:1"></span>
            <span class="sub">{{ __('Rows per page') }}</span>
            <select class="sel" name="per_page" style="min-width:80px" aria-label="{{ __('Rows per page') }}" onchange="this.form.submit()">
                @foreach ([25, 50, 100] as $n)<option @selected($perPage === $n)>{{ $n }}</option>@endforeach
            </select>
        </form>
        @if ($isAdmin)
        <form id="bulkPhoto" method="POST" action="{{ route('admin.employees.photo-rule') }}" class="bar" style="justify-content:flex-start;flex-wrap:wrap">
            @csrf
            <b style="font-size:13px">{{ __('Photo at check-in for the selected employees') }}</b>
            <select name="check_in_photo" aria-label="{{ __('Photo at check-in') }}"><option value="default">{{ __('Follow default') }}</option><option value="required">{{ __('Required') }}</option><option value="off">{{ __('Off') }}</option></select>
            <select name="check_in_photo_kind" aria-label="{{ __('Photo kind') }}"><option value="default">{{ __('Follow default') }}</option><option value="selfie">{{ __('Selfie') }}</option><option value="office">{{ __('Office photo') }}</option></select>
            <input name="reason" required minlength="10" maxlength="1000" placeholder="{{ __('Reason for the change') }}" style="flex:1;min-width:220px">
            <button class="b1 bs" type="submit">{{ __('Apply') }}</button>
        </form>
        @endif
        <div class="scroll">
            <table class="t" style="min-width:1000px">
                <thead><tr>
                    @if ($isAdmin)<th scope="col" style="width:32px"><input type="checkbox" aria-label="{{ __('Select all') }}" onclick="document.querySelectorAll('input[form=bulkPhoto][name=\'employee_ids[]\']').forEach(c => c.checked = this.checked)"></th>@endif
                    <th scope="col">{{ __('Employee') }}</th>
                    <th scope="col">{{ __('Code') }}</th>
                    <th scope="col">{{ __('Work area') }}</th>
                    <th scope="col">{{ __('Shift') }}</th>
                    <th scope="col">{{ __('Selfie rule') }}</th>
                    <th scope="col">{{ __('Phone') }}</th>
                    <th scope="col">{{ __('Account') }}</th>
                    <th scope="col" class="end"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">{{ __('Actions') }}</span></th>
                </tr></thead>
                <tbody>
                @forelse ($employees as $e)
                    <tr>
                        @if ($isAdmin)<td><input type="checkbox" form="bulkPhoto" name="employee_ids[]" value="{{ $e->id }}" aria-label="{{ __('Select :name', ['name' => $e->name]) }}"></td>@endif
                        <th scope="row"><b style="color:var(--text);font-weight:600;display:block">{{ $e->name }}</b><span class="sub">{{ collect([$e->email, $e->department?->name])->filter()->join(' · ') }}</span></th>
                        <td class="num">{{ $e->employee_code ?? '—' }}</td>
                        <td>{{ $e->workLocation?->name ?? '—' }}</td>
                        <td>{{ $e->shift?->name ?? '—' }}</td>
                        <td>{{ $e->selfie_exempt ? __('No periodic selfies') : ($e->selfiePolicy ? __('Every :n min', ['n' => $e->selfiePolicy->interval_minutes]) : __('Default rule')) }}
                            @php($rule = $e->checkInPhotoRule())
                            <span class="pill {{ $rule ? 'bl' : 'n' }}" title="{{ __('Photo at check-in') }}"><i></i>{{ match ($rule) { 'selfie' => __('Selfie'), 'office' => __('Office photo'), default => __('No photo') } }}</span></td>
                        <td>
                            @forelse ($e->devices as $d)
                                <div style="display:flex;align-items:center;gap:10px;justify-content:space-between">
                                    <div><span style="display:block">{{ $d->model ?? $d->platform ?? __('Phone') }}</span>
                                        <span class="sub" style="{{ $d->is_approved ? '' : 'color:var(--orange);font-weight:600' }}">{{ $d->is_approved ? __('Approved') : __('Waiting for approval') }}</span></div>
                                    @if (! $d->is_approved && $isAdmin)
                                        <form class="inline" method="POST" action="{{ route('admin.devices.approve', $d) }}">@csrf<button class="b1 bs">{{ __('Approve') }}</button></form>
                                    @endif
                                </div>
                            @empty
                                <span class="sub">{{ __('Not signed in yet') }}</span>
                            @endforelse
                        </td>
                        <td>@if ($e->is_active)<span class="pill g"><i></i>{{ __('Active') }}</span>@else<span class="pill n"><i></i>{{ __('Disabled') }}</span>@endif</td>
                        <td class="end">@if ($isAdmin)<a class="b2 bs" href="{{ route('admin.employees.edit', $e) }}">{{ __('Edit') }}</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $isAdmin ? 9 : 8 }}" class="muted">{{ __('No employees match these filters.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($employees->hasPages())<div class="pagination">{{ $employees->links() }}</div>@endif
    </section>
@endif
@endsection
