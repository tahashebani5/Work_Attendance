@extends('admin.layout')
@section('title', __('Selfies'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <h1>{{ __('Selfies') }}</h1>
        <span class="sub" style="font-size:13px">{{ \Illuminate\Support\Carbon::parse($date)->isToday() ? __('Today') : \Illuminate\Support\Carbon::parse($date)->translatedFormat('j M Y') }}:
            {{ __(':a asked · :s sent · :m missed', ['a' => $summary['asked'], 's' => $summary['sent'], 'm' => $summary['missed']]) }}</span>
    </div>
    <form method="GET" class="tools">
        <label class="fl">{{ __('Date') }}<input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()"></label>
        <label class="fl">{{ __('Employee') }}
            <select name="user_id" onchange="this.form.submit()"><option value="">{{ __('All employees') }}</option>
                @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(request('user_id') == $e->id)>{{ $e->name }}</option>@endforeach
            </select></label>
        <label class="fl">{{ __('Status') }}
            <select name="status" onchange="this.form.submit()">
                <option value="">{{ __('All statuses') }}</option>
                <option value="taken" @selected(request('status') === 'taken')>{{ __('Sent') }}</option>
                <option value="missed" @selected(request('status') === 'missed')>{{ __('Missed') }}</option>
                <option value="outside" @selected(request('status') === 'outside')>{{ __('Outside area') }}</option>
                <option value="face" @selected(request('status') === 'face')>{{ __('Face mismatch') }}</option>
                <option value="pending" @selected(request('status') === 'pending')>{{ __('Waiting') }}</option>
            </select></label>
        <a class="b2" href="{{ route('admin.selfies.index') }}">{{ __('Clear filters') }}</a>
    </form>
</header>

<section class="gallery" aria-label="{{ __('Selfie photos') }}">
    @forelse ($selfies as $s)
        <article class="shot">
            @if ($s->photo_path)
                <a href="{{ route('admin.photo', ['path' => $s->photo_path]) }}" target="_blank"><img loading="lazy" src="{{ route('admin.photo', ['path' => $s->photo_path]) }}" alt="{{ __('Selfie of :name', ['name' => $s->user->name]) }}"></a>
            @elseif ($s->status === 'missed')
                <div class="none">{{ __('No photo sent') }}</div>
            @else
                <div class="none" style="color:var(--muted);background:#F1F4F8">{{ __('Waiting…') }}</div>
            @endif
            <div class="meta">
                <b>{{ $s->user->name }}</b>
                <span class="sub">{{ __('Asked :t', ['t' => $s->requested_at->format('H:i')]) }} · {{ $s->taken_at ? __('sent :t', ['t' => $s->taken_at->format('H:i')]) : ($s->status === 'missed' ? __('not sent') : __('due :t', ['t' => $s->due_at->format('H:i')])) }}</span>
                <div class="tags">
                    @if ($s->status === 'taken')
                        @if ($s->inside_area)<span class="pill g"><i></i>{{ __('In area') }}</span>@else<span class="pill r"><i></i>{{ __('Outside area') }}</span>@endif
                        @if ($s->liveness_passed)<span class="pill bl"><i></i>{{ __('Live') }}</span>@else<span class="pill o"><i></i>{{ __('No smile check') }}</span>@endif
                        @include('admin.partials.face-pill', ['score' => $s->face_match_score])
                    @elseif ($s->status === 'missed')
                        <span class="pill r"><i></i>{{ __('Missed') }}</span>
                    @else
                        <span class="pill n"><i></i>{{ __('Waiting') }}</span>
                    @endif
                </div>
            </div>
        </article>
    @empty
        <p class="muted">{{ __('No selfies for this day.') }}</p>
    @endforelse
</section>
@if ($selfies->hasPages())<div class="pagination" style="padding:0">{{ $selfies->links() }}</div>@endif
@endsection
