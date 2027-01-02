<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vendor extends Model
{
    /** What Accounts needs to know about every vendor. Bank or UPI, GST and PAN are looked at on their own. */
    private const NEEDED = ['mobile' => 'Mobile', 'address' => 'Address', 'city' => 'City', 'state' => 'State', 'pan_number' => 'PAN'];

    protected $fillable = [
        'vendor_code', 'material_category_id', 'vendor_name', 'contact_person', 'mobile', 'alternate_mobile', 'email',
        'address', 'city', 'state', 'pincode', 'gst_number', 'no_gst', 'pan_number', 'payment_terms', 'credit_days',
        'account_holder', 'bank_name', 'account_number', 'ifsc_code', 'upi_id', 'remarks', 'is_active',
    ];

    protected $casts = ['no_gst' => 'boolean', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MaterialCategory::class, 'material_category_id');
    }

    /** @return list<string> The details that are still to be filled in. They never stop any work. */
    public function getMissingAttribute(): array
    {
        $missing = array_values(array_filter(self::NEEDED, fn (string $label, string $field): bool => blank($this->{$field}), ARRAY_FILTER_USE_BOTH));

        if (! $this->no_gst && blank($this->gst_number)) {
            $missing[] = 'GST number';
        }
        if (blank($this->upi_id) && (blank($this->account_number) || blank($this->ifsc_code))) {
            $missing[] = 'Bank account or UPI';
        }

        return $missing;
    }

    public function scopeIncomplete(Builder $query): void
    {
        $blank = fn (string $field) => fn (Builder $any) => $any->whereNull($field)->orWhere($field, '');

        $query->where(function (Builder $any) use ($blank): void {
            foreach (array_keys(self::NEEDED) as $field) {
                $any->orWhere($blank($field));
            }
            $any->orWhere(fn (Builder $gst) => $gst->where('no_gst', false)->where($blank('gst_number')))
                ->orWhere(fn (Builder $pay) => $pay->where($blank('upi_id'))->where(fn (Builder $bank) => $bank->where($blank('account_number'))->orWhere($blank('ifsc_code'))));
        });
    }
}
