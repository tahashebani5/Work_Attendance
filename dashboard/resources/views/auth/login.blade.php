<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('layouts.head')
    <title>تسجيل الدخول · {{ config('app.name') }}</title>
</head>
<body>
<div class="auth">
    <div class="art">
        <img src="{{ asset('images/logo.png') }}" alt="شعار مصلحة السجل التجاري">
        <h1>مصلحة السجل التجاري</h1>
        <p>فرع جنزور — لوحة تحكم نظام الحضور والغياب لموظفي قسم تقنية المعلومات</p>
        <div class="stripe"><i></i><i></i><i></i></div>
    </div>
    <div class="form">
        <div class="box">
            <h2>تسجيل الدخول</h2>
            <p class="muted" style="margin:0 0 22px">للمسؤولين ومديري الأقسام فقط.</p>

            @if (session('status'))
                <div class="alert ok"><x-icon name="check"/><div>{{ session('status') }}</div></div>
            @endif

            <form method="POST" action="{{ url('login') }}" class="stack">
                @csrf
                <div class="field">
                    <label for="email">البريد الإلكتروني</label>
                    <input class="input @error('email') is-err @enderror" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
                    <x-field-error name="email"/>
                </div>
                <div class="field">
                    <label for="password">كلمة المرور</label>
                    <input class="input @error('password') is-err @enderror" id="password" type="password" name="password" required autocomplete="current-password" dir="ltr">
                    <x-field-error name="password"/>
                </div>
                <label class="toggle"><input type="checkbox" name="remember" value="1"> تذكرني لمدة أسبوعين</label>
                <button class="btn primary" type="submit" style="width:100%;padding:13px">دخول</button>
            </form>

            <p class="small faint" style="margin-top:28px;text-align:center">© {{ date('Y') }} مصلحة السجل التجاري · قسم تقنية المعلومات</p>
        </div>
    </div>
</div>
</body>
</html>
