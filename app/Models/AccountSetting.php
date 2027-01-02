<?php

namespace App\Models;

use App\Models\Concerns\KeepsEveryChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Small choices of the company that can be changed on the screen. */
class AccountSetting extends Model
{
    use KeepsEveryChange;

    protected $fillable = ['name', 'value'];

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
