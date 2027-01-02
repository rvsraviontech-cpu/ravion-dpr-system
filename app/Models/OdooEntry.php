<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** One entry from Odoo, as it was there. It counts nowhere in the ERP until a bill is made from it. */
class OdooEntry extends Model
{
    public const BILL = 'bill';

    public const PAYMENT = 'payment';

    public const RECEIPT = 'receipt';

    public const SALE = 'sale';

    public const JOURNAL = 'journal';

    public const KINDS = [self::BILL => 'Bills', self::PAYMENT => 'Payments', self::JOURNAL => 'Other entries', self::RECEIPT => 'Money from clients', self::SALE => 'Client invoices'];

    /** Costs, so they can be brought into Accounts. */
    public const MOVABLE = [self::BILL, self::PAYMENT, self::JOURNAL];

    public const TO_SORT = 'To sort';

    public const MOVED = 'Moved';

    public const PAID_A_BILL = 'Paid a bill';

    public const NOT_NEEDED = 'Not needed';

    public const STATES = [self::TO_SORT, self::MOVED, self::PAID_A_BILL, self::NOT_NEEDED];

    protected $fillable = [
        'identity', 'kind', 'journal', 'number', 'party', 'reference', 'entry_date', 'bill_date', 'amount', 'tax', 'amount_due',
        'odoo_status', 'journal_status', 'sheets', 'state', 'note', 'sorted_by', 'sorted_at', 'paid_entry_id', 'looks_like_id', 'not_a_repeat',
    ];

    protected $attributes = ['state' => self::TO_SORT, 'not_a_repeat' => false];

    protected $casts = [
        'entry_date' => 'date', 'bill_date' => 'date', 'amount' => 'decimal:2', 'tax' => 'decimal:2', 'amount_due' => 'decimal:2',
        'sheets' => 'array', 'sorted_at' => 'datetime', 'not_a_repeat' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Odoo history is never deleted.'));
    }

    /** The bills made from it that are in use. */
    public function bills(): HasMany
    {
        return $this->hasMany(AccountBill::class)->where('status', '!=', 'Cancelled')->orderBy('id');
    }

    public function paidEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'paid_entry_id');
    }

    /** The payments that paid this bill. */
    public function payments(): HasMany
    {
        return $this->hasMany(self::class, 'paid_entry_id')->orderBy('entry_date');
    }

    public function looksLike(): BelongsTo
    {
        return $this->belongsTo(self::class, 'looks_like_id');
    }

    public function sorter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sorted_by');
    }

    public function getTitleAttribute(): string
    {
        return $this->number ?: 'No number';
    }

    public function getCostDateAttribute()
    {
        return $this->bill_date ?? $this->entry_date;
    }

    public function isMovable(): bool
    {
        return in_array($this->kind, self::MOVABLE, true);
    }

    public function isPossibleRepeat(): bool
    {
        return $this->looks_like_id !== null && ! $this->not_a_repeat;
    }

    public function isDraft(): bool
    {
        return $this->journal_status === 'Draft' || $this->odoo_status === 'Draft';
    }

    /** What was not paid yet in Odoo. Null when the sheets do not say. */
    public function getLeftAttribute(): ?float
    {
        if ($this->kind !== self::BILL) {
            return 0.0;
        }
        if ($this->amount_due !== null) {
            return max(0, abs((float) $this->amount_due));
        }

        return match ($this->odoo_status) {
            'Paid', 'In Payment', 'Reversed' => 0.0,
            'Posted', 'Not Paid', 'Draft' => max(0, (float) $this->amount),
            default => null,
        };
    }

    public function scopeRepeats(Builder $query): void
    {
        $query->where('state', self::TO_SORT)->whereNotNull('looks_like_id')->where('not_a_repeat', false);
    }
}
