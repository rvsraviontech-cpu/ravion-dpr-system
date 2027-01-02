<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Work agreed with a contractor on one project. Labour paid by days needs no job. */
class ContractorJob extends Model
{
    use KeepsEveryChange;

    public const FIXED = 'Fixed contract';

    public const MEASURED = 'Measured work';

    public const KINDS = [self::FIXED, self::MEASURED];

    protected $fillable = ['contractor_id', 'project_id', 'name', 'kind', 'status', 'hold_percent', 'terms', 'created_by'];

    protected $attributes = ['status' => 'Open', 'hold_percent' => 0];

    protected $casts = ['hold_percent' => 'decimal:2'];

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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

    /** Work the PMO approved that is on no bill yet. */
    public static function withWorkToBill(): Builder
    {
        return self::query()->whereHas('items', fn (Builder $item) => $item->whereRaw('approved_quantity > (select coalesce(sum(line.quantity), 0)
            from account_bill_lines as line join account_bills as bill on bill.id = line.account_bill_id
            where line.contractor_job_item_id = contractor_job_items.id and bill.status <> ?)', ['Cancelled']));
    }

    public function isFixed(): bool
    {
        return $this->kind === self::FIXED;
    }
}
