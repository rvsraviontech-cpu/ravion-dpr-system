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
