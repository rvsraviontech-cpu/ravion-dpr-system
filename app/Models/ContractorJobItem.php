<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A line of a contract: a stage at its amount (no unit, quantity 1), or a quantity at a rate. Extra work is a line with its own approval. */
class ContractorJobItem extends Model
{
    use KeepsEveryChange;

    protected $fillable = [
        'name', 'unit', 'quantity', 'rate', 'approved_quantity', 'approved_by', 'approved_at', 'removed',
        'extra_status', 'extra_reason', 'extra_by', 'extra_decided_by', 'extra_decided_at', 'extra_note',
    ];

    protected $attributes = ['quantity' => 1, 'approved_quantity' => 0];

    protected $casts = [
        'quantity' => 'decimal:3', 'rate' => 'decimal:2', 'approved_quantity' => 'decimal:3', 'approved_at' => 'datetime',
        'removed' => 'boolean', 'extra_decided_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(ContractorJob::class, 'contractor_job_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'extra_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'extra_decided_by');
    }

    /** Lines on bills that are not cancelled. */
    public function billedLines(): HasMany
    {
        return $this->hasMany(AccountBillLine::class)->whereHas('bill', fn ($bill) => $bill->where('status', '!=', 'Cancelled'));
    }

    /** One amount without a quantity. How much of it is finished is given in percent. */
    public function isLumpSum(): bool
    {
        return $this->unit === null;
    }

    /** Extra work counts only once it is approved. */
    public function counts(): bool
    {
        return $this->extra_status === null || $this->extra_status === 'Approved';
    }

    public function getBilledQuantityAttribute(): float
    {
        return round((float) $this->billedLines->sum('quantity'), 3);
    }

    /** Finished, approved and not billed yet. Never more than was agreed. */
    public function getToBillAttribute(): float
    {
        return $this->counts() ? max(0, round(min((float) $this->approved_quantity, (float) $this->quantity) - $this->billed_quantity, 3)) : 0.0;
    }

    public function getAmountAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->rate, 2);
    }

    /** The money for a quantity. The last part takes what is left, so rounding never goes above or below the agreed amount. */
    public function amountFor(float $quantity): float
    {
        $left = max(0, round($this->amount - (float) $this->billedLines->sum('amount'), 2));

        return round($this->billed_quantity + $quantity, 3) >= (float) $this->quantity ? $left : min(round($quantity * (float) $this->rate, 2), $left);
    }

    /** "40%" or "350 sq ft". */
    public function show(mixed $quantity): string
    {
        return $this->isLumpSum() ? formatQuantity((float) $quantity * 100).'%' : formatQuantity($quantity).' '.$this->unit;
    }
}
