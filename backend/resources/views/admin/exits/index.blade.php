@extends('admin.layout')
@section('title', __('Area exits'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Area exits') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Every time someone leaves their work area during work time, with the reason they wrote.') }}</span>
    </div>
    <form method="GET" class="tools">
        <input type="hidden" name="status" value="{{ $status }}">
        <label class="fl">{{ __('Date') }}<input type="date" name="date" value="{{ request('date') }}" onchange="this.form.submit()"></label>
        <label class="fl">{{ __('Employee') }}
            <select name="user_id" onchange="this.form.submit()">
                <option value="">{{ __('All employees') }}</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('user_id') == $e->id)>{{ $e->name }}</option>@endforeach
            </select></label>
        @if (request()->hasAny(['date', 'user_id']))<a class="b2" href="{{ route('admin.exits.index', ['status' => $status]) }}">{{ __('Clear filters') }}</a>@endif
    </form>
</header>

<nav class="tabs" aria-label="{{ __('Exit status') }}">
    @foreach (['pending_review' => __('To review'), 'open' => __('Outside now'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected'), 'all' => __('All')] as $key => $label)
        <a class="tab {{ $status === $key ? 'on' : '' }}" href="{{ route('admin.exits.index', array_merge(request()->only('date', 'user_id'), ['status' => $key])) }}" @if ($status === $key) aria-current="page" @endif>
            {{ $label }} <span class="c">{{ $key === 'all' ? $counts->sum() : ($counts[$key] ?? 0) }}</span>
        </a>
    @endforeach
</nav>

<section class="panel">
    <div class="scroll" style="border-top:0">
        <table class="t" style="min-width:1000px">
            <thead><tr>
                <th style="width:18%">{{ __('Employee') }}</th><th>{{ __('Left at') }}</th><th>{{ __('Back at') }}</th><th>{{ __('Time outside') }}</th>
                <th style="width:30%">{{ __('Reason') }}</th><th>{{ __('Status') }}</th><th style="width:22%">{{ __('Decision') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($exits as $x)
                <tr>
                    <th scope="row"><b style="color:var(--text);font-weight:600;display:block">{{ $x->user->name }}</b>
                        <span class="sub">{{ collect([$x->user->employee_code, $x->user->workLocation?->name])->filter()->join(' · ') }}</span></th>
                    <td class="num" style="white-space:nowrap">{{ $x->exited_at->isToday() ? '' : $x->exited_at->translatedFormat('j M').' ' }}{{ $x->exited_at->format('H:i') }}
                        @if ($x->exit_lat)<div><a class="sub" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat={{ $x->exit_lat }}&mlon={{ $x->exit_lng }}#map=18/{{ $x->exit_lat }}/{{ $x->exit_lng }}">{{ __('map') }}</a></div>@endif</td>
                    <td class="num">{{ $x->returned_at?->format('H:i') ?? __('still outside') }}</td>
                    <td class="num" style="{{ $x->returned_at ? '' : 'color:var(--red2);font-weight:700' }}">{{ __(':n min', ['n' => $x->minutesOutside()]) }}</td>
                    <td>
                        @if ($x->reason)
                            “{{ $x->reason }}”
                            <div class="sub">{{ __('Sent :t from the app', ['t' => $x->reason_at?->format('H:i')]) }}</div>
                        @else
                            <span class="muted">{{ __('— no reason —') }}</span>
                        @endif
                    </td>
                    <td>
                        @switch($x->status)
                            @case('open') <span class="pill r"><i></i>{{ __('Outside now') }}</span> @break
                            @case('pending_review') <span class="pill o"><i></i>{{ __('Pending review') }}</span> @break
                            @case('accepted') <span class="pill g"><i></i>{{ __('Accepted') }}</span> @break
                            @default <span class="pill r"><i></i>{{ __('Rejected') }}</span>
                        @endswitch
                        @if ($x->reviewer)<div class="sub" style="margin-top:4px">{{ __('by :name', ['name' => $x->reviewer->name]) }}{{ $x->review_note ? ': '.$x->review_note : '' }}</div>@endif
                    </td>
                    <td>
                        @if (in_array($x->status, ['open', 'pending_review']))
                            <form method="POST" action="{{ route('admin.exits.review', $x) }}" style="display:flex;flex-direction:column;gap:6px">
                                @csrf
                                <label class="fl" style="font-size:12px">{{ __('Note to employee (optional)') }}
                                    <input type="text" name="review_note" maxlength="191"></label>
                                <div style="display:flex;gap:6px">
                                    <button class="b1 bs green" name="decision" value="accepted">{{ __('Accept') }}</button>
                                    <button class="b2 bs danger" name="decision" value="rejected">{{ __('Reject') }}</button>
                                </div>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('Nothing here.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($exits->hasPages())<div class="pagination">{{ $exits->links() }}</div>@endif
</section>
@endsection
