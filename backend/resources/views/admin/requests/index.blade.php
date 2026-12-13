@extends('admin.layout')
@section('title', __('Requests'))

@php($types = \App\Support\EmployeeRequestLabels::TYPES)
@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Requests') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Leave, short permissions, field work and attendance corrections sent from the app.') }}</span>
    </div>
    <form method="GET" class="tools">
        <input type="hidden" name="status" value="{{ $status }}">
        <label class="fl">{{ __('Type') }}
            <select name="type" onchange="this.form.submit()">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ __($label) }}</option>@endforeach
            </select></label>
        <label class="fl">{{ __('Employee') }}
            <select name="user_id" onchange="this.form.submit()">
                <option value="">{{ __('All employees') }}</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('user_id') == $e->id)>{{ $e->name }}</option>@endforeach
            </select></label>
        @if (request()->hasAny(['type', 'user_id']))<a class="b2" href="{{ route('admin.requests.index', ['status' => $status]) }}">{{ __('Clear filters') }}</a>@endif
    </form>
</header>

<nav class="tabs" aria-label="{{ __('Request status') }}">
    @foreach (['pending' => __('To review'), 'approved' => __('Approved'), 'rejected' => __('Rejected'), 'cancelled' => __('Cancelled'), 'all' => __('All')] as $key => $label)
        <a class="tab {{ $status === $key ? 'on' : '' }}" href="{{ route('admin.requests.index', array_merge(request()->only('type', 'user_id'), ['status' => $key])) }}" @if ($status === $key) aria-current="page" @endif>
            {{ $label }} <span class="c">{{ $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0) }}</span>
        </a>
    @endforeach
</nav>

<section class="panel">
    <div class="scroll" style="border-top:0">
        <table class="t" style="min-width:1000px">
            <thead><tr>
                <th style="width:18%">{{ __('Employee') }}</th><th>{{ __('Request') }}</th><th>{{ __('When') }}</th>
                <th style="width:28%">{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th style="width:22%">{{ __('Decision') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($items as $r)
                <tr>
                    <th scope="row"><b style="color:var(--text);font-weight:600;display:block">{{ $r->user->name }}</b>
                        <span class="sub">{{ collect([$r->user->employee_code, $r->user->department?->name])->filter()->join(' · ') }}</span></th>
                    <td><b style="font-weight:600">{{ __(\App\Support\EmployeeRequestLabels::type($r)) }}</b>
                        @if ($r->type === 'leave')<div class="sub">{{ trans_choice(':n working day|:n working days', $r->days, ['n' => $r->days]) }}</div>@endif
                        @if (isset($balances[$r->id]))<div class="sub">{{ __(':left of :all annual days left', ['left' => $balances[$r->id]['left'], 'all' => $balances[$r->id]['allowance']]) }}</div>@endif
                        @if ($r->place)<div class="sub">{{ $r->place }}</div>@endif
                    </td>
                    <td class="num" style="white-space:nowrap">
                        {{ $r->starts_on->translatedFormat('D j M Y') }}@if (! $r->starts_on->equalTo($r->ends_on)) – {{ $r->ends_on->translatedFormat('D j M Y') }}@endif
                        @if ($r->type === 'correction')
                            <div class="sub">{{ __('In :a · Out :b', ['a' => $r->start_time ? substr($r->start_time, 0, 5) : '—', 'b' => $r->end_time ? substr($r->end_time, 0, 5) : '—']) }}</div>
                        @elseif ($r->start_time)
                            <div class="sub">{{ substr($r->start_time, 0, 5) }} – {{ $r->end_time ? substr($r->end_time, 0, 5) : '…' }}</div>
                        @endif
                    </td>
                    <td style="white-space:normal">{{ $r->reason }}
                        @if ($r->attachment_path)<div><a href="{{ route('admin.requests.attachment', $r) }}" target="_blank" rel="noopener">{{ __('View attachment') }}</a></div>@endif
                        <div class="sub">{{ __('Sent :t', ['t' => $r->created_at->translatedFormat('j M H:i')]) }}</div>
                    </td>
                    <td>
                        @switch($r->status)
                            @case('pending') <span class="pill o"><i></i>{{ __('Pending') }}</span> @break
                            @case('approved') <span class="pill g"><i></i>{{ __('Approved') }}</span> @break
                            @case('rejected') <span class="pill r"><i></i>{{ __('Rejected') }}</span> @break
                            @default <span class="pill n"><i></i>{{ __('Cancelled') }}</span>
                        @endswitch
                        @if ($r->reviewer)<div class="sub" style="margin-top:4px">{{ __('by :name', ['name' => $r->reviewer->name]) }}{{ $r->review_note ? ': '.$r->review_note : '' }}</div>@endif
                    </td>
                    <td>
                        @if ($r->status === 'pending' && $r->user_id !== auth()->id())
                            <form method="POST" action="{{ route('admin.requests.review', $r) }}" style="display:flex;flex-direction:column;gap:6px">
                                @csrf
                                <label class="fl" style="font-size:12px">{{ __('Note to employee (optional)') }}
                                    <input type="text" name="review_note" maxlength="191"></label>
                                <div style="display:flex;gap:6px">
                                    <button class="b1 bs green" name="decision" value="approved">{{ __('Approve') }}</button>
                                    <button class="b2 bs danger" name="decision" value="rejected">{{ __('Reject') }}</button>
                                </div>
                                @if ($r->type === 'correction')<span class="help">{{ __('Approving changes the attendance of that day.') }}</span>@endif
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('Nothing here.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($items->hasPages())<div style="padding:12px 18px">{{ $items->links() }}</div>@endif
</section>
@endsection
