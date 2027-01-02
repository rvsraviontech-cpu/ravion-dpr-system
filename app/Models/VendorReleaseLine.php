<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorReleaseLine extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['account_bill_id', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function release(): BelongsTo
    {
        return $this->belongsTo(VendorRelease::class, 'vendor_release_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class, 'account_bill_id');
    }
}
