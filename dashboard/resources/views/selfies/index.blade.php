@extends('layouts.app')
@section('title', 'صور التحقق (سيلفي)')
@section('crumb', 'صور يطلبها النظام من الموظف في أوقات عشوائية أثناء الدوام للتأكد من وجوده')

@php
    $sum = $result['summary'];
    $st = $filters['status'] ?? '';
    $tabs = ['' => 'الكل', 'taken' => 'تم الإرسال', 'missed' => 'فائتة', 'pending' => 'بانتظار الرد', 'outside' => 'أُرسلت من خارج المنطقة', 'face' => 'الوجه لا يطابق'];
@endphp

@section('content')
<div class="grid g-3" style="margin-bottom:18px">
    <div class="kpi ink"><div class="l">طُلبت</div><div class="v num">{{ $sum['asked'] }}</div></div>
    <div class="kpi green"><div class="l">أُرسلت</div><div class="v num">{{ $sum['sent'] }}</div></div>
    <div class="kpi red"><div class="l">فائتة</div><div class="v num">{{ $sum['missed'] }}</div></div>
</div>

<div class="card">
    <div class="tabs">
        @foreach ($tabs as $key => $text)
            <a href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}" @class(['on' => $st === $key])>{{ $text }}</a>
        @endforeach
    </div>
    <form method="GET" class="card-b filters" style="border-bottom:1px solid var(--line-2)">
        <input type="hidden" name="status" value="{{ $st }}">
        <div class="field"><label>اليوم</label><input class="input" type="date" name="date" value="{{ $result['date'] }}"></div>
        @include('partials.employee-select')
        <div class="btns"><button class="btn primary">عرض</button></div>
    </form>
    <div class="card-b">
        @if (empty($result['data']))
            <x-empty title="لا توجد صور لهذا اليوم" icon="camera"/>
        @else
            <div class="gallery">
                @foreach ($result['data'] as $s)
                    <div class="shot">
                        <div class="img">
                            @if ($s['photo'])<a href="{{ photo_url($s['photo']) }}" target="_blank" style="display:contents"><img src="{{ photo_url($s['photo']) }}" alt="" loading="lazy"></a>
                            @else<x-icon :name="$s['status'] === 'missed' ? 'x' : 'clock'" style="width:34px;height:34px"/>@endif
                        </div>
                        <div class="meta">
                            <div class="n">{{ $s['user']['name'] ?? '' }}</div>
                            <div class="split small muted">طُلبت {{ fmt_time($s['requested_at']) }}{{ $s['taken_at'] ? ' · أُرسلت '.fmt_time($s['taken_at']) : '' }}</div>
                            <div class="btns" style="margin-top:6px">
                                <x-pill group="selfie" :code="$s['status']"/>
                                @if ($s['inside_area'] === false)<span class="pill red">خارج المنطقة</span>@endif
                                @if ($s['liveness_passed'] === false)<span class="pill amber">فشل اختبار الحيوية</span>@endif
                                @if ($s['face_ok'] === false)<span class="pill red">الوجه لا يطابق</span>@elseif ($s['face_ok'])<span class="pill green">الوجه مطابق</span>@endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    <x-pager :meta="$result['meta']"/>
</div>
@endsection
