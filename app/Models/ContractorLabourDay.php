<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** A labourer's day that is on a contractor's bill, or that a contract already pays for. */
class ContractorLabourDay extends Model
{
    protected $fillable = [
        'contractor_id', 'project_id', 'labour_id', 'work_date', 'account_bill_id', 'contractor_job_id',
        'days', 'day_rate', 'ot_hours', 'ot_amount', 'amount', 'active_key',
    ];

    protected $casts = [
        'work_date' => 'date:Y-m-d', 'days' => 'decimal:2', 'day_rate' => 'decimal:2',
        'ot_hours' => 'decimal:2', 'ot_amount' => 'decimal:2', 'amount' => 'decimal:2',
    ];

    public function labour(): BelongsTo
    {
        return $this->belongsTo(Labour::class)->withTrashed();
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class, 'account_bill_id');
    }

    /** The days of a bill, one entry per labourer, as the attendance page shows them. */
    public static function byPerson(Collection $days): Collection
    {
        return $days->groupBy('labour_id')->map(fn (Collection $mine): array => [
            'name' => $mine[0]->labour?->full_name ?? '-',
            'days' => round((float) $mine->sum('days'), 2),
            'hours' => round((float) $mine->sum('ot_hours'), 2),
            'overtime' => round((float) $mine->sum('ot_amount'), 2),
            'amount' => round((float) $mine->sum('amount'), 2),
            'rates' => $mine->where('days', '>', 0)->pluck('day_rate')->map(fn ($rate): float => (float) $rate)->unique()->values()->all(),
            'rows' => $mine->sortBy('work_date')->map(fn (self $day): array => ['date' => $day->work_date->format('Y-m-d'), 'days' => (float) $day->days, 'hours' => (float) $day->ot_hours])->values(),
        ])->sortBy('name')->values();
    }

    public static function key(int $labourId, string $date, int $projectId): string
    {
        return "{$labourId}|{$date}|{$projectId}";
    }
}
