@extends('layouts.app')
@section('title', $e['name'])
@section('crumb')<a href="{{ route('employees.index') }}">الموظفون</a> / الملف@endsection

@section('actions')
    <a class="btn" href="{{ route('reports.index', ['user_id' => $e['id']]) }}"><x-icon name="chart"/> سجل حضوره</a>
    <a class="btn" href="{{ route('reports.monthly') }}"><x-icon name="calendar"/> الشهري</a>
    @if (is_admin())
        <a class="btn primary" href="{{ route('employees.edit', $e['id']) }}"><x-icon name="edit"/> تعديل البيانات</a>
    @endif
@endsection

@section('content')
<div class="grid g-side">
    <div class="stack">
        <div class="card">
            <div class="card-b" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
                <x-avatar size="lg" :name="$e['name']" :photo="$e['face_photo_path'] ? photo_url($e['face_photo_path']) : null"/>
                <div>
                    <div style="font-size:20px;font-weight:700">{{ $e['name'] }}</div>
                    <div class="muted">{{ $e['job_title'] ?: 'بدون مسمى وظيفي' }} · {{ $e['department']['name'] ?? 'بدون قسم' }}</div>
                    <div class="btns" style="margin-top:8px">
                        @if ($e['is_active'])<span class="pill green"><i></i>حساب نشط</span>@else<span class="pill red"><i></i>حساب موقوف</span>@endif
                        @if ($e['selfie_exempt'])<span class="pill gold">معفى من السيلفي</span>@endif
                        @if ($e['tracking_exempt'])<span class="pill gold">معفى من تتبع الموقع</span>@endif
                    </div>
                </div>
            </div>
            <div class="card-b" style="border-top:1px solid var(--line-2)">
                <dl class="kv">
                    <dt>الرقم الوظيفي (للدخول)</dt><dd class="ltr">{{ $e['employee_code'] ?: '—' }}</dd>
                    <dt>البريد الإلكتروني</dt><dd class="ltr">{{ $e['email'] }}</dd>
                    <dt>الهاتف</dt><dd class="ltr">{{ $e['phone'] ?: '—' }}</dd>
                    <dt>منطقة العمل</dt><dd>{{ $e['work_location']['name'] ?? '—' }}</dd>
                    <dt>الدوام</dt><dd>@if ($e['shift']){{ $e['shift']['name'] }} <span class="ltr muted">({{ $e['shift']['start_time'] }} – {{ $e['shift']['end_time'] }})</span>@else<span class="pill red">بدون دوام — لا يستطيع تسجيل الحضور</span>@endif</dd>
                    <dt>قاعدة السيلفي</dt><dd>{{ $e['selfie_exempt'] ? 'معفى' : ($e['selfie_policy']['name'] ?? 'القاعدة الافتراضية') }}</dd>
                    <dt>صورة الحضور</dt><dd>{{ $e['check_in_photo'] === 'off' ? 'غير مطلوبة' : ($e['check_in_photo'] === 'required' ? 'مطلوبة' : 'حسب الإعداد العام') }}{{ $e['check_in_photo_kind'] ? ' · '.($e['check_in_photo_kind'] === 'office' ? 'صورة لمكان العمل' : 'سيلفي') : '' }}</dd>
                    <dt>رصيد الإجازة السنوية</dt><dd>{{ $e['annual_leave_days'] }} يوم في السنة</dd>
                    <dt>صورة الوجه المرجعية</dt><dd>{{ $e['has_face_photo'] ? 'موجودة' : 'غير موجودة (لا تتم مطابقة الوجه)' }}</dd>
                </dl>
            </div>
        </div>

        <div class="card" id="devices">
            <div class="card-h"><x-icon name="phone" style="width:18px;height:18px"/><h2>الهواتف</h2><span class="sub">الحساب يعمل على هاتف واحد معتمد</span></div>
            @if (empty($e['devices']))
                <x-empty title="لم يسجّل الدخول من التطبيق بعد" icon="phone">أول هاتف يسجّل منه الموظف يُعتمد تلقائيًا.</x-empty>
            @else
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>الهاتف</th><th>النظام / الإصدار</th><th>الحالة</th><th>آخر ظهور</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($e['devices'] as $d)
                        <tr>
                            <td>{{ $d['model'] ?: 'غير معروف' }}<div class="small muted ltr">{{ \Illuminate\Support\Str::limit($d['device_uid'], 18) }}</div></td>
                            <td><span class="tag">{{ $d['platform'] ?: '—' }}</span> <span class="small muted">{{ $d['app_version'] }}</span>
                                @if ($d['is_rooted'])<span class="pill red">Root</span>@endif @if ($d['is_emulator'])<span class="pill red">محاكي</span>@endif</td>
                            <td>@if ($d['is_approved'])<span class="pill green"><i></i>معتمد</span>@else<span class="pill amber"><i></i>بانتظار الموافقة</span>@endif</td>
                            <td class="small muted">{{ $d['last_seen_at'] ? ago($d['last_seen_at']) : '—' }}</td>
                            <td class="nowrap">
                                @if (is_admin())
                                    @unless ($d['is_approved'])
                                        <form class="inline" method="POST" action="{{ route('devices.approve', $d['id']) }}">@csrf<button class="btn xs green">موافقة</button></form>
                                    @endunless
                                    <form class="inline" method="POST" action="{{ route('devices.destroy', $d['id']) }}" data-confirm="إزالة هذا الهاتف؟ سيُطلب من الموظف تسجيل الدخول مجددًا.">@csrf @method('DELETE')<button class="btn xs red">إزالة</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="card" id="schedule">
            <div class="card-h"><x-icon name="calendar" style="width:18px;height:18px"/><h2>جدول دوام مؤقت (تناوب)</h2><span class="sub">يغلب على الدوام الافتراضي خلال الفترة المحددة</span></div>
            @if (empty($e['assignments']))
                <div class="card-b muted small">لا يوجد. الموظف يعمل حسب دوامه الافتراضي.</div>
            @else
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>الدوام</th><th>منطقة العمل</th><th>من</th><th>إلى</th><th>ملاحظة</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($e['assignments'] as $a)
                        <tr>
                            <td>{{ $a['shift']['label'] ?? '—' }}</td>
                            <td>{{ $a['work_location']['name'] ?? 'منطقته الافتراضية' }}</td>
                            <td class="num">{{ fmt_date($a['starts_on']) }}</td>
                            <td class="num">{{ $a['ends_on'] ? fmt_date($a['ends_on']) : 'حتى إشعار آخر' }}</td>
                            <td class="small">{{ $a['note'] }}</td>
                            <td>@if (is_admin())<form method="POST" action="{{ route('assignments.destroy', $a['id']) }}" data-confirm="حذف هذا الجدول؟">@csrf @method('DELETE')<button class="btn xs red"><x-icon name="trash"/></button></form>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
            @if (is_admin())
                <form method="POST" action="{{ route('assignments.store', $e['id']) }}" class="card-b" style="border-top:1px solid var(--line-2)">
                    @csrf
                    <div class="form-grid three">
                        <div class="field"><label>الدوام</label>
                            <select class="input" name="shift_id" required>@foreach ($lookups['shifts'] as $s)<option value="{{ $s['id'] }}">{{ $s['label'] }}</option>@endforeach</select></div>
                        <div class="field"><label>منطقة العمل</label>
                            <select class="input" name="work_location_id"><option value="">منطقته الافتراضية</option>@foreach ($lookups['locations'] as $l)<option value="{{ $l['id'] }}">{{ $l['name'] }}</option>@endforeach</select></div>
                        <div class="field"><label>ملاحظة</label><input class="input" name="note" maxlength="191"></div>
                        <div class="field"><label>من تاريخ</label><input class="input" type="date" name="starts_on" required value="{{ today()->toDateString() }}"></div>
                        <div class="field"><label>إلى تاريخ (اختياري)</label><input class="input" type="date" name="ends_on"></div>
                        <div class="field" style="justify-content:flex-end"><button class="btn" type="submit"><x-icon name="plus"/> إضافة</button></div>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <div class="stack">
        @if (is_admin())
            <div class="card">
                <div class="card-h"><x-icon name="edit" style="width:18px;height:18px"/><h2>تسجيل نيابةً عن الموظف</h2></div>
                <form method="POST" action="{{ route('employees.on-behalf', $e['id']) }}" class="card-b stack">
                    @csrf
                    <p class="small muted" style="margin:0">عندما لا يستطيع الموظف التسجيل من هاتفه (عطل، نفاد البطارية…). يُحفظ السبب واسمك في السجل الدائم.</p>
                    <div class="field">
                        <label>الإجراء</label>
                        <select class="input" name="action">
                            <option value="check_in" @selected(old('action') === 'check_in')>تسجيل حضور</option>
                            <option value="check_out" @selected(old('action') === 'check_out')>تسجيل انصراف</option>
                        </select>
                        <x-field-error name="action"/>
                    </div>
                    <div class="field">
                        <label>الوقت (اتركه فارغًا = الآن)</label>
                        <input class="input" type="datetime-local" name="at" value="{{ old('at') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                        <x-field-error name="at"/>
                    </div>
                    <div class="field">
                        <label>السبب</label>
                        <textarea class="input" name="reason" minlength="10" required placeholder="10 أحرف على الأقل">{{ old('reason') }}</textarea>
                        <x-field-error name="reason"/>
                    </div>
                    <button class="btn gold" type="submit" data-confirm="تأكيد التسجيل نيابةً عن {{ $e['name'] }}؟">تسجيل</button>
                </form>
            </div>
        @endif

        <div class="card">
            <div class="card-h"><h2>روابط سريعة</h2></div>
            <div class="card-b btns" style="flex-direction:column;align-items:stretch">
                <a class="btn" href="{{ route('requests.index', ['user_id' => $e['id'], 'status' => 'all']) }}"><x-icon name="inbox"/> طلباته</a>
                <a class="btn" href="{{ route('exits.index', ['user_id' => $e['id'], 'status' => 'all']) }}"><x-icon name="exit"/> خروجه من المنطقة</a>
                <a class="btn" href="{{ route('selfies.index', ['user_id' => $e['id']]) }}"><x-icon name="selfie"/> صور التحقق اليوم</a>
            </div>
        </div>
    </div>
</div>
@endsection
