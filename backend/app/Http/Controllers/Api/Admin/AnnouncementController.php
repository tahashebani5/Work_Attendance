<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\User;
use App\Services\PushNotifier;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Admin · Announcements
 */
class AnnouncementController extends Controller
{
    public function index(): JsonResponse
    {
        $page = Announcement::with('workLocation', 'sender')
            ->withCount([
                'notifications as recipients_count',
                'notifications as read_count' => fn ($q) => $q->whereNotNull('read_at'),
            ])
            ->latest()
            ->paginate(20);

        return response()->json(P::page($page, fn (Announcement $a) => P::announcement($a)));
    }

    /** Send an announcement to every active employee (or the employees of one work area). */
    public function store(Request $request, PushNotifier $push): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:2000'],
            'work_location_id' => ['nullable', 'integer', 'exists:work_locations,id'],
        ]);

        $announcement = Announcement::create($data + ['sent_by' => $request->user()->id]);

        $recipients = User::employees()
            ->where('is_active', true)
            ->when($announcement->work_location_id, fn ($q, $id) => $q->where('work_location_id', $id))
            ->get();

        foreach ($recipients as $user) {
            $push->toUser($user, $announcement->title, $announcement->body, [
                'type' => 'announcement',
                'announcement_id' => $announcement->id,
            ]);
        }

        return response()->json([
            'message' => __('Announcement sent to :n employees.', ['n' => $recipients->count()]),
            'recipients' => $recipients->count(),
        ], 201);
    }
}
