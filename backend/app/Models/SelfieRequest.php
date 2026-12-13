<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEmployee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelfieRequest extends Model
{
    use BelongsToEmployee;

    public const STATUS_PENDING = 'pending';

    public const STATUS_TAKEN = 'taken';

    public const STATUS_MISSED = 'missed';

    protected $fillable = [
        'user_id', 'attendance_id', 'requested_at', 'due_at', 'taken_at', 'photo_path',
        'latitude', 'longitude', 'accuracy', 'inside_area', 'liveness_passed', 'face_match_score', 'status',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'due_at' => 'datetime',
            'taken_at' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'inside_area' => 'boolean',
            'liveness_passed' => 'boolean',
            'face_match_score' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
