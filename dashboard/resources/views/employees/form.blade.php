@php $editing = isset($e['id']); $v = fn ($k, $d = null) => old($k, $e[$k] ?? $d); @endphp
@extends('layouts.app')
@section('title', $editing ? 'تعديل: '.$e['name'] : 'موظف جديد')
@section('crumb')<a href="{{ route('employees.index') }}">الموظفون</a>@if ($editing) / <a href="{{ route('employees.show', $e['id']) }}">{{ $e['name'] }}</a>@endif @endsection

@section('content')
<form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('employees.update', $e['id']) : route('employees.store') }}">
    @csrf
    @if ($editing) @method('PUT') @endif

    <div class="grid g-side">
        <div class="stack">
            <div class="card">
                <div class="card-h"><h2>البيانات الأساسية</h2></div>
                <div class="card-b form-grid">
                    <div class="field">
                        <label>الاسم الكامل *</label>
                        <input class="input @error('name') is-err @enderror" name="name" value="{{ $v('name') }}" required maxlength="191">
                        <x-field-error name="name"/>
                    </div>
                    <div class="field">
                        <label>المسمى الوظيفي</label>
                        <input class="input" name="job_title" value="{{ $v('job_title') }}" maxlength="191" placeholder="مثال: مهندس شبكات">
                        <x-field-error name="job_title"/>
                    </div>
                    <div class="field">
                        <label>الرقم الوظيفي</label>
                        <input class="input @error('employee_code') is-err @enderror" name="employee_code" value="{{ $v('employee_code') }}" dir="ltr" maxlength="50" placeholder="IT-001">
                        <div class="hint">يستخدمه الموظف لتسجيل الدخول في التطبيق (أو البريد).</div>
                        <x-field-error name="employee_code"/>
                    </div>
                    <div class="field">
                        <label>البريد الإلكتروني *</label>
                        <input class="input @error('email') is-err @enderror" type="email" name="email" value="{{ $v('email') }}" required dir="ltr">
                        <x-field-error name="email"/>
                    </div>
                    <div class="field">
                        <label>رقم الهاتف</label>
                        <input class="input" name="phone" value="{{ $v('phone') }}" dir="ltr" maxlength="50" placeholder="09xxxxxxxx">
                        <x-field-error name="phone"/>
                    </div>
                    <div class="field">
                        <label>{{ $editing ? 'كلمة مرور جديدة' : 'كلمة المرور *' }}</label>
                        <input class="input @error('password') is-err @enderror" type="password" name="password" {{ $editing ? '' : 'required' }} minlength="6" dir="ltr" autocomplete="new-password">
                        <div class="hint">{{ $editing ? 'اتركها فارغة لإبقاء كلمة المرور الحالية.' : '6 أحرف على الأقل. يمكن للموظف تغييرها من التطبيق.' }}</div>
                        <x-field-error name="password"/>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-h"><h2>العمل والدوام</h2></div>
                <div class="card-b form-grid">
                    <div class="field">
                        <label>القسم</label>
                        <select class="input" name="department_id">
                            <option value="">— بدون —</option>
                            @foreach ($lookups['departments'] as $d)<option value="{{ $d['id'] }}" @selected($v('department_id') == $d['id'])>{{ $d['name'] }}</option>@endforeach
                        </select>
                        <x-field-error name="department_id"/>
                    </div>
                    <div class="field">
                        <label>منطقة العمل</label>
                        <select class="input" name="work_location_id">
                            <option value="">— بدون —</option>
                            @foreach ($lookups['locations'] as $l)<option value="{{ $l['id'] }}" @selected($v('work_location_id') == $l['id'])>{{ $l['name'] }}{{ $l['is_active'] ? '' : ' (متوقفة)' }}</option>@endforeach
                        </select>
                        <div class="hint">المكان الذي يُسمح بتسجيل الحضور داخله.</div>
                        <x-field-error name="work_location_id"/>
                    </div>
                    <div class="field">
                        <label>الدوام</label>
                        <select class="input" name="shift_id">
                            <option value="">— بدون —</option>
                            @foreach ($lookups['shifts'] as $s)<option value="{{ $s['id'] }}" @selected($v('shift_id') == $s['id'])>{{ $s['label'] }}</option>@endforeach
                        </select>
                        <x-field-error name="shift_id"/>
                    </div>
                    <div class="field">
                        <label>أيام الإجازة السنوية *</label>
                        <input class="input" type="number" name="annual_leave_days" value="{{ $v('annual_leave_days', 30) }}" min="0" max="365" required>
                        <x-field-error name="annual_leave_days"/>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-h"><h2>التحقق والصور</h2></div>
                <div class="card-b form-grid">
                    <div class="field">
                        <label>قاعدة السيلفي الدوري</label>
                        <select class="input" name="selfie_policy_id">
                            <option value="">القاعدة الافتراضية</option>
                            @foreach ($lookups['policies'] as $p)<option value="{{ $p['id'] }}" @selected($v('selfie_policy_id') == $p['id'])>{{ $p['name'] }}{{ $p['is_default'] ? ' (الافتراضية)' : '' }}</option>@endforeach
                        </select>
                        <x-field-error name="selfie_policy_id"/>
                    </div>
                    <div class="field">
                        <label>صورة عند تسجيل الحضور</label>
                        <select class="input" name="check_in_photo">
                            <option value="">حسب الإعداد العام</option>
                            <option value="required" @selected($v('check_in_photo') === 'required')>مطلوبة</option>
                            <option value="off" @selected($v('check_in_photo') === 'off')>غير مطلوبة</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>نوع صورة الحضور</label>
                        <select class="input" name="check_in_photo_kind">
                            <option value="">حسب الإعداد العام</option>
                            <option value="selfie" @selected($v('check_in_photo_kind') === 'selfie')>سيلفي للوجه</option>
                            <option value="office" @selected($v('check_in_photo_kind') === 'office')>صورة لمكان العمل</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>صورة الوجه المرجعية</label>
                        <input class="input" type="file" name="face_photo" accept="image/*">
                        <div class="hint">صورة واضحة للوجه تُقارن بها صور السيلفي. {{ ($e['has_face_photo'] ?? false) ? 'توجد صورة حالية؛ اختر ملفًا لاستبدالها.' : '' }}</div>
                        <x-field-error name="face_photo"/>
                    </div>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-h"><h2>الحالة والاستثناءات</h2></div>
                <div class="card-b stack">
                    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))>
                        <span><span class="t">الحساب نشط</span><span class="d" style="display:block">الموظف الموقوف لا يستطيع استخدام التطبيق.</span></span></label>
                    <label class="check"><input type="checkbox" name="selfie_exempt" value="1" @checked($v('selfie_exempt'))>
                        <span><span class="t">معفى من السيلفي الدوري</span><span class="d" style="display:block">لن تُرسل له طلبات صور أثناء الدوام.</span></span></label>
                    <label class="check"><input type="checkbox" name="tracking_exempt" value="1" @checked($v('tracking_exempt'))>
                        <span><span class="t">معفى من تتبع الموقع</span><span class="d" style="display:block">لا تُسجَّل حالات الخروج من المنطقة.</span></span></label>
                </div>
                <div class="card-f">
                    <button class="btn primary" type="submit"><x-icon name="check"/> {{ $editing ? 'حفظ التعديلات' : 'إضافة الموظف' }}</button>
                    <a class="btn ghost" href="{{ $editing ? route('employees.show', $e['id']) : route('employees.index') }}">إلغاء</a>
                </div>
            </div>
            @unless ($editing)
                <div class="alert info"><x-icon name="info"/><div class="small">بعد الحفظ، يسجّل الموظف الدخول في تطبيق الهاتف بالرقم الوظيفي (أو البريد) وكلمة المرور. أول هاتف يُعتمد تلقائيًا.</div></div>
            @endunless
        </div>
    </div>
</form>
@endsection
