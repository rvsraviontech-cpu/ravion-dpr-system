<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A stage of a fixed contract, or a kind of work measured by quantity. */
class ContractorJobItem extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['name', 'unit', 'quantity', 'rate', 'approved_quantity', 'approved_by', 'approved_at', 'removed'];

    protected $attributes = ['quantity' => 1, 'approved_quantity' => 0];

    protected $casts = ['quantity' => 'decimal:3', 'rate' => 'decimal:2', 'approved_quantity' => 'decimal:3', 'approved_at' => 'datetime', 'removed' => 'boolean'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(ContractorJob::class, 'contractor_job_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Lines on bills that are not cancelled. */
    public function billedLines(): HasMany
    {
        return $this->hasMany(AccountBillLine::class)->whereHas('bill', fn ($bill) => $bill->where('status', '!=', 'Cancelled'));
    }

    public function getBilledQuantityAttribute(): float
    {
        return round((float) $this->billedLines->sum('quantity'), 3);
    }

    public function getToBillAttribute(): float
    {
        return max(0, round((float) $this->approved_quantity - $this->billed_quantity, 3));
    }

    public function getAmountAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->rate, 2);
    }
}
