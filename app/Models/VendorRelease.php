<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One decision of the CEO on money for vendors. Below zero: unpaid money was taken back. */
class VendorRelease extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['amount', 'by_call', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'by_call' => 'boolean'];

    public function lines(): HasMany
    {
        return $this->hasMany(VendorReleaseLine::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
