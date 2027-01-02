<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A day marked by hand. Days without one follow from the use of the ERP. */
class EmployeeAttendance extends Model
{
    public const PRESENT = 'Present';

    public const HALF = 'Half day';

    public const ABSENT = 'Absent';

    public const HOLIDAY = 'Holiday';

    /** Status => its letter in the month table. */
    public const STATUSES = [self::PRESENT => 'P', self::HALF => 'H', self::ABSENT => 'A', self::HOLIDAY => 'O'];

    protected $fillable = ['employee_id', 'date', 'status', 'entered_by'];

    protected $casts = ['date' => 'date'];

    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }
}
