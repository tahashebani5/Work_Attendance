@extends('layouts.app')
@section('title', 'الإعلانات')
@section('crumb', 'رسالة تصل إشعارًا إلى هواتف الموظفين وتظهر في مركز الإشعارات بالتطبيق')

@section('content')
<div class="grid g-side">
    <div class="card">
        <div class="card-h"><h2>الإعلانات السابقة</h2></div>
        @forelse ($result['data'] as $a)
            <div class="card-b" style="border-bottom:1px solid var(--line-2)">
                <div class="split"><b>{{ $a['title'] }}</b><span class="end small muted">{{ fmt_datetime($a['created_at']) }}</span></div>
                <div style="white-space:pre-line;margin:6px 0">{{ $a['body'] }}</div>
                <div class="btns small muted">
                    <span class="tag">{{ $a['work_location']['name'] ?? 'كل الموظفين' }}</span>
                    <span>أُرسل إلى {{ $a['recipients_count'] }} · قرأه {{ $a['read_count'] }}</span>
                    @if ($a['sender'])<span>· {{ $a['sender']['name'] }}</span>@endif
                </div>
            </div>
        @empty
            <x-empty title="لم تُرسل إعلانات بعد" icon="megaphone"/>
        @endforelse
        <x-pager :meta="$result['meta']"/>
    </div>
    <form class="card" method="POST" action="{{ route('announcements.store') }}" data-confirm="إرسال الإعلان الآن إلى الموظفين؟">
        @csrf
        <div class="card-h"><h2>إعلان جديد</h2></div>
        <div class="card-b stack">
            <div class="field"><label>العنوان</label><input class="input" name="title" value="{{ old('title') }}" required maxlength="191"></div>
            <div class="field"><label>النص</label><textarea class="input" name="body" required maxlength="2000" style="min-height:140px">{{ old('body') }}</textarea></div>
            <div class="field"><label>إلى</label>
                <select class="input" name="work_location_id"><option value="">كل الموظفين النشطين</option>
                    @foreach ($lookups['locations'] as $l)<option value="{{ $l['id'] }}">موظفو: {{ $l['name'] }}</option>@endforeach
                </select></div>
        </div>
        <div class="card-f"><button class="btn primary"><x-icon name="megaphone"/> إرسال</button></div>
    </form>
</div>
@endsection
