<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SelfiePolicy extends Model
{
    use Audited;

    protected $fillable = ['name', 'interval_minutes', 'response_minutes', 'randomize', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return [
            'interval_minutes' => 'integer',
            'response_minutes' => 'integer',
            'randomize' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
