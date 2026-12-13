<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\PushNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    /** Past announcements + the "new announcement" form on the same page. */
    public function index(): View
    {
        return view('admin.announcements.index', [
            'announcements' => Announcement::with('workLocation', 'sender')
                ->withCount([
                    'notifications as recipients_count',
                    'notifications as read_count' => fn ($q) => $q->whereNotNull('read_at'),
                ])
                ->latest()
                ->paginate(20),
            'locations' => WorkLocation::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, PushNotifier $push): RedirectResponse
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

        return redirect()->route('admin.announcements.index')
            ->with('status', __('Announcement sent to :n employees.', ['n' => $recipients->count()]));
    }
}
