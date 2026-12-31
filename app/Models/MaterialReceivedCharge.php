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
    public const PAYERS = ['Accounts by UPI', 'Engineer, to be paid back', 'Not paid yet'];

    protected $fillable = ['name', 'paid_separately', 'amount', 'tax_percent', 'tax_amount', 'paid_to', 'paid_by'];

    protected $casts = [
        'paid_separately' => 'boolean',
        'amount' => 'decimal:2',
        'tax_percent' => 'decimal:4',
        'tax_amount' => 'decimal:2',
    ];
}
