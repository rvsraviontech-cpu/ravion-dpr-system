@extends('layouts.app')

@section('content')
@php
    $statusClass = match($materialDispatch->status) {
        'Draft' => 'bg-gray-100 text-gray-700',
        'Dispatched' => 'bg-blue-100 text-blue-700',
        'Partially Received' => 'bg-amber-100 text-amber-700',
        'Received' => 'bg-emerald-100 text-emerald-700',
        'Closed' => 'bg-slate-200 text-slate-700',
        'Cancelled' => 'bg-red-100 text-red-700',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<div class="mx-auto max-w-[1600px] px-4 py-5 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-gray-900">{{ $materialDispatch->dispatch_number }}</h1>
                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                    {{ $materialDispatch->status }}
                </span>
            </div>
            <p class="mt-1 text-sm text-gray-500">{{ $materialDispatch->source_label }} to {{ $materialDispatch->project_name }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('material-dispatches.index') }}"
               class="rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                Back
            </a>

            @if($materialDispatch->status === 'Draft')
                @if(auth()->user()->hasPermission('material_dispatches.edit'))
                <a href="{{ route('material-dispatches.edit', $materialDispatch) }}"
                   class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-700 hover:bg-amber-100">
                    Edit Draft
                </a>
                @endif

                @if(auth()->user()->hasPermission('material_dispatches.dispatch'))
                <form method="POST"
                      action="{{ route('material-dispatches.dispatch', $materialDispatch) }}"
                      onsubmit="return confirm('Mark these materials as dispatched to site?');">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                            class="rounded-lg px-5 py-2.5 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                        Dispatch Materials
                    </button>
                </form>
                @endif
            @endif

            @if(in_array($materialDispatch->status, \App\Models\MaterialDispatch::RECEIVABLE_STATUSES, true) && auth()->user()->hasPermission('material_received.create'))
                <a href="{{ route('material-received.create', ['material_dispatch_id' => $materialDispatch->id]) }}" class="btn btn-primary">Receive at site</a>
            @endif

            @if($materialDispatch->status === 'Dispatched' && $materialDispatch->receipts->isEmpty() && auth()->user()->hasPermission('material_dispatches.dispatch'))
                <form method="POST" action="{{ route('material-dispatches.recall', $materialDispatch) }}"
                      onsubmit="return confirm('Take this dispatch back to Draft? Use this only if the material did not leave.');">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-danger">Take back</button>
                </form>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="mb-5 grid grid-cols-1 gap-4 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <h2 class="sheet-title">Dispatch Information</h2>

            <dl class="sheet-details">
                <dt>Project</dt>
                <dd>{{ $materialDispatch->project_name }}</dd>

                <dt>Dispatch Date</dt>
                <dd>{{ $materialDispatch->dispatch_date?->format('d M Y') }}</dd>

                <dt>Dispatch From</dt>
                <dd>{{ $materialDispatch->dispatch_from }}</dd>

                <dt>Expected Delivery</dt>
                <dd>{{ $materialDispatch->expected_delivery_date?->format('d M Y') ?: '-' }}</dd>

                <dt>Delivery Address</dt>
                <dd class="sheet-wide whitespace-pre-line">{{ $materialDispatch->delivery_address ?: '-' }}</dd>
            </dl>
        </div>

        <div>
            <h2 class="sheet-title">Dispatch Summary</h2>

            <dl class="sheet-details">
                <dt>Items</dt>
                <dd>{{ $materialDispatch->items->count() }}</dd>

                <dt>Dispatched Qty</dt>
                <dd class="text-blue-700">{{ formatQuantity($materialDispatch->total_dispatched_quantity) }}</dd>

                <dt>Accepted Qty</dt>
                <dd class="text-emerald-700">{{ formatQuantity($materialDispatch->total_accepted_quantity) }}</dd>

                @if($materialDispatch->receipts->isNotEmpty())
                    <dt>Receipts</dt>
                    <dd>
                        @foreach($materialDispatch->receipts as $receipt)
                            <a href="{{ route('material-received.show', $receipt) }}" class="font-semibold text-accent hover:underline">{{ $receipt->receipt_number }}</a> ({{ $receipt->status }})@if(! $loop->last), @endif
                        @endforeach
                    </dd>
                @endif

                @if($materialDispatch->dispatched_at)
                    <dt>Dispatched At</dt>
                    <dd>{{ $materialDispatch->dispatched_at->format('d M Y, h:i A') }}</dd>
                @endif
            </dl>
        </div>
    </div>

    <div class="mb-5">
        <div class="sheet-title">
            <h2>Material List</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="sheet">
                <thead>
                    <tr>
                        <th class="sheet-mid">#</th>
                        <th>Product</th>
                        <th>Specification</th>
                        <th>Brand</th>
                        <th class="sheet-num">Dispatched</th>
                        <th class="sheet-num">Received</th>
                        <th class="sheet-num">Damaged / Rejected</th>
                        <th class="sheet-num">Short</th>
                        <th>Unit</th>
                        <th>For</th>
                        <th>Remarks</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($materialDispatch->items as $item)
                        @php
                            $allocation = $item->allocations->first();
                            $requirementId = $allocation?->materialRequirementItem?->material_requirement_id;
                        @endphp

                        <tr>
                            <td class="sheet-mid">{{ $loop->iteration }}</td>

                            <td>
                                <div>{{ $item->product_name }}</div>
                                @if($item->product_code)
                                    <div class="mt-0.5 text-xs text-gray-400">{{ $item->product_code }}</div>
                                @endif
                            </td>

                            <td>{{ collect([$item->materialVariant?->variant_name, $item->specification_text])->filter()->unique()->implode(' · ') ?: '-' }}</td>
                            <td>{{ $item->brand_name ?: '-' }}</td>

                            <td class="sheet-num text-blue-700">
                                {{ formatQuantity($item->dispatched_quantity) }}
                            </td>

                            <td class="sheet-num">{{ formatQuantity($item->received_quantity) }}</td>
                            <td class="sheet-num">{{ formatQuantity((float) $item->damaged_quantity + (float) $item->rejected_quantity) }}</td>
                            <td class="sheet-num">{{ formatQuantity($item->short_quantity) }}</td>

                            <td>{{ $item->unit_name }}</td>

                            <td>
                                @if($requirementId)
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                        MR-{{ str_pad((string) $requirementId, 4, '0', STR_PAD_LEFT) }}
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                        No requirement
                                    </span>
                                @endif
                            </td>

                            <td>{{ $item->remarks ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div>
            <h2 class="sheet-title">Transport / Challan</h2>

            <dl class="sheet-details">
                @foreach([
                    'Transport Mode' => $materialDispatch->transport_mode,
                    'Vehicle Number' => $materialDispatch->vehicle_number,
                    'Driver Name' => $materialDispatch->driver_name,
                    'Driver Mobile' => $materialDispatch->driver_mobile,
                    'Transporter' => $materialDispatch->transporter_name,
                    'Challan Number' => $materialDispatch->challan_number,
                    'Reference Number' => $materialDispatch->reference_number,
                ] as $label => $value)
                    <dt>{{ $label }}</dt>
                    <dd>{{ $value ?: '-' }}</dd>
                @endforeach
            </dl>
        </div>

        <div>
            <h2 class="sheet-title">Notes</h2>

            <dl class="sheet-details">
                <dt>Dispatch Notes</dt>
                <dd class="whitespace-pre-line">{{ $materialDispatch->dispatch_notes ?: '-' }}</dd>

                <dt>Internal Remarks</dt>
                <dd class="whitespace-pre-line">{{ $materialDispatch->internal_remarks ?: '-' }}</dd>
            </dl>
        </div>
    </div>
</div>
@endsection
