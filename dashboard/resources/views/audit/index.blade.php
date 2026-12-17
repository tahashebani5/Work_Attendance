@extends('layouts.app')
@section('title', 'السجل الدائم')
@section('crumb', 'كل تغيير يقوم به المسؤولون محفوظ في سلسلة مشفّرة لا يمكن تعديلها أو حذفها')
@section('actions')
    <form method="POST" action="{{ route('audit.verify') }}">@csrf<button class="btn gold"><x-icon name="shield"/> التحقق من سلامة السجل</button></form>
@endsection

@section('content')
<div class="card">
    <form method="GET" class="card-b filters" style="border-bottom:1px solid var(--line-2)">
        <div class="field"><label>بواسطة</label>
            <select class="input" name="user_id"><option value="">الكل</option>
                @foreach ($result['people'] as $p)<option value="{{ $p['id'] }}" @selected(($filters['user_id'] ?? '') == $p['id'])>{{ $p['name'] }}</option>@endforeach
            </select></div>
        <div class="field"><label>النوع</label>
            <select class="input" name="subject"><option value="">الكل</option>
                @foreach ($result['subjects'] as $s)<option value="{{ $s }}" @selected(($filters['subject'] ?? '') === $s)>{{ label('subject', class_basename($s)) }}</option>@endforeach
            </select></div>
        <div class="field"><label>التاريخ</label><input class="input" type="date" name="date" value="{{ $filters['date'] ?? '' }}"></div>
        <div class="btns"><button class="btn primary">تصفية</button></div>
    </form>
    @if (empty($result['data']))<x-empty title="السجل فارغ" icon="log"/>@else
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>#</th><th>الوقت</th><th>بواسطة</th><th>الإجراء</th><th>على</th><th>التفاصيل</th></tr></thead>
        <tbody>
        @foreach ($result['data'] as $l)
            <tr>
                <td class="num faint">{{ $l['seq'] }}</td>
                <td class="nowrap small">{{ fmt_datetime($l['created_at']) }}</td>
                <td>{{ $l['user']['name'] ?? ($l['actor_name'] ?: 'النظام') }}</td>
                <td><x-pill group="audit" :code="$l['action']"/></td>
                <td><span class="tag">{{ label('subject', $l['subject_type']) }}</span> {{ $l['subject_label'] }}</td>
                <td class="diff">
                    @foreach ((array) $l['changes'] as $field => $change)
                        <div><span class="k">{{ $field }}:</span>
                            @if (is_array($change) && array_is_list($change) && count($change) === 2)
                                <del>{{ is_scalar($change[0]) || $change[0] === null ? ($change[0] ?? '∅') : json_encode($change[0], JSON_UNESCAPED_UNICODE) }}</del> ←
                                <ins>{{ is_scalar($change[1]) || $change[1] === null ? ($change[1] ?? '∅') : json_encode($change[1], JSON_UNESCAPED_UNICODE) }}</ins>
                            @else
                                <span>{{ is_scalar($change) || $change === null ? ($change ?? '∅') : json_encode($change, JSON_UNESCAPED_UNICODE) }}</span>
                            @endif
                        </div>
                        @break($loop->index >= 7)
                    @endforeach
                    @if ($l['reason'])<div><span class="k">السبب:</span> {{ $l['reason'] }}</div>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    <x-pager :meta="$result['meta']"/>
    @endif
</div>
@endsection
