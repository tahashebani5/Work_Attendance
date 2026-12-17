<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only: announcements, the permanent log and the system settings. */
class SystemController extends Controller
{
    public function announcements(Request $request): View
    {
        return view('announcements.index', [
            'result' => $this->api->get('announcements', $request->only('page')),
            'lookups' => $this->api->get('lookups'),
        ]);
    }

    public function sendAnnouncement(Request $request): RedirectResponse
    {
        $result = $this->api->post('announcements', $request->only('title', 'body', 'work_location_id'));

        return $this->done('تم إرسال الإعلان إلى '.($result['recipients'] ?? 0).' موظف.');
    }

    public function audit(Request $request): View
    {
        $filters = $request->only('user_id', 'subject', 'date', 'page');

        return view('audit.index', ['result' => $this->api->get('audit', $filters), 'filters' => $filters]);
    }

    public function verifyAudit(): RedirectResponse
    {
        $result = $this->api->post('audit/verify');

        return $result['intact']
            ? back()->with('status', 'السجل الدائم سليم ولم يُعبث به ('.$result['count'].' قيد).')
            : back()->withErrors(['form' => 'تحذير: السجل الدائم تم العبث به عند القيد رقم #'.$result['broken_at']]);
    }

    public function settings(): View
    {
        return view('settings.edit', ['values' => $this->api->get('settings')['data']]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $this->api->put('settings', $request->only('attendance_mode', 'check_in_photo', 'check_in_photo_kind', 'offline_check_in', 'reason'));

        return $this->done('تم حفظ الإعدادات. سيطبقها التطبيق في الطلب التالي.');
    }
}
