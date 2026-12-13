<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Attendance */
class AttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'work_date' => $this->work_date->toDateString(),
            'check_in_at' => $this->check_in_at?->toIso8601String(),
            'check_out_at' => $this->check_out_at?->toIso8601String(),
            'status' => $this->status,
            'late_minutes' => $this->late_minutes,
            'worked_minutes' => $this->worked_minutes ?? ($this->check_out_at ? null : (int) $this->check_in_at->diffInMinutes(now())),
            'outside_minutes' => $this->outside_minutes,
            'overtime_minutes' => $this->overtime_minutes ?? 0,
            'corrected' => (bool) $this->corrected,
            'check_in_method' => $this->check_in_method,
            'auto_checked_out' => $this->auto_checked_out,
            'is_open' => $this->check_out_at === null,
            'location' => $this->whenLoaded('workLocation', fn () => $this->workLocation?->name),
        ];
    }
}
