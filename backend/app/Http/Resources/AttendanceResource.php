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
            'worked_minutes' => $this->worked_minutes ?? ($this->isOpen() ? (int) $this->check_in_at->diffInMinutes(now()) : null),
            'outside_minutes' => $this->outside_minutes,
            'overtime_minutes' => $this->overtime_minutes ?? 0,
            'corrected' => (bool) $this->corrected,
            'early_leave_minutes' => (int) $this->early_leave_minutes,
            'check_in_method' => $this->check_in_method,
            'check_out_method' => $this->check_out_method,
            'check_in_photo_kind' => $this->check_in_photo_kind,
            'check_in_offline' => (bool) $this->check_in_offline,
            'check_out_offline' => (bool) $this->check_out_offline,
            'auto_checked_out' => $this->auto_checked_out,
            'check_out_missing' => (bool) $this->check_out_missing,
            'is_open' => $this->isOpen(),
            'location' => $this->whenLoaded('workLocation', fn () => $this->workLocation?->name),
        ];
    }
}
