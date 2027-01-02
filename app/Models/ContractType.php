<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;

/** What a contract is for, such as Plumbing or Masonry. */
class ContractType extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['name', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];
}
