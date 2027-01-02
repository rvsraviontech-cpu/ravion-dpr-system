<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Small choices of the company that can be changed on the screen. */
class AccountSetting extends Model
{
    use KeepsEveryChange;

    public const APPROVAL_LIMIT = 'approval_limit';

    /** How salaries are worked out, with what counts until someone changes it. */
    public const SALARY_RULES = ['hr_day_base' => 'month', 'hr_weekly_off' => '0', 'hr_weekly_off_paid' => '1', 'hr_paid_leave' => '1.5', 'hr_leave_carried' => 'year', 'hr_use_kept_from' => null];

    protected $fillable = ['name', 'value'];

    /** What the Audit Trail calls it. */
    public function getNumberAttribute(): string
    {
        return '"'.str_replace('_', ' ', $this->name).'"';
    }

    /** Materials and site expenses above this amount need the CEO. It counts the whole bill, not each payment. */
    public static function approvalLimit(): float
    {
        return (float) (self::query()->where('name', self::APPROVAL_LIMIT)->value('value') ?? 2000);
    }

    /** @return array<string, string|null> */
    public static function salaryRules(): array
    {
        return self::query()->whereIn('name', array_keys(self::SALARY_RULES))->pluck('value', 'name')->all() + self::SALARY_RULES;
    }

    /** The usual weekday for paying vendors, 0 for Sunday. Empty: no fixed day. It never stops a payment on another day. */
    public static function paymentDay(): ?int
    {
        $value = self::query()->where('name', 'vendor_payment_day')->value('value');

        return $value === null || $value === '' ? null : (int) $value;
    }

    public static function nextPaymentDate(): ?Carbon
    {
        $day = self::paymentDay();

        return $day === null ? null : today()->addDays(($day - today()->dayOfWeek + 7) % 7);
    }
}
