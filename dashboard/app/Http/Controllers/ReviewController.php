<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Things employees send that wait for a decision: area exits, requests, offline check-ins; and the selfies. */
class ReviewController extends Controller
{
    public function exits(Request $request): View
    {
        $filters = $request->only('status', 'date', 'user_id', 'page');

        return view('exits.index', [
            'result' => $this->api->get('exits', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }

    public function reviewExit(Request $request, int $id): RedirectResponse
    {
        $this->api->post("exits/{$id}/review", $request->only('decision', 'review_note'));

        return $this->done($request->input('decision') === 'accepted' ? 'تم قبول سبب الخروج وإشعار الموظف.' : 'تم رفض سبب الخروج وإشعار الموظف.');
    }

    public function requests(Request $request): View
    {
        $filters = $request->only('status', 'type', 'user_id', 'page');

        return view('requests.index', [
            'result' => $this->api->get('requests', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }

    public function reviewRequest(Request $request, int $id): RedirectResponse
    {
        $this->api->post("requests/{$id}/review", $request->only('decision', 'review_note'));

        return $this->done($request->input('decision') === 'approved' ? 'تمت الموافقة على الطلب وإشعار الموظف.' : 'تم رفض الطلب وإشعار الموظف.');
    }

    public function attachment(int $id): Response
    {
        return $this->passThrough($this->api->raw("requests/{$id}/attachment"));
    }

    public function selfies(Request $request): View
    {
        $filters = $request->only('date', 'status', 'user_id', 'page');

        return view('selfies.index', [
            'result' => $this->api->get('selfies', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }

    public function photo(Request $request): Response
    {
        return $this->passThrough($this->api->raw('photo', ['path' => (string) $request->query('path')]), cache: true);
    }

    public function offline(Request $request): View
    {
        return view('offline.index', ['result' => $this->api->get('offline', $request->only('page'))]);
    }

    public function approveOffline(Request $request, int $id): RedirectResponse
    {
        $this->api->post("offline/{$id}/approve", $request->only('reason', 'at'));

        return $this->done('تم اعتماد التسجيل.');
    }

    public function rejectOffline(Request $request, int $id): RedirectResponse
    {
        $this->api->post("offline/{$id}/reject", $request->only('reason'));

        return $this->done('تم الرفض وإشعار الموظف.');
    }
}
