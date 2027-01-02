<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money that was paid, over one or more bills of the same payee. The ERP records it; it does not send it. */
class AccountPayment extends Model
{
    use KeepsEveryChange;

    public const METHODS = ['UPI', 'Bank transfer', 'Cheque', 'Cash'];

    /** No money moves: an earlier advance to the contractor is taken off the bill. */
    public const FROM_ADVANCE = 'Advance adjusted';

    protected $fillable = [
        'status', 'paid_on', 'money_account_id', 'method', 'reference', 'payee_name', 'amount', 'note',
        'created_by', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected $attributes = ['status' => 'Paid'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'cancelled_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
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
        return 'PAY-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
