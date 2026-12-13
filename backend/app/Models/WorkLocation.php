<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkLocation extends Model
{
    use Audited;

    protected $fillable = ['name', 'address', 'latitude', 'longitude', 'radius_meters', 'polygon', 'wifi_bssids', 'require_wifi', 'kiosk_token', 'is_active'];

    protected $hidden = ['kiosk_token'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_meters' => 'integer',
            'is_active' => 'boolean',
            'polygon' => 'array',
            'require_wifi' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Wi-Fi access point addresses (BSSID) of this area, lower case. */
    public function bssids(): array
    {
        return collect(preg_split('/[\s,;]+/', strtolower((string) $this->wifi_bssids)))->filter()->values()->all();
    }

    public function hasPolygon(): bool
    {
        return is_array($this->polygon) && count($this->polygon) >= 3;
    }
}
