<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\AppNotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends ApiController
{
    /** The employee's notifications from the last 30 days, newest first, 20 per page. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $notifications = $request->user()->appNotifications()->recent()->latest()->latest('id')->paginate(20);

        return AppNotificationResource::collection($notifications)
            ->additional(['unread_count' => $request->user()->appNotifications()->recent()->unread()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->appNotifications()->unread()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }
}
