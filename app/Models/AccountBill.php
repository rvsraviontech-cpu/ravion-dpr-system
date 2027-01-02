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

    /** A day to day cost of a site, such as an auto between two sites, cleaning or food. */
    public const SITE = 'Site expense';

    public const MOVE_MATERIAL = 'Auto for shifting material';

    public const MOVE_LABOUR = 'Auto for shifting labour';

    /** The ones that go from one site to another. */
    public const MOVES = [self::MOVE_MATERIAL, self::MOVE_LABOUR];

    /** What a site expense can be for. Anything else is written out. */
    public const SITE_TYPES = [self::MOVE_MATERIAL, self::MOVE_LABOUR, 'Site cleaning', 'Food on site'];

    /** Salaries, rent and the other bills of Monthly Expenses. The category is the name of an ExpenseType. */
    public const MONTHLY = 'Monthly expense';

    /** Made when a Labour Payment Register is approved, one for each project. */
    public const WAGES = 'Labour wages';

    /** What an engineer chooses for materials bought directly from a shop. */
    public const MATERIALS = 'Materials';

    public const KINDS = [self::MONTHLY, self::SITE, self::VENDOR, self::EXPENSE, self::CONTRACTOR, self::ADVANCE, self::OTHER, self::WAGES];

    /** The ones a person can add. */
    public const TYPED_KINDS = [self::MONTHLY, self::SITE, self::VENDOR, self::EXPENSE, self::CONTRACTOR, self::ADVANCE, self::OTHER];

    /** A "Pay by" date this many days ahead stands out. */
    public const SOON = 3;

    protected $fillable = [
        'kind', 'status', 'vendor_id', 'contractor_id', 'user_id', 'employee_id', 'payee_name', 'project_id', 'from_project_id', 'category',
        'bill_number', 'bill_date', 'due_date', 'pay_by_chosen', 'description', 'amount', 'paid_amount',
        'approval', 'approved_amount', 'approved_by', 'approved_at', 'approved_by_call', 'call_confirmed_at', 'approval_note',
        'created_by', 'checked_by', 'checked_at', 'reason',
        'contractor_job_id', 'labour_register_id', 'hold_percent', 'held_amount', 'hold_released_by', 'hold_released_at',
        'urgent_at', 'urgent_by', 'urgent_reason',
    ];

    protected $attributes = ['status' => 'Open', 'approval' => 'Not needed', 'paid_amount' => 0, 'approved_by_call' => false, 'held_amount' => 0, 'hold_percent' => 0];

    protected $casts = [
        'bill_date' => 'date',
        'due_date' => 'date',
        'pay_by_chosen' => 'boolean',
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

    /** Whose salary this is. */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Where the material or the labour was moved from. Empty when it came from the Head Office store. */
    public function fromProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'from_project_id');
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

    /** The entry in Odoo History that it was made from. */
    public function odooEntry(): BelongsTo
    {
        return $this->belongsTo(OdooEntry::class);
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

    /** A vendor's bill, or materials that an engineer bought and is paid back for. */
    public function isForMaterials(): bool
    {
        return $this->kind === self::VENDOR || ($this->kind === self::EXPENSE && $this->category === self::MATERIALS);
    }

    /** What needs the CEO only above the approval limit. */
    public function isFreeWhenSmall(): bool
    {
        return $this->isForMaterials() || $this->kind === self::SITE;
    }

    public function isMove(): bool
    {
        return $this->kind === self::SITE && in_array($this->category, self::MOVES, true);
    }

    /** Where a move came from, for lists that show the site it went to. */
    public function getMovedFromAttribute(): ?string
    {
        return $this->isMove() ? 'from '.($this->fromProject?->project_name ?? 'Head Office') : null;
    }

    /** How near the "Pay by" date is, when it is close enough to matter. */
    public function getPayByNoteAttribute(): ?string
    {
        if ($this->status !== 'Open' || $this->balance <= 0) {
            return null;
        }
        $days = (int) today()->diffInDays($this->due_date, false);

        return match (true) {
            $days < 0 => abs($days).' '.(abs($days) === 1 ? 'day' : 'days').' late',
            $days === 0 => 'Today',
            $days === 1 => 'Tomorrow',
            $days <= self::SOON => "In {$days} days",
            default => null,
        };
    }

    /** What may be paid now: only what the CEO approved. Small amounts for materials need no approval. */
    public function getPayableNowAttribute(): float
    {
        return $this->approval !== 'Not needed' ? max(0, min($this->due_now, round((float) $this->approved_amount - (float) $this->paid_amount, 2))) : $this->due_now;
    }

    /**
     * The part that still waits for the CEO. The rest of a vendor's bill waits until it is released;
     * the rest of any other bill only when Accounts asks for it again.
     */
    public function getToReleaseAttribute(): float
    {
        return $this->status === 'Open' && ($this->approval === 'Waiting' || ($this->kind === self::VENDOR && $this->approval === 'Approved'))
            ? max(0, round((float) $this->amount - max((float) $this->approved_amount, (float) $this->paid_amount), 2)) : 0.0;
    }

    /** What the CEO left out when approving a lower amount. Accounts can ask for it. */
    public function getNotApprovedAttribute(): float
    {
        return $this->status === 'Open' && $this->kind !== self::VENDOR && $this->approval === 'Approved'
            ? max(0, round((float) $this->amount - max((float) $this->approved_amount, (float) $this->paid_amount), 2)) : 0.0;
    }

    /** One word for the list: what this bill is waiting for. */
    public function getStateAttribute(): string
    {
        return match (true) {
            $this->status !== 'Open' => $this->status,
            $this->balance <= 0 => 'Paid',
            $this->approval === 'Rejected' => 'Rejected by CEO',
            $this->saidPaid() => 'Enter payment',
            $this->approval !== 'Waiting' && $this->due_now <= 0 => 'Held back',
            $this->to_release > 0 && $this->payable_now <= 0 => 'Waiting for CEO',
            $this->payable_now <= 0 => 'Rest not approved',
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
            $this->employee_id !== null => 'employee-'.$this->employee_id,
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
        return $this->status === 'Open' && $this->payable_now > 0 && $this->approval !== 'Rejected';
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
        $query->due()->where('approval', '!=', 'Rejected')->where(fn (Builder $any) => $any
            ->where('approval', 'Not needed')->orWhereColumn('approved_amount', '>', 'paid_amount'));
    }

    /** Vendor bills, or what is left of them, for which the CEO has to release money. */
    public function scopeToRelease(Builder $query): void
    {
        $query->unpaid()->where('kind', self::VENDOR)->where(fn (Builder $any) => $any->where('approval', 'Waiting')
            ->orWhere(fn (Builder $part) => $part->where('approval', 'Approved')->whereColumn('approved_amount', '<', 'amount')));
    }

    /** Everything else the company pays, for which the CEO has to approve the payment. */
    public function scopeToApprove(Builder $query): void
    {
        $query->unpaid()->where('kind', '!=', self::VENDOR)->where('approval', 'Waiting');
    }

    /** Everything that waits for the CEO. */
    public function scopeForCeo(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any->toRelease()->orWhere(fn (Builder $other) => $other->toApprove()));
    }
}
