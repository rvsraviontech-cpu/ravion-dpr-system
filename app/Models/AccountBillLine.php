<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a contractor's bill was worked out. */
class AccountBillLine extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['contractor_job_item_id', 'name', 'quantity', 'unit', 'rate', 'amount'];

    protected $casts = ['quantity' => 'decimal:3', 'rate' => 'decimal:2', 'amount' => 'decimal:2'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class, 'account_bill_id');
    }
}
