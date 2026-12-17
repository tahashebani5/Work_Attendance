@extends('layouts.app')
@section('title', 'الموظفون')
@section('crumb', $result['totals']['active'].' نشط من أصل '.$result['totals']['all'])

@section('actions')
    @if (is_admin())
        <a class="btn primary" href="{{ route('employees.create') }}"><x-icon name="plus"/> موظف جديد</a>
    @endif
@endsection

@section('content')
    @if (is_admin() && count($result['pending_devices']))
        <div class="card" style="margin-bottom:18px;border-color:#efdfbc">
            <div class="card-h" style="background:var(--gold-soft);border-radius:var(--radius) var(--radius) 0 0">
                <x-icon name="phone" style="width:18px;height:18px;color:#94702a"/>
                <h2>هواتف جديدة بانتظار الموافقة</h2>
                <span class="sub">كل حساب مرتبط بهاتف واحد. وافق فقط إذا كان الهاتف للموظف نفسه.</span>
            </div>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th>الموظف</th><th>الهاتف</th><th>النظام</th><th>تنبيهات</th><th>وقت الطلب</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($result['pending_devices'] as $d)
                        <tr>
                            <td class="bold">{{ $d['user']['name'] ?? '' }} <span class="small muted">{{ $d['user']['employee_code'] ?? '' }}</span></td>
                            <td>{{ $d['model'] ?: '—' }}</td>
                            <td><span class="tag">{{ $d['platform'] ?: '—' }}</span> <span class="small muted">{{ $d['app_version'] }}</span></td>
                            <td>
                                @if ($d['is_rooted'])<span class="pill red">هاتف مكسور الحماية (Root)</span>@endif
                                @if ($d['is_emulator'])<span class="pill red">محاكي</span>@endif
                                @if (! $d['is_rooted'] && ! $d['is_emulator'])<span class="muted small">لا يوجد</span>@endif
                            </td>
                            <td class="small muted">{{ ago($d['created_at']) }}</td>
                            <td class="nowrap">
                                <form class="inline" method="POST" action="{{ route('devices.approve', $d['id']) }}">@csrf<button class="btn xs green"><x-icon name="check"/> موافقة</button></form>
                                <form class="inline" method="POST" action="{{ route('devices.destroy', $d['id']) }}" data-confirm="رفض هذا الهاتف وحذفه؟">@csrf @method('DELETE')<button class="btn xs red">رفض</button></form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card">
        <form method="GET" class="card-b filters" style="border-bottom:1px solid var(--line-2)">
            <div class="field grow">
                <label>بحث</label>
                <input class="input" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="الاسم أو الرقم الوظيفي أو البريد">
            </div>
            <div class="field">
                <label>القسم</label>
                <select class="input" name="department">
                    <option value="">الكل</option>
                    @foreach ($lookups['departments'] as $d)<option value="{{ $d['id'] }}" @selected(($filters['department'] ?? '') == $d['id'])>{{ $d['name'] }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label>منطقة العمل</label>
                <select class="input" name="area">
                    <option value="">الكل</option>
                    @foreach ($lookups['locations'] as $l)<option value="{{ $l['id'] }}" @selected(($filters['area'] ?? '') == $l['id'])>{{ $l['name'] }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label>الدوام</label>
                <select class="input" name="shift">
                    <option value="">الكل</option>
                    @foreach ($lookups['shifts'] as $s)<option value="{{ $s['id'] }}" @selected(($filters['shift'] ?? '') == $s['id'])>{{ $s['name'] }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label>الحالة</label>
                <select class="input" name="status">
                    <option value="">الكل</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>نشط</option>
                    <option value="disabled" @selected(($filters['status'] ?? '') === 'disabled')>موقوف</option>
                </select>
            </div>
            <div class="btns">
                <button class="btn primary" type="submit"><x-icon name="search"/> بحث</button>
                @if (array_filter($filters))<a class="btn ghost" href="{{ route('employees.index') }}">مسح</a>@endif
            </div>
        </form>

        @if (empty($result['data']))
            <x-empty title="لا يوجد موظفون" icon="users">جرّب تغيير البحث أو أضف موظفًا جديدًا.</x-empty>
        @else
            <form method="POST" action="{{ is_admin() ? route('employees.photo-rule') : '#' }}" id="bulk-form">
                @csrf
                <div class="tbl-wrap">
                    <table class="tbl">
                        <thead>
                        <tr>
                            @if (is_admin())<th style="width:36px"><input type="checkbox" data-check-all="employee_ids[]" title="تحديد الكل"></th>@endif
                            <th>الموظف</th><th>القسم</th><th>منطقة العمل</th><th>الدوام</th><th>الهاتف</th><th>صورة الحضور</th><th>الحالة</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($result['data'] as $e)
                            <tr class="row-link" data-href="{{ route('employees.show', $e['id']) }}">
                                @if (is_admin())<td><input type="checkbox" name="employee_ids[]" value="{{ $e['id'] }}"></td>@endif
                                <td>
                                    <div class="person">
                                        <x-avatar :name="$e['name']" :photo="$e['face_photo_path'] ? photo_url($e['face_photo_path']) : null"/>
                                        <div>
                                            <div class="n">{{ $e['name'] }}</div>
                                            <div class="s"><span class="ltr">{{ $e['employee_code'] ?: $e['email'] }}</span>{{ $e['job_title'] ? ' · '.$e['job_title'] : '' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $e['department']['name'] ?? '—' }}</td>
                                <td>{{ $e['work_location']['name'] ?? '—' }}</td>
                                <td class="small">@if ($e['shift']){{ $e['shift']['name'] }}<div class="muted"><span class="ltr">{{ $e['shift']['start_time'] }} – {{ $e['shift']['end_time'] }}</span></div>@else<span class="pill red">بدون دوام</span>@endif</td>
                                <td>
                                    @if ($e['pending_devices'])<span class="pill amber">بانتظار الموافقة</span>
                                    @elseif ($e['devices_count'])<span class="pill green"><i></i>مسجّل</span>
                                    @else<span class="muted small">لم يسجّل بعد</span>@endif
                                </td>
                                <td class="small">
                                    {{ $e['check_in_photo'] === 'off' ? 'غير مطلوبة' : ($e['check_in_photo'] === 'required' ? 'مطلوبة' : 'حسب الإعداد العام') }}
                                </td>
                                <td>@if ($e['is_active'])<span class="pill green"><i></i>نشط</span>@else<span class="pill">موقوف</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                @if (is_admin())
                    <div class="card-f">
                        <span class="small muted">المحدد: <b data-selected-count>0</b></span>
                        <button class="btn sm" type="button" data-open="bulk-dialog" data-needs-selection disabled><x-icon name="camera"/> تغيير قاعدة صورة الحضور للمحددين</button>
                    </div>

                    <dialog id="bulk-dialog">
                        <div class="card-h"><h3>قاعدة صورة الحضور</h3><button class="btn xs ghost" type="button" data-close style="margin-inline-start:auto"><x-icon name="x"/></button></div>
                        <div class="card-b stack">
                            <div class="form-grid">
                                <div class="field">
                                    <label>صورة عند تسجيل الحضور</label>
                                    <select class="input" name="check_in_photo">
                                        <option value="default">حسب الإعداد العام</option>
                                        <option value="required">مطلوبة</option>
                                        <option value="off">غير مطلوبة</option>
                                    </select>
                                </div>
                                <div class="field">
                                    <label>نوع الصورة</label>
                                    <select class="input" name="check_in_photo_kind">
                                        <option value="default">حسب الإعداد العام</option>
                                        <option value="selfie">سيلفي للوجه</option>
                                        <option value="office">صورة لمكان العمل</option>
                                    </select>
                                </div>
                            </div>
                            <div class="field">
                                <label>سبب التغيير (يُحفظ في السجل الدائم)</label>
                                <textarea class="input" name="reason" minlength="10" required placeholder="مثال: الموظفون في مهمة ميدانية هذا الأسبوع"></textarea>
                            </div>
                        </div>
                        <div class="card-f"><button class="btn primary" type="submit">تطبيق</button><button class="btn ghost" type="button" data-close>إلغاء</button></div>
                    </dialog>
                @endif
            </form>
            <x-pager :meta="$result['meta']"/>
        @endif
    </div>
@endsection
