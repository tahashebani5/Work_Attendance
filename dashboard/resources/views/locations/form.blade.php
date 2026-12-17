@php
    $editing = isset($l['id']);
    $shape = old('shape', $l['shape'] ?? 'circle');
    $polygon = old('polygon', $l['polygon'] ? json_encode($l['polygon']) : '');
@endphp
@extends('layouts.app')
@section('title', $editing ? 'منطقة العمل: '.$l['name'] : 'منطقة عمل جديدة')
@section('crumb')<a href="{{ route('locations.index') }}">مناطق العمل</a>@endsection

@section('content')
<form method="POST" action="{{ $editing ? route('locations.update', $l['id']) : route('locations.store') }}" id="loc-form">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="grid g-side">
        <div class="card">
            <div class="card-h">
                <h2>حدود المنطقة على الخريطة</h2>
                <div class="end tabs" style="padding:0;border:0">
                    <button type="button" data-shape="circle" @class(['on' => $shape === 'circle'])>دائرة</button>
                    <button type="button" data-shape="polygon" @class(['on' => $shape === 'polygon'])>مضلّع</button>
                </div>
            </div>
            <div class="card-b">
                <div class="split" style="margin-bottom:10px">
                    <input class="input" id="place-search" placeholder="ابحث عن مكان… (مثال: جنزور)" style="max-width:320px">
                    <button class="btn sm" type="button" id="place-go"><x-icon name="search"/> بحث</button>
                    <span class="small muted end" id="shape-help"></span>
                </div>
                <div id="loc-map" class="map tall"></div>
                <div class="btns" style="margin-top:10px">
                    <button class="btn sm hidden" type="button" id="poly-undo">تراجع عن آخر نقطة</button>
                    <button class="btn sm red hidden" type="button" id="poly-clear">مسح المضلّع</button>
                </div>
                <input type="hidden" name="shape" id="shape" value="{{ $shape }}">
                <input type="hidden" name="polygon" id="polygon" value="{{ $polygon }}">
                <x-field-error name="polygon"/>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-h"><h2>البيانات</h2></div>
                <div class="card-b stack">
                    <div class="field"><label>الاسم *</label><input class="input" name="name" value="{{ old('name', $l['name']) }}" required placeholder="مبنى مصلحة السجل التجاري - جنزور"><x-field-error name="name"/></div>
                    <div class="field"><label>العنوان</label><input class="input" name="address" value="{{ old('address', $l['address'] ?? '') }}"></div>
                    <div class="form-grid">
                        <div class="field"><label>خط العرض</label><input class="input" name="latitude" id="lat" value="{{ old('latitude', $l['latitude']) }}" required dir="ltr"></div>
                        <div class="field"><label>خط الطول</label><input class="input" name="longitude" id="lng" value="{{ old('longitude', $l['longitude']) }}" required dir="ltr"></div>
                    </div>
                    <div class="field" id="radius-field">
                        <label>نصف القطر: <b id="radius-label">{{ old('radius_meters', $l['radius_meters']) }}</b> متر</label>
                        <input type="range" name="radius_meters" id="radius" min="30" max="2000" step="10" value="{{ old('radius_meters', $l['radius_meters']) }}" style="accent-color:var(--ink)">
                        <x-field-error name="radius_meters"/>
                    </div>
                    <div class="field">
                        <label>عناوين شبكات الواي فاي (BSSID)</label>
                        <textarea class="input" name="wifi_bssids" dir="ltr" placeholder="aa:bb:cc:dd:ee:ff" style="min-height:70px">{{ old('wifi_bssids', implode("\n", $l['wifi_bssids'] ?? [])) }}</textarea>
                        <div class="hint">اختياري: سطر لكل شبكة. يساعد على التأكد أن الموظف داخل المبنى.</div>
                        <x-field-error name="wifi_bssids"/>
                    </div>
                    <label class="check"><input type="checkbox" name="require_wifi" value="1" @checked(old('require_wifi', $l['require_wifi']))><span><span class="t">الاتصال بإحدى هذه الشبكات إلزامي</span></span></label>
                    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $l['is_active']))><span><span class="t">المنطقة مفعّلة</span></span></label>
                </div>
                <div class="card-f"><button class="btn primary" type="submit"><x-icon name="check"/> حفظ</button><a class="btn ghost" href="{{ route('locations.index') }}">إلغاء</a></div>
            </div>
        </div>
    </div>
</form>

@if ($editing)
<div class="grid g-2" style="margin-top:18px">
    <div class="card" id="kiosk">
        <div class="card-h"><x-icon name="qr" style="width:18px;height:18px"/><h2>شاشة QR عند المدخل</h2></div>
        <div class="card-b stack">
            <p class="small muted" style="margin:0">افتح هذا الرابط على جهاز لوحي عند المدخل. يعرض رمزًا يتغير كل 30 ثانية، ويمسحه الموظف من التطبيق لتسجيل الحضور.</p>
            @if ($l['kiosk_url'] ?? null)
                <div class="hl"><a class="code" href="{{ $l['kiosk_url'] }}" target="_blank">{{ $l['kiosk_url'] }}</a></div>
            @endif
            <form method="POST" action="{{ route('locations.kiosk', $l['id']) }}" data-confirm="{{ ($l['kiosk_url'] ?? null) ? 'سيتوقف الرابط القديم. متابعة؟' : 'إنشاء رابط الشاشة؟' }}">
                @csrf<button class="btn">{{ ($l['kiosk_url'] ?? null) ? 'إنشاء رابط جديد' : 'إنشاء رابط الشاشة' }}</button>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-h"><x-icon name="trash" style="width:18px;height:18px;color:var(--red)"/><h2>حذف المنطقة</h2></div>
        <div class="card-b stack">
            <p class="small muted" style="margin:0">يعمل عليها {{ $l['users_count'] ?? 0 }} موظف. بعد الحذف لن يستطيعوا تسجيل الحضور حتى تحدد لهم منطقة أخرى. يمكنك إيقافها بدل حذفها.</p>
            <form method="POST" action="{{ route('locations.destroy', $l['id']) }}" data-confirm="حذف منطقة العمل نهائيًا؟">@csrf @method('DELETE')<button class="btn red">حذف المنطقة</button></form>
        </div>
    </div>
</div>
@endif
@endsection

@push('head')<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">@endpush
@push('scripts')
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>
(function () {
    var lat = document.getElementById('lat'), lng = document.getElementById('lng');
    var radius = document.getElementById('radius'), radiusLabel = document.getElementById('radius-label');
    var shapeInput = document.getElementById('shape'), polyInput = document.getElementById('polygon');
    var help = document.getElementById('shape-help');
    var center = [parseFloat(lat.value) || 32.82, parseFloat(lng.value) || 13.01];

    var map = L.map('loc-map').setView(center, 17);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);

    var marker = L.marker(center, { draggable: true }).addTo(map);
    var circle = L.circle(center, { radius: parseInt(radius.value, 10), color: '#c9a45c', weight: 2, fillOpacity: .12 }).addTo(map);
    var points = [];
    try { points = JSON.parse(polyInput.value || '[]') || []; } catch (e) { points = []; }
    var poly = L.polygon(points, { color: '#c9a45c', weight: 2, fillOpacity: .12 });
    var vertices = L.layerGroup();

    function setCenter(ll) {
        marker.setLatLng(ll); circle.setLatLng(ll);
        lat.value = ll.lat.toFixed(7); lng.value = ll.lng.toFixed(7);
    }
    function drawPoly() {
        poly.setLatLngs(points); vertices.clearLayers();
        points.forEach(function (p) { L.circleMarker(p, { radius: 5, color: '#15171b', fillColor: '#fff', fillOpacity: 1, weight: 2 }).addTo(vertices); });
        polyInput.value = points.length ? JSON.stringify(points) : '';
        if (points.length) {
            var la = 0, lo = 0; points.forEach(function (p) { la += p[0]; lo += p[1]; });
            lat.value = (la / points.length).toFixed(7); lng.value = (lo / points.length).toFixed(7);
        }
    }
    function mode(m) {
        shapeInput.value = m;
        document.querySelectorAll('[data-shape]').forEach(function (b) { b.classList.toggle('on', b.dataset.shape === m); });
        var isPoly = m === 'polygon';
        document.getElementById('radius-field').classList.toggle('hidden', isPoly);
        document.getElementById('poly-undo').classList.toggle('hidden', !isPoly);
        document.getElementById('poly-clear').classList.toggle('hidden', !isPoly);
        if (isPoly) {
            map.removeLayer(marker); map.removeLayer(circle); poly.addTo(map); vertices.addTo(map); drawPoly();
            help.textContent = 'اضغط على الخريطة لإضافة نقاط حدود المبنى (3 نقاط على الأقل).';
        } else {
            map.removeLayer(poly); map.removeLayer(vertices); marker.addTo(map); circle.addTo(map);
            help.textContent = 'اسحب العلامة أو اضغط على الخريطة لتحديد المركز.';
        }
    }

    marker.on('drag', function (e) { setCenter(e.target.getLatLng()); });
    map.on('click', function (e) {
        if (shapeInput.value === 'polygon') { points.push([+e.latlng.lat.toFixed(7), +e.latlng.lng.toFixed(7)]); drawPoly(); }
        else { setCenter(e.latlng); }
    });
    radius.addEventListener('input', function () { circle.setRadius(parseInt(radius.value, 10)); radiusLabel.textContent = radius.value; });
    [lat, lng].forEach(function (el) { el.addEventListener('change', function () {
        var ll = L.latLng(parseFloat(lat.value), parseFloat(lng.value)); setCenter(ll); map.panTo(ll);
    }); });
    document.querySelectorAll('[data-shape]').forEach(function (b) { b.addEventListener('click', function () { mode(b.dataset.shape); }); });
    document.getElementById('poly-undo').addEventListener('click', function () { points.pop(); drawPoly(); });
    document.getElementById('poly-clear').addEventListener('click', function () { points = []; drawPoly(); });

    // Place search (OpenStreetMap Nominatim, free).
    function search() {
        var q = document.getElementById('place-search').value.trim();
        if (!q) { return; }
        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&accept-language=ar&q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.length) { alert('لم يتم العثور على المكان.'); return; }
                var ll = L.latLng(parseFloat(res[0].lat), parseFloat(res[0].lon));
                map.setView(ll, 17);
                if (shapeInput.value === 'circle') { setCenter(ll); }
            });
    }
    document.getElementById('place-go').addEventListener('click', search);
    document.getElementById('place-search').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); search(); } });

    mode(shapeInput.value);
    if (shapeInput.value === 'polygon' && points.length) { map.fitBounds(poly.getBounds().pad(0.3)); }
})();
</script>
@endpush
