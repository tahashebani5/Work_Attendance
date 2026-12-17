@extends('layouts.plain')
@section('title', 'انتهت صلاحية الصفحة')
@section('content')
    <h2 style="margin:0 0 8px">انتهت صلاحية الصفحة</h2>
    <p class="muted">بقيت الصفحة مفتوحة وقتًا طويلًا. أعد تحميلها ثم حاول مرة أخرى.</p>
    <a class="btn primary" href="{{ url()->previous() }}">رجوع</a>
@endsection
