<?php

namespace App\Services;

use App\Models\MaterialReceived;
use App\Models\MaterialReceivedCharge;
use App\Models\MaterialReceivedItem;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What the vendor billed for a receipt, item by item. The accountant copies it from the bill.
 * A line amount includes GST; the subtotal and other charges do not.
 */
class ReceiptBillService
{
    public function __construct(private AccountsService $accounts) {}

    private const SAME_PRODUCT = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];

    /** Material from our own store or another site has no vendor bill. Old receipts have no item rows to price. */
    public function hasBill(MaterialReceived $receipt): bool
    {
        return $receipt->receipt_source !== MaterialReceived::SOURCE_DISPATCH && $receipt->items->isNotEmpty();
    }

    /** Starting values for the form: what was saved, else the order's rate, else the vendor's last bill. */
    public function rows(MaterialReceived $receipt): array
    {
        $saved = $receipt->grand_total !== null;

        return $receipt->items->map(function (MaterialReceivedItem $item) use ($receipt, $saved): array {
            $last = $saved ? null : $this->lastBilled($receipt, $item);
            $fromOrder = ! $saved && (float) $item->rate > 0;
            $rate = $saved || $fromOrder ? $item->rate : $last?->rate;
            $quantity = (float) $item->accepted_quantity;
            $discount = match (true) {
                $saved => (float) $item->discount_amount,
                $fromOrder => round($quantity * (float) $rate * (float) $item->purchaseOrderItem?->discount_percent / 100, 2),
                default => 0.0,
            };

            return [
                'id' => $item->id,
                'name' => $item->display_name ?: 'Material',
                'quantity' => $quantity,
                'unit' => $item->unit?->unit_code ?: $item->unit?->unit_name,
                'rate' => $rate === null ? '' : (float) $rate,
                'discount' => $discount ?: '',
                'amount' => match (true) {
                    $saved => round((float) $item->line_amount - (float) $item->tax_amount, 2),
                    $rate === null => '',
                    default => round($quantity * (float) $rate - $discount, 2),
                },
                'tax' => (float) ($saved || $fromOrder ? $item->tax_percent : $last?->tax_percent) ?: '',
                'last_rate' => $last ? (float) $last->rate : null,
                'hint' => match (true) {
                    $fromOrder => 'Rate from the Purchase Order',
                    $last !== null => 'Rate from the last bill, '.$last->materialReceived->received_date?->format('d M Y'),
                    default => null,
                },
            ];
        })->values()->all();
    }

    /** The usual charges, always there to fill in, then any others saved on this bill, then the round-off. */
    public function chargeRows(MaterialReceived $receipt): array
    {
        $saved = $receipt->charges->where('paid_separately', false)->values();
        $row = fn (string $name, bool $fixed, ?MaterialReceivedCharge $charge = null): array => [
            'name' => $name,
            'fixed' => $fixed,
            'amount' => $charge ? (float) $charge->amount : '',
            'tax' => (float) $charge?->tax_percent ?: '',
        ];
        $take = function (string $name) use ($row, &$saved): array {
            $key = $saved->search(fn (MaterialReceivedCharge $charge): bool => $charge->name === $name);

            return $row($name, true, $key === false ? null : $saved->pull($key));
        };

        $usual = array_map($take, MaterialReceivedCharge::USUAL);
        $roundOff = $take(MaterialReceivedCharge::ROUND_OFF);

        return [...$usual, ...$saved->map(fn (MaterialReceivedCharge $charge): array => $row($charge->name, false, $charge))->values(), $roundOff];
    }

    /** The same vendor's bill number on another receipt: one bill for two deliveries, or one entered twice. */
    public function sameBill(MaterialReceived $receipt, string $billNumber): ?MaterialReceived
    {
        if (! $receipt->vendor_id && ! $receipt->vendor_name) {
            return null;
        }

        return MaterialReceived::query()
            ->whereKeyNot($receipt->id)
            ->where('bill_number', $billNumber)
            ->when(
                $receipt->vendor_id,
                fn ($query, $vendorId) => $query->where('vendor_id', $vendorId),
                fn ($query) => $query->where('vendor_name', $receipt->vendor_name)
            )
            ->whereNotNull('grand_total')
            ->latest('id')
            ->first();
    }

    /** Works the bill out again from what was typed and saves it, or says what does not fit. */
    public function save(MaterialReceived $receipt, array $data): void
    {
        $typed = collect($data['items'])->keyBy('id');
        $lines = $receipt->items->map(fn (MaterialReceivedItem $item): array => $this->line($item, $typed));

        $charges = $this->charges($data['charges'] ?? [], false);

        $subtotal = round($lines->sum('amount'), 2);
        $tax = round($lines->sum('tax_amount') + $charges->sum('tax_amount'), 2);
        $other = round($charges->sum('amount'), 2);
        $total = round($subtotal + $tax + $other, 2);
        $billTotal = round((float) $data['bill_total'], 2);

        if (abs($total - $billTotal) >= 0.005) {
            throw ValidationException::withMessages(['bill_total' => 'The items and charges come to ₹'.number_format($total, 2)
                .', but the bill total is ₹'.number_format($billTotal, 2).'. Correct the amounts, or use Round-off for a small difference. A charge that is not printed on the bill goes under Paid separately.']);
        }

        foreach ($receipt->items as $index => $item) {
            $item->update(collect($lines[$index])->except('amount')->all());
        }

        // The bill shows who the vendor is, even when the site did not know.
        if (! $receipt->vendor_id && ($data['vendor_id'] ?? null)) {
            $receipt->vendor()->associate($data['vendor_id']);
            $receipt->vendor_name = $receipt->vendor->vendor_name;
        }

        $receipt->update([
            'bill_number' => trim($data['bill_number']),
            'bill_date' => $data['bill_date'] ?? $receipt->bill_date ?? $receipt->received_date,
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'other_charges' => $other,
            'grand_total' => $total,
        ]);

        // Charges paid separately are not on the vendor's bill, so they stay out of the totals above.
        $receipt->charges()->where('paid_separately', false)->delete();
        $receipt->charges()->createMany($charges);
        $this->saveSeparate($receipt, $this->charges($data['separate'] ?? [], true));
        $receipt->unsetRelation('charges');

        $this->accounts->syncReceipt($receipt);
    }

    /** Each of these is owed on its own in Accounts, so a charge that stays keeps its row. */
    private function saveSeparate(MaterialReceived $receipt, Collection $typed): void
    {
        $saved = $receipt->charges()->where('paid_separately', true)->get()->keyBy('id');

        foreach ($typed as $row) {
            $charge = $saved->pull((int) $row['id']);
            unset($row['id']);
            $charge ? $charge->update($row) : $receipt->charges()->create($row);
        }

        $saved->each(fn (MaterialReceivedCharge $charge) => $this->accounts->dropCharge($charge));
    }

    /** Rows left without an amount are not charges. */
    private function charges(array $typed, bool $separately): Collection
    {
        return collect($typed)
            ->filter(fn (array $row): bool => round((float) ($row['amount'] ?? 0), 2) != 0)
            ->map(function (array $row) use ($separately): array {
                $amount = round((float) $row['amount'], 2);
                $percent = $separately ? 0.0 : round((float) ($row['tax'] ?? 0), 4);

                return [
                    ...($separately ? ['id' => $row['id'] ?? 0] : []),
                    'name' => trim($row['name']),
                    'paid_separately' => $separately,
                    'amount' => $amount,
                    'tax_percent' => $percent,
                    'tax_amount' => round($amount * $percent / 100, 2),
                    'paid_to' => $separately ? ($row['paid_to'] ?? null) : null,
                    'paid_by' => $separately ? ($row['paid_by'] ?? null) : null,
                ];
            })->values();
    }

    private function line(MaterialReceivedItem $item, Collection $typed): array
    {
        $row = $typed->get($item->id);

        if ($row === null || ($row['amount'] ?? null) === null) {
            throw ValidationException::withMessages(['items' => "Enter the amount of {$item->display_name}."]);
        }

        $amount = round((float) $row['amount'], 2);
        $discount = round((float) ($row['discount'] ?? 0), 2);
        $percent = round((float) ($row['tax'] ?? 0), 4);
        $tax = round($amount * $percent / 100, 2);
        $quantity = (float) $item->accepted_quantity;

        return [
            'amount' => $amount,
            'rate' => $quantity > 0 ? round(($amount + $discount) / $quantity, 4) : null,
            'discount_amount' => $discount,
            'tax_percent' => $percent,
            'tax_amount' => $tax,
            'line_amount' => round($amount + $tax, 2),
        ];
    }

    private function lastBilled(MaterialReceived $receipt, MaterialReceivedItem $item): ?MaterialReceivedItem
    {
        if (! $receipt->vendor_id || ! $item->material_type_id) {
            return null;
        }

        $query = MaterialReceivedItem::query()
            ->with('materialReceived')
            ->where('rate', '>', 0)
            ->whereHas('materialReceived', fn ($query) => $query
                ->whereKeyNot($receipt->id)
                ->where('vendor_id', $receipt->vendor_id)
                ->whereNotNull('grand_total'));

        // A null size or brand has to match a null one.
        foreach (self::SAME_PRODUCT as $column) {
            $query->where($column, $item->{$column});
        }

        return $query->latest('id')->first();
    }
}
