<?php

namespace App\Support;

/**
 * Arabic words for the codes the API sends (states, statuses, methods…) and the colour of each pill.
 * Colours: green, red, amber, blue, gray, gold.
 */
class Labels
{
    public const MAP = [
        'state' => [
            'inside' => ['داخل المنطقة', 'green'],
            'outside' => ['خارج المنطقة', 'red'],
            'signal_lost' => ['انقطعت الإشارة', 'amber'],
            'checked_out' => ['انصرف', 'blue'],
            'holiday' => ['عطلة رسمية', 'gold'],
            'on_leave' => ['في إجازة', 'gold'],
            'day_off' => ['يوم راحة', 'gray'],
            'absent' => ['غائب', 'red'],
            'not_yet' => ['لم يحضر بعد', 'gray'],
        ],
        'attendance' => [
            'on_time' => ['في الوقت', 'green'],
            'late' => ['متأخر', 'amber'],
        ],
        'method' => [
            'gps' => ['الموقع + صورة', 'gray'],
            'qr' => ['رمز QR', 'blue'],
            'field_work' => ['عمل ميداني', 'blue'],
            'correction' => ['تصحيح', 'gold'],
            'on_behalf' => ['نيابةً عن الموظف', 'gold'],
            'auto' => ['تلقائي', 'gray'],
            'system' => ['أُغلق تلقائيًا', 'gray'],
        ],
        'exit' => [
            'open' => ['لم يُرسل سببًا', 'red'],
            'pending_review' => ['بانتظار المراجعة', 'amber'],
            'accepted' => ['مقبول', 'green'],
            'rejected' => ['مرفوض', 'red'],
        ],
        'request_type' => [
            'leave' => ['إجازة', 'blue'],
            'permission' => ['إذن خروج', 'gold'],
            'field_work' => ['عمل ميداني', 'blue'],
            'correction' => ['تصحيح حضور', 'gray'],
        ],
        'leave_type' => [
            'annual' => ['إجازة سنوية', 'blue'],
            'sick' => ['إجازة مرضية', 'amber'],
            'emergency' => ['إجازة طارئة', 'red'],
            'unpaid' => ['إجازة بدون مرتب', 'gray'],
        ],
        'request_status' => [
            'pending' => ['قيد الانتظار', 'amber'],
            'approved' => ['موافق عليه', 'green'],
            'rejected' => ['مرفوض', 'red'],
            'cancelled' => ['ملغى', 'gray'],
        ],
        'selfie' => [
            'pending' => ['بانتظار الرد', 'gray'],
            'taken' => ['تم الإرسال', 'green'],
            'missed' => ['فائت', 'red'],
        ],
        'offline' => [
            'applied' => ['مُعتمد', 'green'],
            'pending_review' => ['بانتظار المراجعة', 'amber'],
            'rejected' => ['مرفوض', 'red'],
        ],
        'flag' => [
            'time_unverified' => ['وقت غير مؤكد', 'red'],
            'time_out_of_range' => ['الوقت خارج النطاق المسموح', 'red'],
            'clock_mismatch' => ['ساعة الهاتف لا تطابق', 'red'],
            'anchor_invalid' => ['مرجع الوقت غير صالح', 'red'],
            'gps_time_mismatch' => ['وقت GPS لا يطابق', 'red'],
            'offline_disabled' => ['التسجيل دون إنترنت متوقف', 'red'],
            'auto_mode_off' => ['الوضع التلقائي متوقف', 'red'],
            'conflict' => ['يتعارض مع سجل موجود', 'red'],
            'auto_time_off' => ['الوقت التلقائي مغلق في الهاتف', 'amber'],
            'phone_clock_changed' => ['تم تغيير ساعة الهاتف', 'amber'],
        ],
        'type' => [
            'check_in' => ['حضور', 'green'],
            'check_out' => ['انصراف', 'blue'],
        ],
        'audit' => [
            'created' => ['إنشاء', 'green'],
            'updated' => ['تعديل', 'blue'],
            'deleted' => ['حذف', 'red'],
            'approved' => ['موافقة', 'green'],
            'removed' => ['إزالة', 'red'],
            'accepted' => ['قبول', 'green'],
            'rejected' => ['رفض', 'red'],
            'setting_changed' => ['تغيير إعداد', 'gold'],
            'photo_rule_changed' => ['تغيير قاعدة الصورة', 'gold'],
            'password_changed' => ['تغيير كلمة المرور', 'gray'],
            'checked_in_on_behalf' => ['حضور نيابةً', 'gold'],
            'checked_out_on_behalf' => ['انصراف نيابةً', 'gold'],
            'corrected' => ['تصحيح', 'gold'],
            'offline_approved' => ['اعتماد تسجيل دون إنترنت', 'green'],
            'offline_rejected' => ['رفض تسجيل دون إنترنت', 'red'],
        ],
        'subject' => [
            'User' => ['موظف', 'gray'],
            'Device' => ['هاتف', 'gray'],
            'Shift' => ['دوام', 'gray'],
            'ShiftAssignment' => ['جدول دوام', 'gray'],
            'WorkLocation' => ['منطقة عمل', 'gray'],
            'SelfiePolicy' => ['قاعدة سيلفي', 'gray'],
            'Department' => ['قسم', 'gray'],
            'Holiday' => ['عطلة', 'gray'],
            'Setting' => ['إعداد', 'gray'],
            'AreaExit' => ['خروج من المنطقة', 'gray'],
            'EmployeeRequest' => ['طلب', 'gray'],
            'Attendance' => ['يوم حضور', 'gray'],
            'OfflineSubmission' => ['تسجيل دون إنترنت', 'gray'],
        ],
        'month_status' => [
            'present' => ['حاضر', 'green'],
            'late' => ['متأخر', 'amber'],
            'absent' => ['غائب', 'red'],
            'upcoming' => ['قادم', 'gray'],
            'leave' => ['إجازة', 'gold'],
            'holiday' => ['عطلة', 'gold'],
            'day_off' => ['راحة', 'gray'],
        ],
    ];

    /** Week days as the API numbers them (ISO: 1 = Monday … 7 = Sunday), in the Libyan week order. */
    public const DAYS = [6 => 'السبت', 7 => 'الأحد', 1 => 'الإثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة'];

    public const SETTINGS = [
        'attendance_mode' => ['manual' => 'يدوي (الموظف يضغط زر الحضور)', 'auto' => 'تلقائي (عند الوصول للمنطقة)'],
        'check_in_photo' => ['required' => 'مطلوبة', 'off' => 'غير مطلوبة'],
        'check_in_photo_kind' => ['selfie' => 'صورة سيلفي للوجه', 'office' => 'صورة لمكان العمل'],
        'offline_check_in' => ['on' => 'مسموح', 'off' => 'غير مسموح'],
    ];

    public static function text(string $group, ?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }

        return self::MAP[$group][$code][0] ?? $code;
    }

    public static function color(string $group, ?string $code): string
    {
        return self::MAP[$group][$code][1] ?? 'gray';
    }

    public static function options(string $group): array
    {
        return array_map(fn ($v) => $v[0], self::MAP[$group] ?? []);
    }
}
