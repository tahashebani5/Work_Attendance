<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $location->name }} · {{ __('Check in') }}</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 22px;
        font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; background: #0F172A; color: #fff; text-align: center; padding: 24px; }
    h1 { margin: 0; font-size: clamp(24px, 4vw, 40px); }
    p { margin: 0; color: #CBD5E1; font-size: clamp(15px, 2vw, 20px); }
    .qr { background: #fff; border-radius: 24px; padding: 22px; width: min(78vw, 62vh); aspect-ratio: 1; }
    .qr svg { width: 100%; height: 100%; display: block; }
    .bar { width: min(78vw, 62vh); height: 6px; background: #334155; border-radius: 3px; overflow: hidden; }
    .bar i { display: block; height: 100%; background: #22C55E; width: 100%; transition: width 1s linear; }
    .clock { font-size: clamp(28px, 5vw, 48px); font-weight: 700; font-variant-numeric: tabular-nums; }
    .offline { color: #FCA5A5; display: none; }
</style>
</head>
<body>
    <div class="clock" id="clock">{{ now()->format('H:i') }}</div>
    <h1>{{ $location->name }}</h1>
    <p>{{ __('Open the attendance app, tap Check in, then “Scan QR”.') }}</p>
    <div class="qr" id="qr" role="img" aria-label="{{ __('Check-in QR code') }}">{!! $svg !!}</div>
    <div class="bar" aria-hidden="true"><i id="bar"></i></div>
    <p class="offline" id="offline">{{ __('No connection. The code cannot refresh.') }}</p>
<script>
(function () {
    const url = @json(route('kiosk.code', request()->route('token')));
    const period = {{ $seconds }};
    const bar = document.getElementById('bar');
    let left = period - (Math.floor(Date.now() / 1000) % period);

    async function refresh() {
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!res.ok) throw new Error(res.status);
            const data = await res.json();
            document.getElementById('qr').innerHTML = data.svg;
            document.getElementById('clock').textContent = data.time;
            document.getElementById('offline').style.display = 'none';
            left = data.next_in;
        } catch (e) {
            document.getElementById('offline').style.display = 'block';
            left = 5;
        }
    }
    setInterval(() => {
        left -= 1;
        bar.style.width = Math.max(0, left / period * 100) + '%';
        if (left <= 0) refresh();
    }, 1000);
    // Keep the screen awake where the browser allows it.
    if ('wakeLock' in navigator) navigator.wakeLock.request('screen').catch(() => {});
})();
</script>
</body>
</html>
