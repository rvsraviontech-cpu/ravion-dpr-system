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

    /** Made when a Labour Payment Register is approved, one for each project. */
    public const WAGES = 'Labour wages';

    public const KINDS = [self::VENDOR, self::EXPENSE, self::CONTRACTOR, self::ADVANCE, self::OTHER, self::WAGES];

    /** The ones a person can add. */
    public const TYPED_KINDS = [self::VENDOR, self::EXPENSE, self::CONTRACTOR, self::ADVANCE, self::OTHER];

    protected $fillable = [
        'kind', 'status', 'vendor_id', 'contractor_id', 'user_id', 'payee_name', 'project_id', 'category',
        'bill_number', 'bill_date', 'due_date', 'description', 'amount', 'paid_amount',
        'approval', 'approved_amount', 'approved_by', 'approved_at', 'approved_by_call', 'call_confirmed_at', 'approval_note',
        'created_by', 'checked_by', 'checked_at', 'reason',
        'contractor_job_id', 'labour_register_id', 'hold_percent', 'held_amount', 'hold_released_by', 'hold_released_at',
        'urgent_at', 'urgent_by', 'urgent_reason',
    ];

    protected $attributes = ['status' => 'Open', 'approval' => 'Not needed', 'paid_amount' => 0, 'approved_by_call' => false, 'held_amount' => 0, 'hold_percent' => 0];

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
        'hold_percent' => 'decimal:2',
        'held_amount' => 'decimal:2',
        'hold_released_at' => 'datetime',
        'urgent_at' => 'datetime',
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

    /** How a contractor's bill was worked out. */
    public function parts(): HasMany
    {
        return $this->hasMany(AccountBillLine::class)->orderBy('id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ContractorJob::class, 'contractor_job_id');
    }

    public function labourDays(): HasMany
    {
        return $this->hasMany(ContractorLabourDay::class)->orderBy('work_date');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(VendorReleaseLine::class);
    }

    public function labourRegister(): BelongsTo
    {
        return $this->belongsTo(WeeklyLabourPaymentRegister::class, 'labour_register_id');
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

    /** Left to pay, apart from money held back until the work is approved. */
    public function getDueNowAttribute(): float
    {
        return max(0, round($this->balance - (float) $this->held_amount, 2));
    }

    /** The CEO releases a vendor's bill in full or in part. Small bills need no release. */
    public function isReleased(): bool
    {
        return $this->kind === self::VENDOR && $this->approval !== 'Not needed';
    }

    /** What may be paid now. Of a vendor's bill, only what the CEO released. */
    public function getPayableNowAttribute(): float
    {
        return $this->isReleased() ? max(0, min($this->due_now, round((float) $this->approved_amount - (float) $this->paid_amount, 2))) : $this->due_now;
    }

    /** The part of a vendor's bill that still waits for the CEO. */
    public function getToReleaseAttribute(): float
    {
        return $this->isReleased() && $this->status === 'Open' && $this->approval !== 'Rejected'
            ? max(0, round((float) $this->amount - max((float) $this->approved_amount, (float) $this->paid_amount), 2)) : 0.0;
    }

    /** One word for the list: what this bill is waiting for. */
    public function getStateAttribute(): string
    {
        return match (true) {
            $this->status !== 'Open' => $this->status,
            $this->balance <= 0 => 'Paid',
            $this->saidPaid() => 'Enter payment',
            $this->approval !== 'Waiting' && $this->due_now <= 0 => 'Held back',
            $this->approval === 'Waiting', $this->approval === 'Approved' && $this->payable_now <= 0 => 'Waiting for CEO',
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
            $this->labour_register_id !== null => 'register-'.$this->labour_register_id,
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

    /** The receipt says Accounts already paid this charge, but that payment is not entered here. */
    public function saidPaid(): bool
    {
        return $this->kind === self::OTHER && $this->balance > 0 && $this->charges->contains('paid_by', MaterialReceivedCharge::BY_ACCOUNTS);
    }

    /** Worked out by the ERP, so it is cancelled and made again instead of edited. */
    public function isWorkedOut(): bool
    {
        return $this->labour_register_id !== null || $this->parts()->exists();
    }

    public function canBePaid(): bool
    {
        return $this->status === 'Open' && $this->payable_now > 0 && in_array($this->approval, ['Not needed', 'Approved'], true);
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', 'Open')->whereColumn('paid_amount', '<', 'amount');
    }

    /** Unpaid, apart from bills where only the held-back part is left. */
    public function scopeDue(Builder $query): void
    {
        $query->unpaid()->whereRaw('paid_amount < amount - held_amount');
    }

    public function scopePayable(Builder $query): void
    {
        $query->due()->whereIn('approval', ['Not needed', 'Approved'])->where(fn (Builder $any) => $any
            ->where('kind', '!=', self::VENDOR)->orWhere('approval', 'Not needed')->orWhereColumn('approved_amount', '>', 'paid_amount'));
    }

    /** Vendor bills, or what is left of them, for which the CEO has to release money. */
    public function scopeToRelease(Builder $query): void
    {
        $query->unpaid()->where('kind', self::VENDOR)->where(fn (Builder $any) => $any->where('approval', 'Waiting')
            ->orWhere(fn (Builder $part) => $part->where('approval', 'Approved')->whereColumn('approved_amount', '<', 'amount')));
    }

    /** Everything that waits for the CEO. */
    public function scopeForCeo(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->toRelease()->orWhere(fn (Builder $other) => $other->unpaid()->where('kind', '!=', self::VENDOR)->where('approval', 'Waiting')));
    }
}
