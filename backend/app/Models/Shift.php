<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use Audited;

    public const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    protected $fillable = ['name', 'start_time', 'end_time', 'grace_minutes', 'work_days'];

    protected function casts(): array
    {
        return [
            'work_days' => 'array',
            'grace_minutes' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function worksOn(CarbonInterface $date): bool
    {
        return in_array($date->isoWeekday(), array_map('intval', $this->work_days ?? []), true);
    }

    /** Shift start on the given date. */
    public function startsAt(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->toDateString().' '.$this->start_time, $date->getTimezone());
    }

    /** Shift end on the given date (rolls to the next day for night shifts). */
    public function endsAt(CarbonInterface $date): CarbonImmutable
    {
        $end = CarbonImmutable::parse($date->toDateString().' '.$this->end_time, $date->getTimezone());

        return $end->lessThanOrEqualTo($this->startsAt($date)) ? $end->addDay() : $end;
    }

    public function label(): string
    {
        return sprintf('%s (%s - %s)', $this->name, substr($this->start_time, 0, 5), substr($this->end_time, 0, 5));
    }
}
