<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Purchase Order {{ $purchaseOrder->po_number }}</title>
<style>
        @include('pdf.sheet-styles')
        .cancelled { color: #9b1c1c; font-size: 12pt; font-weight: bold; text-align: right; }
    </style>
</head>
<body>
@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    $spec = function ($item) {
        $parts = array_filter([
            trim((string) ($item->materialVariant?->variant_name ?? '')),
            trim((string) ($item->materialVariant?->size_dimension ?? '')),
            trim((string) ($item->specification_text ?? '')),
        ], fn ($v) => $v !== '');
        return collect($parts)->unique()->implode(', ') ?: '-';
    };
    // Optional contact fields will be populated by the PO form/controller once enabled.
    $siteContactName = trim((string) ($purchaseOrder->delivery_contact_name ?? ''));
    $siteContactPhone = trim((string) ($purchaseOrder->delivery_contact_phone ?? ''));
@endphp
<div class="footer">{{ $purchaseOrder->po_number }} | System-generated purchase order | Ravion ERP<span class="page"></span></div>

@include('pdf.header', ['title' => 'Purchase Order', 'number' => $purchaseOrder->po_number])
@if($purchaseOrder->status === \App\Models\PurchaseOrder::STATUS_CANCELLED)<div class="cancelled">CANCELLED</div>@endif

<table class="details">
    <tr>
        <td class="label" style="width:15%">Vendor</td>
        <td class="strong" style="width:35%">{{ $purchaseOrder->vendor_name }}</td>
        <td class="label" style="width:15%">Project site</td>
        <td class="strong" style="width:35%">{{ $purchaseOrder->project_name }}</td>
    </tr>
    <tr>
        <td class="label">Address</td>
        <td>{{ $purchaseOrder->vendor_address ?: '-' }}</td>
        <td class="label">Deliver to</td>
        <td>{{ $purchaseOrder->delivery_address ?: '-' }}</td>
    </tr>
    <tr>
        <td class="label">GSTIN</td>
        <td>{{ $purchaseOrder->vendor_gst_number ?: '-' }}</td>
        <td class="label">PO date</td>
        <td>{{ $purchaseOrder->po_date?->format('d M Y') ?? '-' }}</td>
    </tr>
    <tr>
        <td class="label">Contact</td>
        <td>{{ collect([$purchaseOrder->vendor_contact_person, $purchaseOrder->vendor_mobile, $purchaseOrder->vendor_email])->filter()->implode(', ') ?: '-' }}</td>
        <td class="label">Expected delivery</td>
        <td class="strong">{{ $purchaseOrder->expected_delivery_date?->format('d M Y') ?? '-' }}</td>
    </tr>
    @if($purchaseOrder->vendor_reference || $siteContactName || $siteContactPhone)
        <tr>
            <td class="label">Vendor reference</td>
            <td>{{ $purchaseOrder->vendor_reference ?: '-' }}</td>
            <td class="label">Site contact</td>
            <td>{{ collect([$siteContactName, $siteContactPhone])->filter()->implode(', ') ?: '-' }}</td>
        </tr>
    @endif
</table>

@php $hasRemarks = $purchaseOrder->items->contains(fn ($item) => trim((string) $item->remarks) !== ''); @endphp
<table class="sheet">
    <thead>
        <tr>
            <th class="mid" style="width:5%">#</th>
            <th>Material</th>
            <th>Specification</th>
            <th style="width:14%">Brand</th>
            <th class="mid" style="width:8%">Unit</th>
            <th class="num" style="width:10%">Quantity</th>
            @if($hasRemarks)<th>Remarks</th>@endif
        </tr>
    </thead>
    <tbody>
        @foreach($purchaseOrder->items as $item)
            <tr class="{{ $loop->even ? 'even' : '' }}">
                <td class="mid">{{ $loop->iteration }}</td>
                <td>{{ $item->product_name }}@if($item->product_code) <span class="sub">({{ $item->product_code }})</span>@endif</td>
                <td>{{ $spec($item) }}</td>
                <td>{{ $item->brand_name ?: '-' }}</td>
                <td class="mid">{{ $item->unit_code ?: ($item->unit_name ?: '-') }}</td>
                <td class="num strong">{{ $qty($item->ordered_quantity) }}</td>
                @if($hasRemarks)<td>{{ $item->remarks }}</td>@endif
            </tr>
        @endforeach
    </tbody>
</table>

@php
    $terms = collect([
        'Delivery' => $purchaseOrder->delivery_terms,
        'Freight' => $purchaseOrder->freight_terms,
        'Notes to vendor' => $purchaseOrder->vendor_notes,
        'Terms' => $purchaseOrder->terms_conditions,
    ])->filter();
@endphp
@if($terms->isNotEmpty())
    <h2>Delivery and terms</h2>
    <table class="details">
        @foreach($terms as $label => $text)
            <tr>
                <td class="label" style="width:15%">{{ $label }}</td>
                <td style="width:85%">{!! nl2br(e($text)) !!}</td>
            </tr>
        @endforeach
    </table>
@endif

<p class="note">Please quote this PO number on delivery challans and dispatch communications.
Issued electronically by Ravion Procurement Team. No physical signature required.</p>
</body></html>
