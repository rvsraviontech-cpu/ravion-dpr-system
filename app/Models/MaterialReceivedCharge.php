<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named charge of a delivery that is not one of its materials, such as auto or hamali. */
class MaterialReceivedCharge extends Model
{
    /** Always offered on the bill form. Others are added by name. */
    public const USUAL = ['Auto charges', 'Hamali charges', 'Loading and unloading charges'];

    /** Names suggested while typing any other charge. */
    public const SUGGESTED = ['Auto charges', 'Hamali charges', 'Loading charges', 'Unloading charges', 'Loading and unloading charges', 'Tip charges'];

    public const ROUND_OFF = 'Round-off';

    /** Who paid a charge that is not on the vendor's bill. */
    public const PAYERS = [self::BY_ACCOUNTS, self::BY_ENGINEER, self::NOT_PAID];

    /** As shown to the accountant: says plainly what is still to be paid. */
    public const PAYER_LABELS = [
        self::BY_ACCOUNTS => 'Accounts, already paid by UPI',
        self::BY_ENGINEER => self::BY_ENGINEER,
        self::NOT_PAID => 'Not paid yet, Accounts will pay',
    ];

    public const BY_ACCOUNTS = 'Accounts by UPI';

    public const NOT_PAID = 'Not paid yet';

    public const BY_ENGINEER = 'Engineer, to be paid back';

    public function accountBill(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AccountBill::class);
    }

    protected $fillable = ['name', 'paid_separately', 'amount', 'tax_percent', 'tax_amount', 'paid_to', 'paid_by', 'account_bill_id'];

    protected $casts = [
        'paid_separately' => 'boolean',
        'amount' => 'decimal:2',
        'tax_percent' => 'decimal:4',
        'tax_amount' => 'decimal:2',
    ];
}
