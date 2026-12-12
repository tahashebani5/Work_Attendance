<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SelfieRequest */
class SelfieRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'requested_at' => $this->requested_at->toIso8601String(),
            'due_at' => $this->due_at->toIso8601String(),
            'seconds_left' => max(0, (int) now()->diffInSeconds($this->due_at, false)),
            'status' => $this->status,
        ];
    }
}
