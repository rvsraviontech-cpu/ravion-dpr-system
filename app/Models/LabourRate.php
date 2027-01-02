<?php

namespace App\Models;

use App\Helpers\AuditHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** A labourer's rate for one full day, from a date onwards. Labour Master shows only the latest one. */
class LabourRate extends Model
{
    /** Start date of a first rate: it counts for all earlier days as well. */
    public const ALWAYS = '2000-01-01';

    protected $fillable = ['labour_id', 'starts_on', 'day_rate', 'created_by'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'day_rate' => 'decimal:2'];

    /** The same conversion as the Wage Sheet: hours of a normal shift, or a month of 26 days. */
    public static function forDay(?string $basis, mixed $daily, mixed $hourly, mixed $monthly, mixed $hours): float
    {
        return round(match (strtolower(trim((string) $basis)) ?: 'daily') {
            'hourly' => (float) $hourly * ((float) $hours ?: 8),
            'monthly' => (float) $monthly / 26,
            'contractor_managed' => 0.0,
            default => (float) $daily,
        }, 2);
    }

    public static function dayRate(int $labourId, string $date): float
    {
        return (float) self::query()->where('labour_id', $labourId)->whereDate('starts_on', '<=', $date)->latest('starts_on')->value('day_rate');
    }

    /** Called after every save of a labourer, so no screen can change a rate without its date. */
    public static function follow(Labour $labour): void
    {
        $rate = self::forDay($labour->wage_basis, $labour->current_daily_rate, $labour->current_hourly_rate, $labour->current_monthly_rate, $labour->normal_shift_hours);
        $latest = self::query()->where('labour_id', $labour->id)->latest('starts_on')->first();

        if ($rate === (float) $latest?->day_rate) {
            return;
        }

        // A first rate, or one that was missing until now, covers the days that had none.
        $start = match (true) {
            $latest === null => self::ALWAYS,
            $labour->rateStartsOn !== null => Carbon::parse($labour->rateStartsOn)->toDateString(),
            (float) $latest->day_rate === 0.0 => $latest->starts_on->toDateString(),
            default => today()->toDateString(),
        };

        // A rate entered with an earlier date replaces what was recorded from that date on.
        self::query()->where('labour_id', $labour->id)->whereDate('starts_on', '>=', $start)->delete();
        self::create(['labour_id' => $labour->id, 'starts_on' => $start, 'day_rate' => $rate, 'created_by' => auth()->id()]);

        AuditHelper::log('Labour Master', 'Rate Changed', 'Labour', $labour->id, "Day rate of {$labour->full_name} changed.",
            ['day_rate' => $latest?->day_rate], ['day_rate' => $rate, 'starts_on' => $start]);
    }
}
