@extends('layouts.app')
@section('title', 'مناطق العمل')
@section('crumb', 'الأماكن التي يُسمح بتسجيل الحضور داخلها (دائرة أو مضلّع على الخريطة)')
@section('actions')<a class="btn primary" href="{{ route('locations.create') }}"><x-icon name="plus"/> منطقة جديدة</a>@endsection

@section('content')
<div class="card">
    @if (empty($locations))
        <x-empty title="لا توجد مناطق عمل" icon="pin">أضف موقع مبنى المصلحة ليتمكن الموظفون من تسجيل الحضور.</x-empty>
    @else
    <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>المنطقة</th><th>الشكل</th><th>الموظفون</th><th>واي فاي</th><th>شاشة QR</th><th>الحالة</th><th></th></tr></thead>
        <tbody>
        @foreach ($locations as $l)
            <tr class="row-link" data-href="{{ route('locations.edit', $l['id']) }}">
                <td class="bold">{{ $l['name'] }}<div class="small muted">{{ $l['address'] }}</div></td>
                <td>{{ $l['shape'] === 'polygon' ? 'مضلّع ('.count($l['polygon']).' نقاط)' : 'دائرة '.$l['radius_meters'].' م' }}</td>
                <td class="num">{{ $l['users_count'] }}</td>
                <td>@if ($l['require_wifi'])<span class="pill blue">إلزامي</span>@elseif (count($l['wifi_bssids']))<span class="pill">{{ count($l['wifi_bssids']) }} شبكة</span>@else — @endif</td>
                <td>@if ($l['has_kiosk'])<span class="pill green"><i></i>مفعّلة</span>@else — @endif</td>
                <td>@if ($l['is_active'])<span class="pill green"><i></i>مفعّلة</span>@else<span class="pill">متوقفة</span>@endif</td>
                <td><a class="btn xs" href="{{ route('locations.edit', $l['id']) }}"><x-icon name="edit"/> تعديل</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div>
@endsection
