@php $editing = isset($policy['id']); @endphp
@extends('layouts.app')
@section('title', 'قواعد السيلفي')
@section('crumb', 'كل كم دقيقة يُطلب من الموظف صورة للتأكد من وجوده أثناء الدوام')

@section('content')
@if ($without)
    <div class="alert info"><x-icon name="info"/><div>{{ $without }} موظف بدون قاعدة محددة — تُطبق عليهم القاعدة الافتراضية.</div></div>
@endif
<div class="grid g-side">
    <div class="card">
        @if (empty($policies))<x-empty title="لا توجد قواعد" icon="camera"/>@else
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>القاعدة</th><th>كل</th><th>مهلة الرد</th><th>وقت عشوائي</th><th>الموظفون</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
            @foreach ($policies as $p)
                <tr>
                    <td class="bold">{{ $p['name'] }} @if ($p['is_default'])<span class="pill gold">الافتراضية</span>@endif</td>
                    <td>{{ fmt_minutes($p['interval_minutes']) }}</td>
                    <td>{{ $p['response_minutes'] }} د</td>
                    <td>{{ $p['randomize'] ? 'نعم' : 'لا' }}</td>
                    <td class="num">{{ $p['users_count'] }}</td>
                    <td>@if ($p['is_active'])<span class="pill green"><i></i>مفعّلة</span>@else<span class="pill">متوقفة</span>@endif</td>
                    <td class="nowrap">
                        <a class="btn xs" href="{{ route('policies.index', ['edit' => $p['id']]) }}"><x-icon name="edit"/></a>
                        <form class="inline" method="POST" action="{{ route('policies.destroy', $p['id']) }}" data-confirm="حذف القاعدة؟">@csrf @method('DELETE')<button class="btn xs red"><x-icon name="trash"/></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>@endif
    </div>
    <form class="card" method="POST" action="{{ $editing ? route('policies.update', $policy['id']) : route('policies.store') }}">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="card-h"><h2>{{ $editing ? 'تعديل القاعدة' : 'قاعدة جديدة' }}</h2>@if ($editing)<a class="btn xs ghost end" href="{{ route('policies.index') }}">جديدة</a>@endif</div>
        <div class="card-b stack">
            <div class="field"><label>الاسم</label><input class="input" name="name" value="{{ old('name', $policy['name']) }}" required placeholder="كل ساعة"></div>
            <div class="form-grid">
                <div class="field"><label>كل (دقيقة)</label><input class="input" type="number" name="interval_minutes" min="5" max="720" value="{{ old('interval_minutes', $policy['interval_minutes']) }}" required></div>
                <div class="field"><label>مهلة الرد (دقيقة)</label><input class="input" type="number" name="response_minutes" min="1" max="60" value="{{ old('response_minutes', $policy['response_minutes']) }}" required></div>
            </div>
            <label class="check"><input type="checkbox" name="randomize" value="1" @checked(old('randomize', $policy['randomize']))><span><span class="t">وقت عشوائي داخل الفترة</span><span class="d" style="display:block">حتى لا يتوقع الموظف موعد الطلب.</span></span></label>
            <label class="check"><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $policy['is_default']))><span><span class="t">القاعدة الافتراضية</span></span></label>
            <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $policy['is_active']))><span><span class="t">مفعّلة</span></span></label>
        </div>
        <div class="card-f"><button class="btn primary">{{ $editing ? 'حفظ' : 'إضافة' }}</button></div>
    </form>
</div>
@endsection
