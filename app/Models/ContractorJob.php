<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A contract awarded to a contractor on one project. Labour paid by days needs no contract. */
class ContractorJob extends Model
{
    use KeepsEveryChange;

    public const LUMP_SUM = 'Lump sum';

    public const SLAB = 'Slab area';

    /** How a contract is measured: [what it means, the usual unit]. A lump sum has amounts instead of quantities. */
    public const BASES = [
        self::LUMP_SUM => ['One amount for the whole work, or an amount for each stage', null],
        'Built-up area' => ['A rate for each sq ft of the building or the work', 'sq ft'],
        self::SLAB => ['A rate on the slab area of each floor', 'sq ft'],
        'Points' => ['A rate for each point, such as electrical or plumbing points', 'points'],
        'Length' => ['A rate for each foot or metre, such as wire or pipe', 'ft'],
        'Labour days' => ['A rate for each person and day, without attendance. 4 masons for 25 days are 100 days', 'days'],
        'Other measure' => ['Any other unit, such as cum, kg or nos', null],
    ];

    protected $fillable = ['contractor_id', 'project_id', 'contract_type_id', 'name', 'basis', 'kind', 'status', 'hold_percent', 'terms', 'created_by', 'awarded_by', 'awarded_at'];

    protected $attributes = ['status' => 'Draft', 'hold_percent' => 0, 'basis' => self::LUMP_SUM];

    protected $casts = ['hold_percent' => 'decimal:2', 'awarded_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(fn (self $job) => $job->kind = $job->isFixed() ? 'Fixed contract' : 'Measured work');
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ContractType::class, 'contract_type_id');
    }

    public function awarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContractorJobItem::class)->where('removed', false)->orderBy('id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(AccountBill::class)->orderBy('id');
    }

    public function labourDays(): HasMany
    {
        return $this->hasMany(ContractorLabourDay::class)->whereNotNull('active_key');
    }

    /** Approved work that is on no bill yet. */
    public static function withWorkToBill(): Builder
    {
        return self::query()->where('status', 'Open')->whereHas('items', fn (Builder $item) => $item->whereRaw('approved_quantity > (select coalesce(sum(line.quantity), 0)
            from account_bill_lines as line join account_bills as bill on bill.id = line.account_bill_id
            where line.contractor_job_item_id = contractor_job_items.id and bill.status <> ?)', ['Cancelled']));
    }

    public static function withExtraWaiting(): Builder
    {
        return self::query()->where('status', 'Open')->whereHas('items', fn (Builder $item) => $item->where('extra_status', 'Waiting'));
    }

    public function getNumberAttribute(): string
    {
        return 'CON-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Fixed once the contract is awarded. */
    public function getAgreedAmountAttribute(): float
    {
        return round($this->items->whereNull('extra_status')->sum('amount'), 2);
    }

    public function getExtraAmountAttribute(): float
    {
        return round($this->items->where('extra_status', 'Approved')->sum('amount'), 2);
    }

    /** All bills of this contract together can never be more than this. */
    public function getLimitAttribute(): float
    {
        return round($this->agreed_amount + $this->extra_amount, 2);
    }

    public function getBilledAmountAttribute(): float
    {
        return round((float) $this->bills->where('status', '!=', 'Cancelled')->sum('amount'), 2);
    }

    public function isFixed(): bool
    {
        return $this->basis === self::LUMP_SUM;
    }

    /** Nothing approved or billed yet, so a mistake in the agreed figures can still be corrected. */
    public function canBeReopened(): bool
    {
        return $this->status === 'Open' && $this->bills->where('status', '!=', 'Cancelled')->isEmpty()
            && $this->items->every(fn (ContractorJobItem $item): bool => (float) $item->approved_quantity <= 0 && $item->extra_status === null);
    }
}
