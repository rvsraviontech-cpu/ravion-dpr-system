<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;

/** An account that bills are paid from and clients pay into. */
class MoneyAccount extends Model
{
    use KeepsEveryChange;

    public const KINDS = ['Company bank account', 'Personal account', 'Cash'];

    protected $fillable = ['name', 'kind', 'details', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
