@extends('admin.layout')
@section('title', __('Activity log'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Activity log') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Every change made in this panel: who did it, when, and what changed.') }}</span>
        <span class="sub" style="font-size:13px">{{ __('Entries can never be changed or deleted. Each one is linked to the one before it, so any tampering is detected.') }}</span>
    </div>
    <form method="POST" action="{{ route('admin.audit.verify') }}">@csrf<button class="b1">{{ __('Verify chain') }}</button></form>
</header>

<form class="panel" method="GET" style="padding:14px 18px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end">
    <label class="f" style="min-width:200px">{{ __('Person') }}
        <select name="user_id"><option value="">{{ __('Everyone') }}</option>
            @foreach ($people as $p)<option value="{{ $p->id }}" @selected(request('user_id') == $p->id)>{{ $p->name }}</option>@endforeach
        </select></label>
    <label class="f" style="min-width:180px">{{ __('What') }}
        <select name="subject"><option value="">{{ __('Everything') }}</option>
            @foreach ($subjects as $s)<option value="{{ $s }}" @selected(request('subject') === $s)>{{ __($s) }}</option>@endforeach
        </select></label>
    <label class="f">{{ __('Date') }}<input type="date" name="date" value="{{ request('date') }}"></label>
    <button class="b1">{{ __('Filter') }}</button>
</form>

<section class="panel" style="margin-top:16px">
    <div class="scroll" style="border-top:0">
        <table class="t">
            <thead><tr><th>#</th><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('Action') }}</th><th>{{ __('What') }}</th><th>{{ __('Changes') }}</th><th>{{ __('Reason') }}</th></tr></thead>
            <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="num">#{{ $log->seq }}</td>
                    <td style="white-space:nowrap">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                    <td>{{ $log->actor_name ?? $log->user?->name ?? __('System') }}</td>
                    <td><span class="pill {{ ['created' => 'g', 'deleted' => 'r', 'rejected' => 'r', 'approved' => 'g'][$log->action] ?? 'bl' }}">{{ __(ucfirst(str_replace('_', ' ', $log->action))) }}</span></td>
                    <td>{{ __($log->subject_type ?? '—') }} <span class="sub">{{ $log->subject_label }}</span></td>
                    <td style="font-size:12.5px;max-width:460px">
                        @foreach (($log->changes ?? []) as $field => $value)
                            <div><b>{{ $field }}</b>:
                                @if (is_array($value) && array_is_list($value) && count($value) === 2)
                                    <span class="muted">{{ is_scalar($value[0]) || $value[0] === null ? \Illuminate\Support\Str::limit((string) ($value[0] ?? '∅'), 60) : json_encode($value[0]) }}</span> → {{ is_scalar($value[1]) || $value[1] === null ? \Illuminate\Support\Str::limit((string) ($value[1] ?? '∅'), 60) : json_encode($value[1]) }}
                                @else
                                    {{ \Illuminate\Support\Str::limit(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE), 80) }}
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td style="font-size:12.5px;max-width:280px">{{ $log->reason ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('Nothing logged yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($logs->hasPages())<div style="padding:12px 18px">{{ $logs->links() }}</div>@endif
</section>
@endsection
