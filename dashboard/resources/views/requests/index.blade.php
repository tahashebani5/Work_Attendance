@extends('layouts.app')
@section('title', 'طلبات الموظفين')
@section('crumb', 'إجازات، أذونات خروج، عمل ميداني، وتصحيح الحضور — تُرسل من التطبيق')

@php
    $status = $result['status'];
    $counts = $result['counts'];
    $tabs = ['pending' => 'قيد الانتظار', 'approved' => 'موافق عليها', 'rejected' => 'مرفوضة', 'cancelled' => 'ملغاة', 'all' => 'الكل'];
    $myId = $me['id'] ?? null;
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
        <div class="field"><label>نوع الطلب</label>
            <select class="input" name="type"><option value="">الكل</option>
                @foreach (\App\Support\Labels::options('request_type') as $k => $t)<option value="{{ $k }}" @selected(($filters['type'] ?? '') === $k)>{{ $t }}</option>@endforeach
            </select></div>
        <div class="btns"><button class="btn primary">تصفية</button></div>
    </form>

    @forelse ($result['data'] as $r)
        <div class="rcard">
            <div>
                <div class="split">
                    <x-avatar :name="$r['user']['name'] ?? ''"/>
                    <div>
                        <div class="bold">{{ $r['user']['name'] ?? '' }}</div>
                        <div class="small muted">{{ $r['user']['department'] ?? '' }} · أُرسل {{ ago($r['created_at']) }}</div>
                    </div>
                    <div class="end btns">
                        @if ($r['type'] === 'leave' && $r['leave_type'])<x-pill group="leave_type" :code="$r['leave_type']"/>@else<x-pill group="request_type" :code="$r['type']"/>@endif
                        <x-pill group="request_status" :code="$r['status']"/>
                    </div>
                </div>
                <div class="btns small" style="margin-top:10px">
                    @if ($r['starts_on'] === $r['ends_on'])
                        <span class="tag">{{ fmt_date($r['starts_on'], true) }}</span>
                    @else
                        <span class="tag">من {{ fmt_date($r['starts_on'], true) }}</span><span class="tag">إلى {{ fmt_date($r['ends_on'], true) }}</span>
                    @endif
                    @if ($r['start_time'])<span>{{ $r['type'] === 'correction' ? 'وقت الحضور' : 'من الساعة' }} <b class="num">{{ $r['start_time'] }}</b></span>@endif
                    @if ($r['end_time'])<span>{{ $r['type'] === 'correction' ? 'وقت الانصراف' : 'إلى الساعة' }} <b class="num">{{ $r['end_time'] }}</b></span>@endif
                    @if ($r['days'])<span>{{ $r['days'] }} يوم عمل</span>@endif
                    @if ($r['place'])<span>المكان: <b>{{ $r['place'] }}</b></span>@endif
                    @if ($r['has_attachment'])<a class="btn xs" href="{{ route('requests.attachment', $r['id']) }}" target="_blank"><x-icon name="file"/> المرفق</a>@endif
                </div>
                <div class="reason">{{ $r['reason'] }}</div>
                @if ($r['balance'])
                    <div class="small" style="margin-top:8px">رصيد الإجازة السنوية: <b>{{ $r['balance']['left'] }}</b> يوم متبقٍ من {{ $r['balance']['allowance'] }}
                        <span class="muted">(مستخدم {{ $r['balance']['used'] }}، معلّق {{ $r['balance']['pending'] }})</span></div>
                @endif
                @if ($r['reviewer'])
                    <div class="small muted" style="margin-top:8px">القرار من {{ $r['reviewer']['name'] }} · {{ fmt_datetime($r['reviewed_at']) }}{{ $r['review_note'] ? ' — '.$r['review_note'] : '' }}</div>
                @endif
            </div>
            @if ($r['status'] === 'pending' && ($r['user']['id'] ?? null) !== $myId)
                <form class="decide" method="POST" action="{{ route('requests.review', $r['id']) }}">
                    @csrf
                    <textarea class="input" name="review_note" maxlength="191" placeholder="ملاحظة للموظف (اختياري)" style="min-height:70px"></textarea>
                    <div class="btns">
                        <button class="btn green sm" name="decision" value="approved"><x-icon name="check"/> موافقة</button>
                        <button class="btn red sm" name="decision" value="rejected"><x-icon name="x"/> رفض</button>
                    </div>
                    @if ($r['type'] === 'correction')<div class="small faint">الموافقة تعدّل وقت الحضور/الانصراف لذلك اليوم.</div>@endif
                </form>
            @else
                <div class="decide small muted">{{ $r['status'] === 'pending' ? 'لا يمكنك مراجعة طلبك الخاص.' : 'تم اتخاذ القرار.' }}</div>
            @endif
        </div>
    @empty
        <x-empty title="لا توجد طلبات هنا" icon="inbox"/>
    @endforelse
    <x-pager :meta="$result['meta']"/>
</div>
@endsection
