<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('layouts.head')
    <title>@yield('title') · {{ config('app.name') }}</title>
</head>
<body>
<div class="stripe"><i></i><i></i><i></i></div>
<div style="min-height:90vh;display:grid;place-items:center;padding:24px">
    <div class="card" style="max-width:520px;width:100%;text-align:center">
        <div class="card-b" style="padding:34px 28px">
            <img src="{{ asset('images/logo-160.png') }}" alt="" style="width:86px;height:86px;margin:0 auto 14px">
            @yield('content')
        </div>
    </div>
</div>
</body>
</html>
