@extends('layouts.app')

@section('content')
@php
    $plain = fn ($value) => (float) $value ?: '';
    $rows = $purchaseOrder->items->map(fn ($item) => [
        'id' => $item->id, 'name' => $item->product_name, 'details' => collect([$item->specification_text, $item->brand_name])->filter()->implode(' · '),
        'quantity' => (float) $item->ordered_quantity, 'unit' => $item->unit_code ?: $item->unit_name,
        'rate' => old("items.{$item->id}.rate", $plain($item->rate)) ?? '', 'discount' => old("items.{$item->id}.discount_percent", $plain($item->discount_percent)) ?? '', 'tax' => old("items.{$item->id}.tax_percent", $plain($item->tax_percent)) ?? '',
    ]);
    $input = 'w-full rounded-md border border-blue-300 bg-white px-1.5 py-1 text-sm';
@endphp
<div class="bright mx-auto max-w-6xl space-y-5">
    <div class="page-hero">
        <h1>Rates for {{ $purchaseOrder->po_number }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $purchaseOrder->vendor_name }} · {{ $purchaseOrder->project_name }}. Deliveries not billed yet will start from these rates.</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ route('purchase-orders.update', $purchaseOrder) }}" class="panel"
          x-data="{ rows: @js($rows), other: @js(old('other_charges', $plain($purchaseOrder->other_charges)) ?? ''),
                    round(value) { return Number(Math.round(Number(value + 'e2')) + 'e-2') || 0 },
                    line(row) { const gross = this.round(row.quantity * Number(row.rate || 0)); const net = this.round(gross - this.round(gross * Number(row.discount || 0) / 100)); return this.round(net + this.round(net * Number(row.tax || 0) / 100)) },
                    get total() { return this.round(this.rows.reduce((sum, row) => sum + this.line(row), Number(this.other || 0))) },
                    money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf
        @method('PUT')
        <div class="overflow-x-auto">
            <table class="sheet">
                <thead><tr><th>Product</th><th class="sheet-num">Ordered</th><th class="sheet-num">Rate ₹</th><th class="sheet-num">Discount %</th><th class="sheet-num">GST %</th><th class="sheet-num">Amount</th></tr></thead>
                <tbody>
                    <template x-for="row in rows" :key="row.id">
                        <tr>
                            <td style="min-width:9rem"><span x-text="row.name"></span><div class="text-xs text-gray-600" x-text="row.details"></div></td>
                            <td class="sheet-num whitespace-nowrap"><span x-text="row.quantity"></span> <span x-text="row.unit"></span></td>
                            <td><input type="number" step="any" min="0" style="min-width:5.5rem" class="{{ $input }}" aria-label="Rate" :name="`items[${row.id}][rate]`" x-model="row.rate"></td>
                            <td><input type="number" step="any" min="0" max="100" style="min-width:4rem" class="{{ $input }}" aria-label="Discount percent" :name="`items[${row.id}][discount_percent]`" x-model="row.discount"></td>
                            <td><input type="number" step="any" min="0" max="100" style="min-width:4rem" class="{{ $input }}" aria-label="GST percent" :name="`items[${row.id}][tax_percent]`" x-model="row.tax"></td>
                            <td class="sheet-num whitespace-nowrap" x-text="money(line(row))"></td>
                        </tr>
                    </template>
                    <tr><td colspan="5">Other charges ₹</td><td><input type="number" step="0.01" min="0" name="other_charges" style="min-width:5.5rem" class="{{ $input }}" aria-label="Other charges" x-model="other"></td></tr>
                    <tr><td colspan="5" class="font-semibold">Grand total</td><td class="sheet-num whitespace-nowrap font-semibold" x-text="money(total)"></td></tr>
                </tbody>
            </table>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save rates</button>
            <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
