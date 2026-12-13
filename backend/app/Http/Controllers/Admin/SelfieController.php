<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\SelfieRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SelfieController extends Controller
{
    public function index(Request $request): View
    {
        $date = $request->input('date', today()->toDateString());

        $base = SelfieRequest::visibleTo($request->user())->whereDate('requested_at', $date)
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')));

        $selfies = (clone $base)->with('user')
            ->when(in_array($request->status, ['taken', 'missed', 'pending'], true), fn ($q) => $q->where('status', $request->status))
            ->when($request->status === 'outside', fn ($q) => $q->where('status', 'taken')->where('inside_area', false))
            ->when($request->status === 'face', fn ($q) => $q->where('face_match_score', '<', config('attendance.face_match.threshold')))
            ->latest('requested_at')
            ->paginate(48)
            ->withQueryString();

        return view('admin.selfies.index', [
            'selfies' => $selfies,
            'date' => $date,
            'summary' => [
                'asked' => (clone $base)->count(),
                'sent' => (clone $base)->where('status', 'taken')->count(),
                'missed' => (clone $base)->where('status', 'missed')->count(),
            ],
            'employees' => User::employees()->visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Streams a private photo (selfies are never public files). */
    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('path');
        $viewer = $request->user();
        $known = SelfieRequest::visibleTo($viewer)->where('photo_path', $path)->exists()
            || Attendance::visibleTo($viewer)->where(fn ($q) => $q->where('check_in_selfie', $path)->orWhere('check_out_selfie', $path))->exists()
            || User::visibleTo($viewer)->where('face_photo_path', $path)->exists();

        abort_unless($known && Storage::disk(config('attendance.selfie_disk'))->exists($path), 404);

        return Storage::disk(config('attendance.selfie_disk'))->response($path);
    }
}
