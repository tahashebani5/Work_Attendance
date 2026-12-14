@php($rtl = app()->getLocale() === 'ar')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Sign in') }} · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
    @include('admin.partials.styles')
    <style>
        .login{display:flex;flex-wrap:wrap;min-height:100vh}
        .login .art{flex:1 1 420px;background:var(--navy);color:#C4CCDA;padding:32px 40px;display:flex;flex-direction:column;justify-content:space-between;gap:32px}
        .login .art h2{margin:0;color:#fff;font-size:30px;line-height:1.25;letter-spacing:-.02em;max-width:420px}
        .login .art p{margin:10px 0 0;font-size:15px;line-height:1.6;max-width:420px}
        .login .art svg.pic{width:100%;max-width:360px}
        .login .side-form{flex:1 1 420px;display:flex;align-items:center;justify-content:center;padding:40px 24px;background:#fff}
        .login form{width:100%;max-width:400px;display:flex;flex-direction:column;gap:18px}
        .login h1{margin:0;font-size:26px;letter-spacing:-.02em}
        .login .lang{align-self:flex-end;font-weight:600;text-decoration:none;font-size:14px}
        .login .remember{display:flex;align-items:center;gap:10px;font-size:14px;color:var(--text2)}
        .login .b1{height:46px;font-size:15px}
    </style>
</head>
<body>
<div class="login">
    <section class="art">
        <div class="brand">
            <div class="logo"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"></path><path d="M9 10l2 2 4-4"></path></svg></div>
            <b style="color:#fff;font-size:18px">{{ config('app.name') }}</b>
        </div>
        <div>
            <svg class="pic" viewBox="0 0 300 180" aria-hidden="true">
                <circle cx="150" cy="90" r="78" fill="#0B6B5C" fill-opacity="0.16" stroke="#0E8A76" stroke-width="2" stroke-dasharray="6 6"></circle>
                <circle cx="150" cy="90" r="40" fill="#0B6B5C" fill-opacity="0.18"></circle>
                <path d="M150 112s-16-14-16-26a16 16 0 0 1 32 0c0 12-16 26-16 26z" fill="#0B6B5C"></path>
                <circle cx="150" cy="86" r="6" fill="#fff"></circle>
                <g stroke="#15211E" stroke-width="3">
                    <circle cx="105" cy="70" r="7" fill="#22C55E"></circle><circle cx="190" cy="120" r="7" fill="#22C55E"></circle>
                    <circle cx="120" cy="130" r="7" fill="#22C55E"></circle><circle cx="200" cy="60" r="7" fill="#22C55E"></circle>
                    <circle cx="262" cy="40" r="7" fill="#EF4444"></circle>
                </g>
            </svg>
            <h2>{{ __('See who is at work, right now.') }}</h2>
            <p>{{ __('Check-ins inside your work areas, exits with reasons, and selfie checks — in one place for HR and managers.') }}</p>
        </div>
        <span class="sub" style="color:#93A0B8">© {{ now()->year }} {{ config('app.name') }} · {{ __('Admin console') }}</span>
    </section>

    <section class="side-form">
        <form method="POST" action="{{ route('admin.login') }}">
            @csrf
            <a class="lang" href="{{ route('admin.lang', $rtl ? 'en' : 'ar') }}" lang="{{ $rtl ? 'en' : 'ar' }}">{{ $rtl ? 'English' : 'العربية' }}</a>
            <div>
                <h1>{{ __('Sign in to the admin console') }}</h1>
                <p class="muted" style="margin:8px 0 0">{{ __('For HR and managers only. Employees use the mobile app.') }}</p>
            </div>
            <label class="f">{{ __('Email') }}
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </label>
            <label class="f">{{ __('Password') }}
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <label class="remember"><input type="checkbox" name="remember" value="1"> {{ __('Keep me signed in on this computer') }}</label>
            <button class="b1" type="submit">{{ __('Sign in') }}</button>
            @if ($errors->any())
                <div class="flash err" role="alert">{{ $errors->first() }}</div>
            @endif
        </form>
    </section>
</div>
</body>
</html>
