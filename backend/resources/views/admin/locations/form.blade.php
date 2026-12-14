@extends('admin.layout')
@section('title', $location->exists ? __('Edit work area') : __('Add work area'))

@section('content')
<header class="ph">
    <div style="display:flex;flex-direction:column;gap:6px">
        <nav class="crumb" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('admin.locations.index') }}">{{ __('Work areas') }}</a> / {{ $location->exists ? __('Edit work area') : __('Add work area') }}</nav>
        <h1>{{ $location->exists ? $location->name : __('New work area') }}</h1>
        @if ($location->exists)<span class="sub" style="font-size:13px">{{ __(':n employees assigned', ['n' => $location->users()->count()]) }}</span>@endif
    </div>
    <div class="tools">
        <a class="b2" href="{{ route('admin.locations.index') }}">{{ __('Cancel') }}</a>
        <button class="b1" type="submit" form="areaForm">{{ __('Save work area') }}</button>
    </div>
</header>

<div class="cols">
    <form id="areaForm" method="POST" action="{{ $location->exists ? route('admin.locations.update', $location) : route('admin.locations.store') }}" class="card narrow">
        @csrf
        @if ($location->exists) @method('PUT') @endif
        <h2>{{ __('Details') }}</h2>
        <label class="f">{{ __('Name') }}<input name="name" value="{{ old('name', $location->name) }}" required placeholder="{{ __('Head office') }}"></label>
        <label class="f">{{ __('Address') }}<textarea name="address" maxlength="191" rows="2">{{ old('address', $location->address) }}</textarea></label>
        <div class="grid2" style="grid-template-columns:1fr 1fr">
            <label class="f">{{ __('Latitude') }}<input type="number" step="0.0000001" id="latitude" name="latitude" value="{{ old('latitude', $location->latitude) }}" required></label>
            <label class="f">{{ __('Longitude') }}<input type="number" step="0.0000001" id="longitude" name="longitude" value="{{ old('longitude', $location->longitude) }}" required></label>
        </div>
        @php($shape = old('shape', $location->hasPolygon() ? 'polygon' : 'circle'))
        <fieldset class="f" style="border:0;padding:0;margin:0">
            <legend style="padding:0;margin-bottom:6px">{{ __('Shape of the area') }}</legend>
            <div class="segs" role="radiogroup">
                <label><input type="radio" name="shape" value="circle" @checked($shape === 'circle')><span>{{ __('Circle') }}</span></label>
                <label><input type="radio" name="shape" value="polygon" @checked($shape === 'polygon')><span>{{ __('Draw on map') }}</span></label>
            </div>
            <span class="help">{{ __('Draw the exact outline for buildings that are long or irregular, so the street outside does not count as inside.') }}</span>
        </fieldset>
        <input type="hidden" id="polygon" name="polygon" value="{{ old('polygon', $location->hasPolygon() ? json_encode($location->polygon) : '') }}">
        @error('polygon')<span class="help" style="color:var(--red2)">{{ $message }}</span>@enderror
        <div class="f" id="radiusBox">
            <label for="radiusRange">{{ __('Radius') }}</label>
            <div style="display:flex;align-items:center;gap:12px">
                <input id="radiusRange" type="range" min="30" max="1000" step="10" value="{{ old('radius_meters', $location->radius_meters) }}" style="flex:1;height:auto;border:0;padding:0" aria-describedby="radius-hint">
                <input id="radius" name="radius_meters" type="number" min="30" max="5000" value="{{ old('radius_meters', $location->radius_meters) }}" style="width:96px" aria-label="{{ __('Radius in metres') }}" required>
                <span class="muted">{{ __('m') }}</span>
            </div>
            <span id="radius-hint" class="help">{{ __('100–200 m recommended. Phone GPS can be off by 20–50 m indoors.') }}</span>
        </div>
        <label class="opt"><div><b>{{ __('Area active') }}</b><span>{{ __('Employees can check in here') }}</span></div>
            <input class="switch" type="checkbox" name="is_active" value="1" @checked(old('is_active', $location->is_active ?? true))></label>

        <h2 style="margin-top:18px">{{ __('Office Wi-Fi') }}</h2>
        <label class="f">{{ __('Wi-Fi router addresses (BSSID)') }}
            <textarea name="wifi_bssids" rows="3" dir="ltr" placeholder="aa:bb:cc:dd:ee:ff" style="font-family:monospace">{{ old('wifi_bssids', $location->wifi_bssids) }}</textarea>
            <span class="help">{{ __('One per line. The app shows the address of the Wi-Fi the phone is connected to on the check-in screen.') }}</span>
            @error('wifi_bssids')<span class="help" style="color:var(--red2)">{{ $message }}</span>@enderror
        </label>
        <label class="opt"><div><b>{{ __('Require office Wi-Fi to check in') }}</b><span>{{ __('GPS alone is not enough: the phone must also be connected to one of these routers.') }}</span></div>
            <input class="switch" type="checkbox" name="require_wifi" value="1" @checked(old('require_wifi', $location->require_wifi))></label>
    </form>

    <section class="card wide" style="padding:16px">
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <label class="search" style="flex:1">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#5B6474" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M21 21l-4.3-4.3"></path></svg>
                <input type="search" id="search" style="width:100%" aria-label="{{ __('Search for a place') }}" placeholder="{{ __('Search a place or address…') }}">
            </label>
            <button type="button" class="b2" id="searchBtn">{{ __('Search') }}</button>
            <button type="button" class="b2" id="myLocation">{{ __('Use my location') }}</button>
        </div>
        <div id="results" style="display:flex;flex-wrap:wrap;gap:6px"></div>
        <div id="map" class="map tall"></div>
        <span class="help" id="mapHelp" data-circle="{{ __('Click the map or drag the pin to set the center.') }}" data-polygon="{{ __('Click the map to add corners of the area. Drag a corner to move it.') }}"></span>
        <div id="polyTools" style="display:none;gap:8px">
            <button type="button" class="b2 bs" id="polyUndo">{{ __('Undo last point') }}</button>
            <button type="button" class="b2 bs danger" id="polyClear">{{ __('Clear shape') }}</button>
            <span class="muted" id="polyCount"></span>
        </div>
    </section>

    @if ($location->exists)
    <section class="card narrow" id="kiosk">
        <h2>{{ __('QR kiosk') }}</h2>
        <p class="muted" style="margin:0">{{ __('Put a tablet at the entrance showing a QR code that changes every 30 seconds. Employees scan it with the app to check in, which proves they are really here.') }}</p>
        @if ($location->kiosk_token)
            @php($kioskUrl = route('kiosk.show', $location->kiosk_token))
            <label class="f">{{ __('Kiosk link (keep it private)') }}<input readonly dir="ltr" value="{{ $kioskUrl }}" onclick="this.select()"></label>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="b1" href="{{ $kioskUrl }}" target="_blank" rel="noopener">{{ __('Open kiosk') }}</a>
                <form method="POST" action="{{ route('admin.locations.kiosk', $location) }}" onsubmit="return confirm(@js(__('The current kiosk link will stop working. Continue?')))">@csrf<button class="b2">{{ __('New link') }}</button></form>
            </div>
        @else
            <form method="POST" action="{{ route('admin.locations.kiosk', $location) }}">@csrf<button class="b1">{{ __('Create kiosk link') }}</button></form>
        @endif
    </section>
    @endif
</div>
@endsection

@include('admin.partials.leaflet')
@push('scripts')
<script>
(function () {
    const t = {!! json_encode(['searching' => __('Searching…'), 'none' => __('No place found.'), 'failed' => __('Search is not available right now. Click on the map instead.'), 'noGeo' => __('Your browser could not read your location.')]) !!};
    const lat = document.getElementById('latitude'), lng = document.getElementById('longitude');
    const radius = document.getElementById('radius'), range = document.getElementById('radiusRange');
    const start = [parseFloat(lat.value) || 32.8872, parseFloat(lng.value) || 13.1913];

    const map = L.map('map').setView(start, 17);
    osmLayer().addTo(map);
    const marker = L.marker(start, { draggable: true }).addTo(map);
    const circle = L.circle(start, { radius: parseInt(radius.value) || 150, color: '#0B6B5C', weight: 2.5, fillOpacity: .13 }).addTo(map);

    function showRadius() {
        const r = parseInt(radius.value) || 0;
        circle.setRadius(r);
        marker.bindTooltip(r + ' m', { permanent: true, direction: 'right', offset: [12, -14] }).openTooltip();
    }
    function setCenter(p, pan) {
        marker.setLatLng(p); circle.setLatLng(p);
        lat.value = p.lat.toFixed(7); lng.value = p.lng.toFixed(7);
        if (pan) map.setView(p, Math.max(map.getZoom(), 17));
    }

    map.on('click', e => { if (document.querySelector('input[name=shape]:checked').value === 'circle') setCenter(e.latlng); });
    marker.on('drag', e => setCenter(e.target.getLatLng()));
    radius.addEventListener('input', () => { range.value = radius.value; showRadius(); });
    range.addEventListener('input', () => { radius.value = range.value; showRadius(); });
    [lat, lng].forEach(i => i.addEventListener('change', () => {
        const p = L.latLng(parseFloat(lat.value), parseFloat(lng.value));
        if (!isNaN(p.lat) && !isNaN(p.lng)) setCenter(p, true);
    }));
    showRadius();

    // Drawing a polygon instead of a circle.
    const polyInput = document.getElementById('polygon'), help = document.getElementById('mapHelp');
    const polyTools = document.getElementById('polyTools'), radiusBox = document.getElementById('radiusBox');
    let points = []; try { points = JSON.parse(polyInput.value || '[]') || []; } catch (e) { points = []; }
    const poly = L.polygon([], { color: '#0B6B5C', weight: 2.5, fillOpacity: .13 });
    let corners = [];
    const shape = () => document.querySelector('input[name=shape]:checked').value;
    function drawPoly() {
        corners.forEach(c => map.removeLayer(c)); corners = [];
        poly.setLatLngs(points);
        points.forEach((p, i) => {
            const c = L.circleMarker(p, { radius: 6, color: '#08473D', fillColor: '#fff', fillOpacity: 1, weight: 2 }).addTo(map);
            c.on('mousedown', () => { map.dragging.disable(); map.on('mousemove', move); map.once('mouseup', () => { map.off('mousemove', move); map.dragging.enable(); }); });
            function move(e) { points[i] = [+e.latlng.lat.toFixed(7), +e.latlng.lng.toFixed(7)]; poly.setLatLngs(points); c.setLatLng(e.latlng); save(); }
            corners.push(c);
        });
        save();
    }
    function save() {
        polyInput.value = points.length ? JSON.stringify(points) : '';
        document.getElementById('polyCount').textContent = points.length + ' / 3+';
    }
    function applyShape() {
        const isPoly = shape() === 'polygon';
        help.textContent = help.dataset[isPoly ? 'polygon' : 'circle'];
        polyTools.style.display = isPoly ? 'flex' : 'none';
        radiusBox.style.display = isPoly ? 'none' : '';
        if (isPoly) { map.removeLayer(circle); map.removeLayer(marker); poly.addTo(map); drawPoly(); if (points.length > 2) map.fitBounds(poly.getBounds(), { padding: [30, 30] }); }
        else { map.removeLayer(poly); corners.forEach(c => map.removeLayer(c)); corners = []; circle.addTo(map); marker.addTo(map); }
    }
    document.querySelectorAll('input[name=shape]').forEach(r => r.addEventListener('change', applyShape));
    document.getElementById('polyUndo').addEventListener('click', () => { points.pop(); drawPoly(); });
    document.getElementById('polyClear').addEventListener('click', () => { points = []; drawPoly(); });
    map.on('click', e => { if (shape() === 'polygon') { points.push([+e.latlng.lat.toFixed(7), +e.latlng.lng.toFixed(7)]); drawPoly(); } });
    applyShape();

    document.getElementById('myLocation').addEventListener('click', () => {
        if (!navigator.geolocation) { alert(t.noGeo); return; }
        navigator.geolocation.getCurrentPosition(
            pos => setCenter(L.latLng(pos.coords.latitude, pos.coords.longitude), true),
            () => alert(t.noGeo), { enableHighAccuracy: true, timeout: 15000 });
    });

    const search = document.getElementById('search'), results = document.getElementById('results');
    async function runSearch() {
        const q = search.value.trim();
        if (!q) return;
        results.innerHTML = '';
        results.append(Object.assign(document.createElement('span'), { className: 'muted', textContent: t.searching }));
        try {
            const res = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=5&q=' + encodeURIComponent(q));
            const places = await res.json();
            results.innerHTML = '';
            if (!places.length) { results.append(Object.assign(document.createElement('span'), { className: 'muted', textContent: t.none })); return; }
            places.forEach(p => {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'b2 bs';
                b.textContent = p.display_name.length > 70 ? p.display_name.slice(0, 70) + '…' : p.display_name;
                b.onclick = () => { setCenter(L.latLng(parseFloat(p.lat), parseFloat(p.lon)), true); results.innerHTML = ''; };
                results.appendChild(b);
            });
        } catch (e) {
            results.innerHTML = '';
            results.append(Object.assign(document.createElement('span'), { className: 'muted', textContent: t.failed }));
        }
    }
    document.getElementById('searchBtn').addEventListener('click', runSearch);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); runSearch(); } });
})();
</script>
@endpush
