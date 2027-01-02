<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing the company owes: a vendor's bill, an engineer's expense, a contractor's bill or advance, rent and so on. */
class AccountBill extends Model
{
    use KeepsEveryChange;

    public const VENDOR = 'Vendor bill';

    public const EXPENSE = 'Engineer expense';

    public const CONTRACTOR = 'Contractor bill';

    public const ADVANCE = 'Contractor advance';

    public const OTHER = 'Other';

    public const KINDS = [self::VENDOR, self::EXPENSE, self::CONTRACTOR, self::ADVANCE, self::OTHER];

    protected $fillable = [
        'kind', 'status', 'vendor_id', 'contractor_id', 'user_id', 'payee_name', 'project_id', 'category',
        'bill_number', 'bill_date', 'due_date', 'description', 'amount', 'paid_amount',
        'approval', 'approved_amount', 'approved_by', 'approved_at', 'approved_by_call', 'call_confirmed_at', 'approval_note',
        'created_by', 'checked_by', 'checked_at', 'reason',
    ];

    protected $attributes = ['status' => 'Open', 'approval' => 'Not needed', 'paid_amount' => 0, 'approved_by_call' => false];

    protected $casts = [
        'bill_date' => 'date',
        'due_date' => 'date',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'approved_by_call' => 'boolean',
        'call_confirmed_at' => 'datetime',
        'checked_at' => 'datetime',
    ];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** The deliveries a vendor's bill covers. */
    public function receipts(): HasMany
    {
        return $this->hasMany(MaterialReceived::class);
    }

    /** The delivery charge, paid separately, that this was made from. */
    public function charges(): HasMany
    {
        return $this->hasMany(MaterialReceivedCharge::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AccountPaymentLine::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(AccountFile::class);
    }

    public function getNumberAttribute(): string
    {
        return 'BILL-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getBalanceAttribute(): float
    {
        return round((float) $this->amount - (float) $this->paid_amount, 2);
    }

    /** One word for the list: what this bill is waiting for. */
    public function getStateAttribute(): string
    {
        return match (true) {
            $this->status !== 'Open' => $this->status,
            $this->balance <= 0 => 'Paid',
            $this->approval === 'Waiting' => 'Waiting for CEO',
            $this->approval === 'Rejected' => 'Rejected by CEO',
            $this->due_date->lt(today()) => 'Overdue',
            (float) $this->paid_amount > 0 => 'Part paid',
            default => 'To pay',
        };
    }

    /** Bills with the same key can be paid together. */
    public function getPayeeKeyAttribute(): string
    {
        return match (true) {
            $this->vendor_id !== null => 'vendor-'.$this->vendor_id,
            $this->contractor_id !== null => 'contractor-'.$this->contractor_id,
            $this->user_id !== null => 'user-'.$this->user_id,
            default => 'name-'.mb_strtolower(trim($this->payee_name)),
        };
    }

    public function getPlaceAttribute(): string
    {
        if ($this->project_id) {
            return $this->project?->project_name ?? '-';
        }

        return $this->kind === self::VENDOR && $this->receipts->isNotEmpty() ? 'Several projects' : 'Head Office';
    }

    /** Made from a delivery, so its amount is corrected on the receipt. */
    public function comesFromReceipt(): bool
    {
        return $this->receipts()->exists() || $this->charges()->exists();
    }

    public function canBePaid(): bool
    {
        return $this->status === 'Open' && $this->balance > 0 && in_array($this->approval, ['Not needed', 'Approved'], true);
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', 'Open')->whereColumn('paid_amount', '<', 'amount');
    }

    public function scopePayable(Builder $query): void
    {
        $query->unpaid()->whereIn('approval', ['Not needed', 'Approved']);
    }
}
