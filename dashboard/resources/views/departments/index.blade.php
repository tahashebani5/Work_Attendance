@php $editing = isset($department['id']); @endphp
@extends('layouts.app')
@section('title', 'الأقسام')
@section('crumb', 'مدير القسم يدخل لوحة التحكم ويرى موظفي قسمه فقط ويراجع طلباتهم')

@section('content')
<div class="grid g-side">
    <div class="card">
        @if (empty($departments))<x-empty title="لا توجد أقسام" icon="building"/>@else
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>القسم</th><th>المدير</th><th>الموظفون</th><th></th></tr></thead>
            <tbody>
            @foreach ($departments as $d)
                <tr>
                    <td class="bold">{{ $d['name'] }}</td>
                    <td>{{ $d['manager']['name'] ?? '—' }}</td>
                    <td class="num">{{ $d['users_count'] }}</td>
                    <td class="nowrap">
                        <a class="btn xs" href="{{ route('departments.index', ['edit' => $d['id']]) }}"><x-icon name="edit"/></a>
                        <form class="inline" method="POST" action="{{ route('departments.destroy', $d['id']) }}" data-confirm="حذف القسم؟">@csrf @method('DELETE')<button class="btn xs red"><x-icon name="trash"/></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>@endif
    </div>
    <form class="card" method="POST" action="{{ $editing ? route('departments.update', $department['id']) : route('departments.store') }}">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="card-h"><h2>{{ $editing ? 'تعديل القسم' : 'قسم جديد' }}</h2>@if ($editing)<a class="btn xs ghost end" href="{{ route('departments.index') }}">جديد</a>@endif</div>
        <div class="card-b stack">
            <div class="field"><label>الاسم</label><input class="input" name="name" value="{{ old('name', $department['name']) }}" required placeholder="قسم تقنية المعلومات"><x-field-error name="name"/></div>
            <div class="field"><label>مدير القسم</label>
                <select class="input" name="manager_id"><option value="">— بدون —</option>
                    @foreach ($lookups['managers'] as $m)<option value="{{ $m['id'] }}" @selected(old('manager_id', $department['manager_id']) == $m['id'])>{{ $m['name'] }}</option>@endforeach
                </select>
                <div class="hint">يدخل المدير لوحة التحكم ببريده وكلمة مروره.</div>
                <x-field-error name="manager_id"/></div>
        </div>
        <div class="card-f"><button class="btn primary">{{ $editing ? 'حفظ' : 'إضافة' }}</button></div>
    </form>
</div>
@endsection
