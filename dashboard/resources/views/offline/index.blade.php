@extends('layouts.app')
@section('title', 'تسجيلات دون إنترنت')
@section('crumb', 'حضور/انصراف سُجّل في الهاتف دون اتصال، ولم يستطع النظام التحقق من وقته تلقائيًا')

@section('content')
<div class="card">
    @forelse ($result['data'] as $o)
        <div class="rcard">
            <div>
                <div class="split">
                    <x-avatar :name="$o['user']['name'] ?? ''"/>
                    <div><div class="bold">{{ $o['user']['name'] ?? '' }}</div><div class="small muted">أُرسل {{ fmt_datetime($o['created_at']) }}</div></div>
                    <div class="end btns"><x-pill group="type" :code="$o['type']"/><x-pill group="offline" :code="$o['status']"/></div>
                </div>
                <div class="btns small" style="margin-top:10px">
                    <span>الوقت المقترح: <b class="num">{{ fmt_datetime($o['suggested_at']) }}</b></span>
                    @if ($o['phone_clock_offset_seconds'] !== null)<span class="muted">فرق ساعة الهاتف: {{ $o['phone_clock_offset_seconds'] }} ث</span>@endif
                    @if (isset($o['position']['latitude']))<a class="btn xs ghost" target="_blank" href="https://www.openstreetmap.org/?mlat={{ $o['position']['latitude'] }}&mlon={{ $o['position']['longitude'] }}#map=18/{{ $o['position']['latitude'] }}/{{ $o['position']['longitude'] }}"><x-icon name="pin"/> الموقع</a>@endif
                    @if ($o['photo'])<a class="btn xs ghost" target="_blank" href="{{ photo_url($o['photo']) }}"><x-icon name="camera"/> الصورة</a>@endif
                </div>
                <div class="btns" style="margin-top:8px">
                    @foreach ($o['flags'] as $f)<x-pill group="flag" :code="$f"/>@endforeach
                    @foreach ($o['notes'] as $n)<x-pill group="flag" :code="$n"/>@endforeach
                </div>
                @if ($o['reviewer'])<div class="small muted" style="margin-top:8px">{{ $o['reviewer']['name'] }} · {{ fmt_datetime($o['reviewed_at']) }} — {{ $o['review_note'] }}</div>@endif
            </div>
            @if ($o['status'] === 'pending_review')
                <div class="decide">
                    <form method="POST" action="{{ route('offline.approve', $o['id']) }}" class="stack" style="display:block">
                        @csrf
                        <div class="field"><label>الوقت المعتمد</label>
                            <input class="input" type="datetime-local" name="at" required value="{{ to_local($o['suggested_at'])?->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}"></div>
                        <div class="field" style="margin-top:8px"><label>السبب</label><textarea class="input" name="reason" minlength="10" required style="min-height:60px" placeholder="10 أحرف على الأقل"></textarea></div>
                        <button class="btn green sm" style="margin-top:8px"><x-icon name="check"/> اعتماد</button>
                    </form>
                    <form method="POST" action="{{ route('offline.reject', $o['id']) }}" style="margin-top:10px">
                        @csrf
                        <div class="btns"><input class="input" name="reason" minlength="10" required placeholder="سبب الرفض" style="flex:1"><button class="btn red sm">رفض</button></div>
                    </form>
                </div>
            @else
                <div class="decide small muted">تم اتخاذ القرار.</div>
            @endif
        </div>
    @empty
        <x-empty title="لا توجد تسجيلات تحتاج مراجعة" icon="wifi-off"/>
    @endforelse
    <x-pager :meta="$result['meta']"/>
</div>
@endsection
