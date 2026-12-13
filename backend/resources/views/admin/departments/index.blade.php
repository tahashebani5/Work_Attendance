@extends('admin.layout')
@section('title', __('Departments'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Departments') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('A department manager can sign in to this panel and sees only their own department: its dashboard, requests, area exits, selfies and reports.') }}</span>
    </div>
    <a class="b1" href="{{ route('admin.departments.index') }}#deptForm">{{ __('Add department') }}</a>
</header>

<div class="cols">
    <section class="panel wide">
        <div class="scroll" style="border-top:0">
            <table class="t">
                <thead><tr><th>{{ __('Department') }}</th><th>{{ __('Manager') }}</th><th>{{ __('Employees') }}</th><th class="end"></th></tr></thead>
                <tbody>
                @forelse ($departments as $d)
                    <tr @if ($department->id === $d->id) style="background:#F8FAFF" @endif>
                        <th scope="row"><b style="color:var(--text);font-weight:600">{{ $d->name }}</b></th>
                        <td>{{ $d->manager?->name ?? '—' }}</td>
                        <td class="num">{{ $d->users_count }}</td>
                        <td class="end" style="white-space:nowrap">
                            <a class="b2 bs" href="{{ route('admin.departments.index', ['edit' => $d->id]) }}#deptForm">{{ __('Edit') }}</a>
                            <form class="inline" method="POST" action="{{ route('admin.departments.destroy', $d) }}" onsubmit="return confirm('{{ __('Delete this department? Its employees will have no department.') }}')">@csrf @method('DELETE')<button class="b2 bs danger">{{ __('Delete') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">{{ __('No departments yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <form id="deptForm" class="card narrow" method="POST" action="{{ $department->exists ? route('admin.departments.update', $department) : route('admin.departments.store') }}">
        @csrf
        @if ($department->exists) @method('PUT') @endif
        <h2>{{ $department->exists ? __('Edit department · :name', ['name' => $department->name]) : __('Add department') }}</h2>
        <label class="f">{{ __('Name') }}<input name="name" value="{{ old('name', $department->name) }}" required maxlength="191" placeholder="{{ __('Finance') }}"></label>
        <label class="f">{{ __('Manager') }}
            <select name="manager_id"><option value="">{{ __('— none —') }}</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected((string) old('manager_id', $department->manager_id) === (string) $e->id)>{{ $e->name }}{{ $e->employee_code ? ' · '.$e->employee_code : '' }}</option>@endforeach
            </select>
            <span class="help">{{ __('The manager signs in here with their own email and password, and gets alerts on the phone when someone in the department stays outside the area or sends a request.') }}</span></label>
        <div style="display:flex;gap:8px">
            <button class="b1" type="submit">{{ $department->exists ? __('Save department') : __('Add department') }}</button>
            @if ($department->exists)<a class="b2" href="{{ route('admin.departments.index') }}">{{ __('Cancel') }}</a>@endif
        </div>
    </form>
</div>
@endsection
