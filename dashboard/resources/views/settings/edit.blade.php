@extends('layouts.app')
@section('title', 'إعدادات النظام')
@section('crumb', 'تُطبق على كل الموظفين (إلا من له استثناء في ملفه)')

@section('content')
<form method="POST" action="{{ route('settings.update') }}" class="card" style="max-width:860px">
    @csrf @method('PUT')
    <div class="card-b stack">
        @foreach (\App\Support\Labels::SETTINGS as $key => $options)
            @php
                $titles = [
                    'attendance_mode' => ['طريقة تسجيل الحضور', 'في الوضع التلقائي يُسجَّل الحضور عند دخول الموظف المنطقة دون صورة.'],
                    'check_in_photo' => ['صورة عند تسجيل الحضور', 'تُرفق صورة مع كل تسجيل حضور.'],
                    'check_in_photo_kind' => ['نوع صورة الحضور', 'سيلفي للوجه، أو صورة لمكان العمل.'],
                    'offline_check_in' => ['التسجيل دون إنترنت', 'يحفظ التطبيق الحضور في الهاتف ويرسله عند عودة الاتصال، ويُراجع وقته.'],
                ][$key];
            @endphp
            <div>
                <div class="section-t">{{ $titles[0] }}</div>
                <div class="form-grid">
                    @foreach ($options as $value => $text)
                        <label class="check"><input type="radio" name="{{ $key }}" value="{{ $value }}" @checked(old($key, $values[$key] ?? null) === $value)>
                            <span><span class="t">{{ $text }}</span></span></label>
                    @endforeach
                </div>
                <div class="hint small muted" style="margin-top:6px">{{ $titles[1] }}</div>
            </div>
        @endforeach
        <div class="field">
            <label>سبب التغيير (يُحفظ في السجل الدائم) *</label>
            <textarea class="input" name="reason" minlength="10" required placeholder="10 أحرف على الأقل">{{ old('reason') }}</textarea>
            <x-field-error name="reason"/>
        </div>
    </div>
    <div class="card-f"><button class="btn primary"><x-icon name="check"/> حفظ الإعدادات</button></div>
</form>
@endsection
