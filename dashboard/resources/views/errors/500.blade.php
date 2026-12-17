@extends('layouts.plain')
@section('title', 'خطأ')
@section('content')
    <h2 style="margin:0 0 8px">حدث خطأ غير متوقع</h2>
    <p class="muted">راجع ملف <span class="code">storage/logs/laravel.log</span> لمعرفة التفاصيل.</p>
    <a class="btn primary" href="{{ url('/dashboard') }}">الرئيسية</a>
@endsection
