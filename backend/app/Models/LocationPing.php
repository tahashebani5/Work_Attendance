<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocationPing extends Model
{
    protected $fillable = [
        'user_id', 'attendance_id', 'latitude', 'longitude', 'accuracy', 'distance_meters',
        'is_inside', 'is_mocked', 'source', 'sent_late', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_inside' => 'boolean',
            'is_mocked' => 'boolean',
            'sent_late' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
