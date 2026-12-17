@extends('layouts.plain')
@section('title', 'غير مسموح')
@section('content')
    <h2 style="margin:0 0 8px">غير مسموح</h2>
    <p class="muted">{{ $exception?->getMessage() ?: 'ليست لديك صلاحية لفتح هذه الصفحة.' }}</p>
    <a class="btn primary" href="{{ url('/dashboard') }}">العودة إلى الرئيسية</a>
@endsection
