@extends('layouts.plain')
@section('title', 'خطأ')
@section('content')
    <h2 style="margin:0 0 8px">حدث خطأ</h2>
    <p class="muted">{{ $exception->getMessage() }}</p>
    <div class="btns" style="justify-content:center">
        <a class="btn" href="{{ url()->previous() }}">رجوع</a>
        <a class="btn primary" href="{{ url('/dashboard') }}">الرئيسية</a>
    </div>
@endsection
