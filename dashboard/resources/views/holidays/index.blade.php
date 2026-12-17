@php $year = $result['year']; @endphp
@extends('layouts.app')
@section('title', 'العطلات الرسمية')
@section('crumb', 'لا يُحسب الغياب في أيام العطلات')
@section('actions')
    <a class="btn sm" href="{{ route('holidays.index', ['year' => $year - 1]) }}"><x-icon name="arrow-r"/> {{ $year - 1 }}</a>
    <span class="pill ink">{{ $year }}</span>
    <a class="btn sm" href="{{ route('holidays.index', ['year' => $year + 1]) }}">{{ $year + 1 }} <x-icon name="arrow"/></a>
@endsection

@section('content')
<div class="grid g-side">
    <div class="card">
        @if (empty($result['data']))<x-empty title="لا توجد عطلات في {{ $year }}" icon="star"/>@else
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>العطلة</th><th>من</th><th>إلى</th><th>الأيام</th><th></th></tr></thead>
            <tbody>
            @foreach ($result['data'] as $h)
                <tr>
                    <td class="bold">{{ $h['name'] }}</td>
                    <td>{{ fmt_date($h['starts_on'], true) }}</td>
                    <td>{{ fmt_date($h['ends_on'], true) }}</td>
                    <td class="num">{{ $h['days'] }}</td>
                    <td><form method="POST" action="{{ route('holidays.destroy', $h['id']) }}" data-confirm="حذف العطلة؟">@csrf @method('DELETE')<button class="btn xs red"><x-icon name="trash"/></button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>@endif
    </div>
    <form class="card" method="POST" action="{{ route('holidays.store') }}">
        @csrf
        <div class="card-h"><h2>إضافة عطلة</h2></div>
        <div class="card-b stack">
            <div class="field"><label>الاسم</label><input class="input" name="name" value="{{ old('name') }}" required placeholder="عيد الاستقلال"></div>
            <div class="field"><label>من</label><input class="input" type="date" name="starts_on" value="{{ old('starts_on') }}" required></div>
            <div class="field"><label>إلى (اختياري)</label><input class="input" type="date" name="ends_on" value="{{ old('ends_on') }}"><div class="hint">اتركه فارغًا إذا كانت يومًا واحدًا.</div></div>
        </div>
        <div class="card-f"><button class="btn primary">إضافة</button></div>
    </form>
</div>
@endsection
