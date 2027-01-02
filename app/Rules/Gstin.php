<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A GST number: state code, PAN, entity number, Z and a check character that catches typing mistakes. */
class Gstin implements ValidationRule
{
    private const CHARACTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** State codes used in GST numbers. */
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana',
        '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland',
        '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand',
        '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu',
        '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', (string) $value)) {
            $fail('The GST number has 15 characters, such as 36ABCDE1234F1Z1. Please check it.');

            return;
        }
        if (self::checkCharacter(substr($value, 0, 14)) !== $value[14]) {
            $fail('This GST number has a typing mistake. Please compare it with the bill.');
        }
    }

    public static function checkCharacter(string $first14): string
    {
        $sum = 0;
        foreach (str_split($first14) as $position => $character) {
            $product = strpos(self::CHARACTERS, $character) * ($position % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::CHARACTERS[(36 - $sum % 36) % 36];
    }
}
