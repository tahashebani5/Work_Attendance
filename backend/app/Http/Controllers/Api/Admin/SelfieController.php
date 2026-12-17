<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\OfflineSubmission;
use App\Models\SelfieRequest;
use App\Models\User;
use App\Support\AdminPresenter as P;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @tags Admin · Selfies and photos
 */
class SelfieController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $date = $request->input('date', today()->toDateString());

        $base = SelfieRequest::visibleTo($request->user())->whereDate('requested_at', $date)
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')));

        $page = (clone $base)->with('user')
            ->when(in_array($request->status, ['taken', 'missed', 'pending'], true), fn ($q) => $q->where('status', $request->status))
            ->when($request->status === 'outside', fn ($q) => $q->where('status', 'taken')->where('inside_area', false))
            ->when($request->status === 'face', fn ($q) => $q->where('face_match_score', '<', config('attendance.face_match.threshold')))
            ->latest('requested_at')
            ->paginate(48);

        return response()->json(P::page($page, fn (SelfieRequest $s) => P::selfie($s)) + [
            'date' => $date,
            'summary' => [
                'asked' => (clone $base)->count(),
                'sent' => (clone $base)->where('status', 'taken')->count(),
                'missed' => (clone $base)->where('status', 'missed')->count(),
            ],
        ]);
    }

    /** Streams a private photo (selfies, check-in photos, reference faces). Photos are never public files. */
    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('path');
        $viewer = $request->user();
        $known = $path !== '' && (
            SelfieRequest::visibleTo($viewer)->where('photo_path', $path)->exists()
            || Attendance::visibleTo($viewer)->where(fn ($q) => $q->where('check_in_selfie', $path)->orWhere('check_out_selfie', $path))->exists()
            || User::visibleTo($viewer)->where('face_photo_path', $path)->exists()
            || ($viewer->isAdmin() && OfflineSubmission::where('photo', $path)->exists())
        );

        $disk = Storage::disk(config('attendance.selfie_disk'));
        abort_unless($known && $disk->exists($path), 404);

        return $disk->response($path);
    }
}
