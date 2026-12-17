@extends('layouts.plain')
@section('title', 'غير موجود')
@section('content')
    <h2 style="margin:0 0 8px">الصفحة أو العنصر غير موجود</h2>
    <p class="muted">ربما تم حذفه، أو الرابط غير صحيح.</p>
    <a class="btn primary" href="{{ url('/dashboard') }}">العودة إلى الرئيسية</a>
@endsection
