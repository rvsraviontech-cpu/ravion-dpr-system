<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientPaymentReceipt extends Model
{
    use KeepsEveryChange;

    protected $table = 'client_payment_receipts';

    protected $fillable = [
        'contract_id',
        'first_receipt_id',
        'money_account_id',
        'milestone_id',
        'receipt_reference',
        'received_on',
        'amount',
        'payment_method',
        'transaction_reference',
        'remarks',
        'status',
        'recorded_by',
        'verified_by',
        'verified_at',
        'voided_by',
        'voided_at',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** The rows of one payment have the same key. */
    public function getPaymentKeyAttribute(): int
    {
        return $this->first_receipt_id ?? $this->id;
    }

    public function getNumberAttribute(): string
    {
        return 'REC-'.str_pad((string) $this->payment_key, 4, '0', STR_PAD_LEFT);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(AccountFile::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentContract::class, 'contract_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentMilestone::class, 'milestone_id');
    }
}
