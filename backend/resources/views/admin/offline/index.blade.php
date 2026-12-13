@extends('admin.layout')
@section('title', __('Offline check-ins'))

@php
    $flagText = fn (string $flag, $s) => match ($flag) {
        'time_unverified' => __('Time could not be verified: the phone restarted before sending'),
        'time_out_of_range' => __('Time is in the future or too old'),
        'clock_mismatch' => __('The phone\'s time sources disagree'),
        'anchor_invalid' => __('The saved server time was not genuine'),
        'gps_time_mismatch' => __('GPS time differs by :n min', ['n' => (int) round(abs($s->gps_offset_seconds) / 60)]),
        'offline_disabled' => __('Offline check-in was turned off when it arrived'),
        'auto_mode_off' => __('Sent as an automatic check-in (no photo), but automatic mode was off'),
        'conflict' => __('Does not fit the day\'s records (already checked in, or no open day)'),
        default => $flag,
    };
    $noteText = fn (string $note, $s) => match ($note) {
        'phone_clock_changed' => __('Phone clock was off by :n min', ['n' => (int) round(abs($s->phone_clock_offset_seconds) / 60)]),
        'auto_time_off' => __('Automatic date & time was off'),
        default => $note,
    };
    $rejectText = fn (?string $code) => match ($code) {
        'mock_location' => __('Fake location'),
        'low_accuracy' => __('Weak GPS signal'),
        'outside_area' => __('Outside the work area'),
        'no_location' => __('No work area that day'),
        'photo_required' => __('Photo missing'),
        'too_early' => __('Too early for the shift'),
        'shift_ended' => __('After the shift ended'),
        'not_work_day' => __('Not a working day'),
        'admin_rejected' => __('Refused by an admin'),
        default => (string) $code,
    };
@endphp

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Offline check-ins') }}</h1>
        <span class="sub" style="font-size:13px">{{ __('Sent from phones that had no internet. The server works out the real time; these are the ones it could not apply on its own, and the ones it refused.') }}</span>
    </div>
</header>

<section style="display:flex;flex-direction:column;gap:16px">
@forelse ($submissions as $s)
    @php($suggested = $s->suggestedTime())
    @php($wall = isset($s->clock['device_wall_time']) ? \Carbon\CarbonImmutable::parse($s->clock['device_wall_time'])->setTimezone(config('app.timezone')) : null)
    <article class="card">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div>
                <h2 style="margin:0">{{ $s->user?->name }} · {{ $s->type === 'check_in' ? __('Check-in') : __('Check-out') }}</h2>
                <span class="hint">{{ __('Received :t', ['t' => $s->created_at->format('Y-m-d H:i')]) }}</span>
            </div>
            @if ($s->status === 'pending_review')<span class="pill o"><i></i>{{ __('Needs review') }}</span>
            @else<span class="pill r"><i></i>{{ __('Refused') }} · {{ $rejectText($s->reject_code) }}</span>@endif
        </div>

        <div class="grid2" style="margin-top:12px">
            <dl style="margin:0;display:grid;grid-template-columns:auto 1fr;gap:6px 12px;font-size:14px">
                <dt class="muted">{{ __('Computed time') }}</dt><dd style="margin:0"><b>{{ $s->resolved_at?->format('Y-m-d H:i:s') ?? __('Unknown') }}</b>
                    @if ($s->time_source)<span class="muted">({{ $s->time_source === 'anchor' ? __('from the saved server time') : __('from the phone\'s time since power-on') }})</span>@endif</dd>
                <dt class="muted">{{ __('Phone clock') }}</dt><dd style="margin:0">{{ $wall?->format('Y-m-d H:i:s') ?? '—' }}</dd>
                @if ($s->gps_at)<dt class="muted">{{ __('GPS time') }}</dt><dd style="margin:0">{{ $s->gps_at->format('Y-m-d H:i:s') }}</dd>@endif
                <dt class="muted">{{ __('Position') }}</dt><dd style="margin:0">
                    <a href="https://www.google.com/maps?q={{ $s->position['latitude'] }},{{ $s->position['longitude'] }}" target="_blank" rel="noopener">{{ __('Open map') }}</a>
                    @if ($s->position['accuracy'] !== null)<span class="muted">±{{ $s->position['accuracy'] }} m</span>@endif</dd>
            </dl>
            @if ($s->photo)
                <a href="{{ route('admin.photo', ['path' => $s->photo]) }}" target="_blank" style="justify-self:end">
                    <img src="{{ route('admin.photo', ['path' => $s->photo]) }}" alt="{{ $s->photo_kind === 'office' ? __('Office photo') : __('Selfie') }}" style="width:120px;aspect-ratio:3/4;object-fit:cover;border-radius:10px"></a>
            @endif
        </div>

        @if ($s->flags !== [] || $s->notes !== [])
            <div class="tags" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px">
                @foreach ($s->flags as $flag)<span class="pill r"><i></i>{{ $flagText($flag, $s) }}</span>@endforeach
                @foreach ($s->notes as $note)<span class="pill n"><i></i>{{ $noteText($note, $s) }}</span>@endforeach
            </div>
        @endif

        @if ($s->status === 'pending_review')
            <div class="grid2" style="margin-top:12px;align-items:end">
                <form method="POST" action="{{ route('admin.offline.approve', $s) }}" style="display:flex;flex-direction:column;gap:8px">
                    @csrf
                    <label class="f">{{ __('Time to record') }}<input type="datetime-local" name="at" required value="{{ $suggested?->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}"></label>
                    <label class="f">{{ __('Reason') }}<input name="reason" required minlength="10" maxlength="1000"></label>
                    <div><button class="b1 bs" type="submit">{{ __('Apply') }}</button></div>
                </form>
                <form method="POST" action="{{ route('admin.offline.reject', $s) }}" style="display:flex;flex-direction:column;gap:8px">
                    @csrf
                    <label class="f">{{ __('Reason') }}<input name="reason" required minlength="10" maxlength="1000"></label>
                    <div><button class="b2 bs danger" type="submit">{{ __('Refuse') }}</button></div>
                </form>
            </div>
        @elseif ($s->review_note)
            <p class="muted" style="margin:10px 0 0">{{ $s->reviewer?->name }}: {{ $s->review_note }}</p>
        @endif
    </article>
@empty
    <div class="card muted">{{ __('Nothing to review.') }}</div>
@endforelse
@if ($submissions->hasPages())<div class="pagination">{{ $submissions->links() }}</div>@endif
</section>
@endsection
