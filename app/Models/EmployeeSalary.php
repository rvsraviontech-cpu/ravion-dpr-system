<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A monthly salary and the month from which it counts. */
class EmployeeSalary extends Model
{
    protected $fillable = ['employee_id', 'from_month', 'amount', 'created_by'];

    protected $casts = ['from_month' => 'date', 'amount' => 'decimal:2'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
