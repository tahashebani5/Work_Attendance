@extends('layouts.app')
@section('title', 'تغيير كلمة المرور')
@section('content')
<div class="card" style="max-width:560px">
    <div class="card-h"><x-icon name="key" style="width:18px;height:18px"/><h2>كلمة المرور الخاصة بك</h2></div>
    <form method="POST" action="{{ route('password.update') }}" class="card-b stack">
        @csrf @method('PUT')
        <div class="field">
            <label>كلمة المرور الحالية</label>
            <input class="input" type="password" name="current_password" required dir="ltr">
            <x-field-error name="current_password"/>
        </div>
        <div class="field">
            <label>كلمة المرور الجديدة</label>
            <input class="input" type="password" name="password" required minlength="8" dir="ltr">
            <div class="hint">8 أحرف على الأقل.</div>
            <x-field-error name="password"/>
        </div>
        <div class="field">
            <label>تأكيد كلمة المرور الجديدة</label>
            <input class="input" type="password" name="password_confirmation" required dir="ltr">
        </div>
        <div><button class="btn primary" type="submit">حفظ كلمة المرور</button></div>
    </form>
</div>
@endsection
