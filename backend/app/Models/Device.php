<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    use Audited;

    protected $fillable = [
        'user_id', 'device_uid', 'platform', 'model', 'app_version', 'is_rooted', 'is_emulator', 'fcm_token',
        'is_approved', 'approved_at', 'last_seen_at',
    ];

    protected $hidden = ['fcm_token'];

    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean',
            'is_rooted' => 'boolean',
            'is_emulator' => 'boolean',
            'approved_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
