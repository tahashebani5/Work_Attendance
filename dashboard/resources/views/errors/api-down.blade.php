@extends('layouts.plain')
@section('title', 'الخادم غير متاح')
@section('content')
    <h2 style="margin:0 0 8px">تعذّر الاتصال بخادم النظام</h2>
    <p class="muted">{{ $exception->getMessage() }}</p>
    <div class="alert info" style="text-align:start"><x-icon name="info"/><div class="small">
        شغّل الخادم من مجلد <span class="code">backend</span> بالأمر:<br>
        <span class="code">php artisan serve --host=0.0.0.0 --port=8000</span><br>
        وتأكد أن <span class="code">SIJIL_API_URL</span> في ملف <span class="code">.env</span> الخاص بلوحة التحكم يشير إليه.
    </div></div>
    <a class="btn primary" href="{{ url()->current() }}">إعادة المحاولة</a>
@endsection
