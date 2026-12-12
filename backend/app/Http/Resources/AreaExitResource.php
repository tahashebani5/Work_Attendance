<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AreaExit */
class AreaExitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exited_at' => $this->exited_at->toIso8601String(),
            'returned_at' => $this->returned_at?->toIso8601String(),
            'minutes_outside' => $this->minutesOutside(),
            'reason' => $this->reason,
            'status' => $this->status,
            'review_note' => $this->review_note,
            'needs_reason' => $this->reason === null,
        ];
    }
}
