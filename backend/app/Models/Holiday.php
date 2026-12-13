<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A public holiday (one or more days). Nobody is marked absent on these days. */
class Holiday extends Model
{
    use Audited;

    protected $fillable = ['name', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** Holiday covering a date, or null. */
    public static function covering(CarbonInterface $date): ?self
    {
        $day = $date->toDateString();

        return self::query()->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->first();
    }

    /** All holiday dates between two days, as ['Y-m-d' => name]. */
    public static function datesBetween(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $dates = collect();
        self::query()->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->get()
            ->each(function (self $h) use ($dates, $from, $to) {
                $day = $h->starts_on->max($from->copy()->startOfDay())->toImmutable();
                $end = $h->ends_on->min($to->copy()->startOfDay());
                for (; $day->lte($end); $day = $day->addDay()) {
                    $dates[$day->toDateString()] = $h->name;
                }
            });

        return $dates;
    }
}
