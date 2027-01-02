<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The salary of one person for one month, as it was worked out when it was sent to the CEO. */
class EmployeeSalarySlip extends Model
{
    protected $fillable = ['employee_id', 'month', 'account_bill_id', 'monthly_salary', 'days', 'worked_out', 'extra', 'extra_note'];

    protected $casts = ['month' => 'date', 'days' => 'array', 'monthly_salary' => 'decimal:2', 'worked_out' => 'decimal:2', 'extra' => 'decimal:2'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(AccountBill::class, 'account_bill_id');
    }
}
