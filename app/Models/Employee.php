<?php

namespace App\Models;

use App\Helpers\AuditHelper;
use App\Support\TestingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/** Someone who gets a monthly salary. The labourers on the sites are in the Labour Master. */
class Employee extends Model
{
    public const GENDERS = ['Male', 'Female', 'Other'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected $fillable = [
        'name', 'user_id', 'department_id', 'employee_designation_id', 'joining_date', 'exit_date',
        'mobile', 'email', 'address', 'date_of_birth', 'gender', 'blood_group', 'emergency_name', 'emergency_mobile',
        'aadhaar_number', 'pan_number', 'account_holder', 'bank_name', 'account_number', 'ifsc_code', 'upi_id', 'remarks', 'created_by',
    ];

    protected $casts = ['joining_date' => 'date', 'exit_date' => 'date', 'date_of_birth' => 'date'];

    /** The Audit Trail says what was changed and by whom, but not the private details themselves. */
    protected static function booted(): void
    {
        static::created(fn (self $employee) => $employee->log('Created', "Employee {$employee->name} added."));
        static::updated(function (self $employee): void {
            $fields = collect($employee->getChanges())->except('updated_at')->keys()->map(fn (string $field): string => Str::of($field)->replaceEnd('_id', '')->replace('_', ' ')->toString());
            if ($fields->isNotEmpty()) {
                $employee->log('Changed', "Employee {$employee->name} changed: {$fields->implode(', ')}.");
            }
        });
        static::deleting(fn () => TestingMode::on() ?: throw new LogicException('An employee who left gets a last working day and is never deleted.'));
        static::deleted(fn (self $employee) => $employee->log('Deleted', "Employee {$employee->name} deleted while testing."));
    }

    public function log(string $action, string $text): void
    {
        AuditHelper::log('HR', $action, 'Employee', $this->id, $text);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(EmployeeDesignation::class, 'employee_designation_id');
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(EmployeeSalary::class)->orderBy('from_month');
    }

    public function slips(): HasMany
    {
        return $this->hasMany(EmployeeSalarySlip::class)->orderByDesc('month')->orderByDesc('id');
    }

    /** The code of the ERP login, so that one person does not get two. */
    public function getCodeAttribute(): string
    {
        return $this->user?->employee_code ?: 'EMP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getHasLeftAttribute(): bool
    {
        return $this->exit_date !== null && $this->exit_date->lt(today());
    }

    /** The monthly salary that counts in a month. */
    public function salaryIn(CarbonInterface $month): float
    {
        $last = $this->salaries->last(fn (EmployeeSalary $salary): bool => $salary->from_month->lte($month));

        return (float) ($last ?? $this->salaries->first())?->amount;
    }

    public function worksOn(CarbonInterface $day): bool
    {
        return $this->joining_date->lte($day) && ($this->exit_date === null || $this->exit_date->gte($day));
    }

    /** People who were employed at least a part of the month. */
    public function scopeEmployedIn(Builder $query, CarbonInterface $month): void
    {
        $query->whereDate('joining_date', '<=', $month->copy()->endOfMonth())
            ->where(fn (Builder $any) => $any->whereNull('exit_date')->orWhereDate('exit_date', '>=', $month->copy()->startOfMonth()));
    }
}
