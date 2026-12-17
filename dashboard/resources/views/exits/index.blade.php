@extends('layouts.app')
@section('title', 'الخروج من منطقة العمل')
@section('crumb', 'عند خروج الموظف من المنطقة أثناء الدوام يطلب منه التطبيق كتابة السبب')

@php
    $status = $result['status'];
    $counts = $result['counts'];
    $tabs = ['pending_review' => 'بانتظار المراجعة', 'open' => 'لم يُرسل سببًا', 'accepted' => 'مقبول', 'rejected' => 'مرفوض', 'all' => 'الكل'];
@endphp

@section('content')
<div class="card">
    <div class="tabs">
        @foreach ($tabs as $key => $text)
            <a href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}" @class(['on' => $status === $key])>{{ $text }}
                <span class="c">{{ $key === 'all' ? collect($counts)->sum() : ($counts[$key] ?? 0) }}</span></a>
        @endforeach
    </div>
    <form method="GET" class="card-b filters" style="border-bottom:1px solid var(--line-2)">
        <input type="hidden" name="status" value="{{ $status }}">
        @include('partials.employee-select')
        <div class="field"><label>التاريخ</label><input class="input" type="date" name="date" value="{{ $filters['date'] ?? '' }}"></div>
        <div class="btns"><button class="btn primary">تصفية</button>@if (($filters['user_id'] ?? '') || ($filters['date'] ?? ''))<a class="btn ghost" href="{{ route('exits.index', ['status' => $status]) }}">مسح</a>@endif</div>
    </form>

    @forelse ($result['data'] as $x)
        <div class="rcard">
            <div>
                <div class="split">
                    <x-avatar :name="$x['user']['name'] ?? ''"/>
                    <div>
                        <div class="bold">{{ $x['user']['name'] ?? '' }}</div>
                        <div class="small muted">{{ $x['work_location'] ?? '' }}</div>
                    </div>
                    <div class="end"><x-pill group="exit" :code="$x['status']"/></div>
                </div>
                <div class="btns small" style="margin-top:10px">
                    <span class="tag">{{ fmt_date($x['exited_at'], true) }}</span>
                    <span>خرج <b class="num">{{ fmt_time($x['exited_at']) }}</b></span>
                    <span>·</span>
                    @if ($x['ongoing'])<span class="pill red">ما زال خارج المنطقة ({{ fmt_minutes($x['minutes']) }})</span>
                    @else<span>عاد <b class="num">{{ fmt_time($x['returned_at']) }}</b> بعد <b>{{ fmt_minutes($x['minutes']) }}</b></span>@endif
                    @if ($x['escalated'])<span class="pill red">تم التصعيد</span>@endif
                    @if ($x['attendance_id'])<a class="btn xs ghost" href="{{ route('reports.show', $x['attendance_id']) }}">تفاصيل اليوم</a>@endif
                </div>
                @if ($x['reason'])
                    <div class="reason"><span class="small muted">السبب ({{ fmt_time($x['reason_at']) }}):</span><br>{{ $x['reason'] }}</div>
                @else
                    <div class="reason muted">لم يكتب الموظف سببًا بعد.</div>
                @endif
                @if ($x['reviewer'])
                    <div class="small muted" style="margin-top:8px">راجعه {{ $x['reviewer']['name'] }} · {{ fmt_datetime($x['reviewed_at']) }}{{ $x['review_note'] ? ' — '.$x['review_note'] : '' }}</div>
                @endif
            </div>
            <form class="decide" method="POST" action="{{ route('exits.review', $x['id']) }}">
                @csrf
                <textarea class="input" name="review_note" maxlength="191" placeholder="ملاحظة للموظف (اختياري)" style="min-height:70px">{{ $x['review_note'] }}</textarea>
                <div class="btns">
                    <button class="btn green sm" name="decision" value="accepted"><x-icon name="check"/> قبول</button>
                    <button class="btn red sm" name="decision" value="rejected"><x-icon name="x"/> رفض</button>
                </div>
                <div class="small faint">يصل للموظف إشعار بالقرار.</div>
            </form>
        </div>
    @empty
        <x-empty title="لا توجد حالات خروج هنا" icon="exit"/>
    @endforelse
    <x-pager :meta="$result['meta']"/>
</div>
@endsection
