@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-[1500px] px-4 py-5 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-900">{{ $purchaseOrder->po_number }}</h1>

                <span class="rounded-full px-2.5 py-1 text-xs font-medium
                    @if($purchaseOrder->status === \App\Models\PurchaseOrder::STATUS_DRAFT)
                        bg-amber-100 text-amber-700
                    @elseif(in_array($purchaseOrder->status, [
                        \App\Models\PurchaseOrder::STATUS_ISSUED,
                        \App\Models\PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                        \App\Models\PurchaseOrder::STATUS_RECEIVED,
                        \App\Models\PurchaseOrder::STATUS_CLOSED,
                    ], true))
                        bg-green-100 text-green-700
                    @elseif($purchaseOrder->status === \App\Models\PurchaseOrder::STATUS_CANCELLED)
                        bg-red-100 text-red-700
                    @else
                        bg-gray-100 text-gray-700
                    @endif
                ">
                    {{ $purchaseOrder->status }}
                </span>
            </div>
            <p class="mt-1 text-sm text-gray-500">Purchase Order</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('purchase-orders.index') }}"
               class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Back
            </a>

            @if ($purchaseOrder->ratesCanChange() && ! \App\Support\ProjectAccess::isLimitedToAssignedProjects() && (auth()->user()->hasPermission('purchase_orders.edit') || auth()->user()->hasPermission('accounts.manage')))
                <a href="{{ route('purchase-orders.edit', $purchaseOrder) }}" class="btn btn-secondary">{{ (float) $purchaseOrder->grand_total > 0 ? 'Change Rates' : 'Enter Rates' }}</a>
            @endif

            @if ($purchaseOrder->status === \App\Models\PurchaseOrder::STATUS_DRAFT && auth()->user()->hasPermission('purchase_orders.place_order'))
                <form method="POST"
                      action="{{ route('purchase-orders.place-order', $purchaseOrder) }}"
                      onsubmit="return confirm('Place {{ $purchaseOrder->po_number }} with the vendor? Once placed, this PO will be treated as ordered.');">
                    @csrf
                    <button type="submit"
                            class="rounded-lg px-4 py-2 text-sm font-medium bg-brand text-white hover:bg-brand-hover">
                        Place Order
                    </button>
                </form>
            @endif

            @if (in_array($purchaseOrder->status, [\App\Models\PurchaseOrder::STATUS_ISSUED, \App\Models\PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true) && auth()->user()->hasPermission('material_received.create'))
                <a href="{{ route('material-received.create', ['purchase_order_id' => $purchaseOrder->id]) }}" class="btn btn-primary">Receive Material</a>
            @endif

            @if (in_array($purchaseOrder->status, [
                \App\Models\PurchaseOrder::STATUS_ISSUED,
                \App\Models\PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                \App\Models\PurchaseOrder::STATUS_RECEIVED,
                \App\Models\PurchaseOrder::STATUS_CLOSED,
            ], true))
                <a href="{{ route('purchase-orders.pdf', $purchaseOrder) }}"
                   class="rounded-lg border border-[#10212F] bg-white px-4 py-2 text-sm font-medium text-[#10212F] hover:bg-gray-50">
                    Download Vendor PDF
                </a>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
    @endif

    @if ($purchaseOrder->status === \App\Models\PurchaseOrder::STATUS_CANCELLED)
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
            Cancelled by {{ $purchaseOrder->canceller?->name ?? '-' }} on {{ $purchaseOrder->cancelled_at?->format('d M Y, h:i A') ?? '-' }}.
            {{ $purchaseOrder->cancellation_reason }}
        </div>
    @endif

    <dl class="sheet-details">
        <dt>Project</dt>
        <dd>{{ $purchaseOrder->project_name }}</dd>
        <dt>PO Date</dt>
        <dd>{{ optional($purchaseOrder->po_date)->format('d M Y') }}</dd>

        <dt>Vendor</dt>
        <dd><div>{{ $purchaseOrder->vendor_name }}</div> <div class="text-gray-500">{{ $purchaseOrder->vendor_gst_number ?: 'GST not recorded' }}</div></dd>

            @if ($purchaseOrder->vendor_reference)
        <dt>Vendor Reference</dt>
        <dd>{{ $purchaseOrder->vendor_reference }}</dd>
            @endif

        <dt>Grand Total</dt>
        <dd>₹ {{ number_format((float) $purchaseOrder->grand_total, 2) }}</dd>
        <dt>Expected Delivery</dt>
        <dd>
            {{ $purchaseOrder->expected_delivery_date
            ? $purchaseOrder->expected_delivery_date->format('d M Y')
            : '-' }}
        </dd>
    </dl>

    <div class="mt-4">
        <div class="sheet-title">
            <h2>Ordered Items</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="sheet">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Specification / Size</th>
                        <th>Brand</th>
                        <th class="sheet-num">Qty</th>
                        <th>Unit</th>
                        <th class="sheet-num">Rate</th>
                        <th class="sheet-num">Tax</th>
                        <th class="sheet-num">Amount</th>
                        <th>Remarks</th>
                        <th>MR</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($purchaseOrder->items as $index => $item)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $item->product_name }}</td>
                            <td>{{ $item->specification_text ?: '-' }}</td>
                            <td>{{ $item->brand_name ?: '-' }}</td>
                            <td class="sheet-num">
                                {{ rtrim(rtrim(number_format((float) $item->ordered_quantity, 3, '.', ''), '0'), '.') }}
                            </td>
                            <td>{{ $item->unit_code ?: $item->unit_name ?: '-' }}</td>
                            <td class="sheet-num">₹ {{ number_format((float) $item->rate, 2) }}</td>
                            <td class="sheet-num">
                                {{ rtrim(rtrim(number_format((float) $item->tax_percent, 2, '.', ''), '0'), '.') }}%
                            </td>
                            <td class="sheet-num">₹ {{ number_format((float) $item->line_amount, 2) }}</td>
                            <td class="max-w-xs">{{ $item->remarks ?: '-' }}</td>
                            <td>
                                @foreach ($item->allocations as $allocation)
                                    MR-{{ str_pad(
                                        $allocation->materialRequirementItem->material_requirement_id,
                                        4,
                                        '0',
                                        STR_PAD_LEFT
                                    ) }}
                                    @if (!$loop->last), @endif
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <table class="sheet ml-auto mt-3 max-w-xs">
            <tbody>
                <tr>
                    <td>Subtotal</td>
                    <td class="sheet-num">₹ {{ number_format((float) $purchaseOrder->subtotal, 2) }}</td>
                </tr>
                <tr>
                    <td>Discount</td>
                    <td class="sheet-num">₹ {{ number_format((float) $purchaseOrder->discount_amount, 2) }}</td>
                </tr>
                <tr>
                    <td>Tax</td>
                    <td class="sheet-num">₹ {{ number_format((float) $purchaseOrder->tax_amount, 2) }}</td>
                </tr>
                <tr>
                    <td>Other Charges</td>
                    <td class="sheet-num">₹ {{ number_format((float) $purchaseOrder->other_charges, 2) }}</td>
                </tr>
                <tr>
                    <td class="font-semibold">Grand Total</td>
                    <td class="sheet-num font-semibold">₹ {{ number_format((float) $purchaseOrder->grand_total, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if (
        $purchaseOrder->delivery_address
        || $purchaseOrder->payment_terms
        || $purchaseOrder->delivery_terms
        || $purchaseOrder->freight_terms
        || $purchaseOrder->vendor_notes
        || $purchaseOrder->terms_conditions
    )
        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div>
                <h2 class="sheet-title">Delivery & Commercial Terms</h2>

                <dl class="sheet-details mt-3">
                    @if ($purchaseOrder->delivery_address)
                        <dt>Delivery Address</dt>
                        <dd>{{ $purchaseOrder->delivery_address }}</dd>
                    @endif

                    @if ($purchaseOrder->payment_terms)
                        <dt>Payment Terms</dt>
                        <dd>{{ $purchaseOrder->payment_terms }}</dd>
                    @endif

                    @if ($purchaseOrder->delivery_terms)
                        <dt>Delivery Terms</dt>
                        <dd>{{ $purchaseOrder->delivery_terms }}</dd>
                    @endif

                    @if ($purchaseOrder->freight_terms)
                        <dt>Freight / Transport</dt>
                        <dd>{{ $purchaseOrder->freight_terms }}</dd>
                    @endif
                </dl>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="text-sm font-semibold text-gray-900">Vendor Notes / Terms</h2>

                @if ($purchaseOrder->vendor_notes)
                    <div class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $purchaseOrder->vendor_notes }}</div>
                @endif

                @if ($purchaseOrder->terms_conditions)
                    <div class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $purchaseOrder->terms_conditions }}</div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
