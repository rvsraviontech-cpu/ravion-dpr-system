@extends('layouts.app')

@section('content')
@php
    $receipt = $materialDispatchReceipt;
    $statusClass = match($receipt->status) {
        'Received' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'Cancelled' => 'bg-red-50 text-red-700 ring-red-200',
        default => 'bg-amber-50 text-amber-700 ring-amber-200',
    };
@endphp

<div class="mx-auto max-w-[1600px] px-4 py-5 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-900">Dispatch Receipt</h1>
                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset {{ $statusClass }}">
                    {{ $receipt->status }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                {{ $receipt->receipt_number }} · {{ $receipt->dispatch_number }} · {{ $receipt->project_name }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('incoming-materials.index') }}"
               class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                Incoming Materials
            </a>

            @if(auth()->user()->hasPermission('material_dispatches.view'))
            <a href="{{ route('material-dispatches.show', $receipt->materialDispatch) }}"
               class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                View Dispatch
            </a>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="mb-4 grid grid-cols-1 gap-4 xl:grid-cols-12">
        <div class="xl:col-span-8">
            <div class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                Receipt Information
            </div>

            <dl class="sheet-details">
                <dt>Receipt No.</dt>
                <dd>{{ $receipt->receipt_number }}</dd>
                <dt>Receipt Date</dt>
                <dd>{{ optional($receipt->receipt_date)->format('d M Y') }}</dd>
                <dt>Dispatch No.</dt>
                <dd>{{ $receipt->dispatch_number }}</dd>
                <dt>Project</dt>
                <dd>{{ $receipt->project_name }}</dd>
                <dt>Dispatch From</dt>
                <dd>{{ $receipt->dispatch_from ?: '—' }}</dd>
                <dt>Challan</dt>
                <dd>{{ $receipt->challan_number ?: '—' }}</dd>
                <dt>Vehicle</dt>
                <dd>{{ $receipt->vehicle_number ?: '—' }}</dd>
                <dt>Driver</dt>
                <dd>{{ $receipt->driver_name ?: '—' }}</dd>
            </dl>
        </div>

        <div class="xl:col-span-4">
            <div class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                Receipt Totals
            </div>

            <dl class="sheet-details">
                <dt>Received</dt>
                <dd>{{ number_format($receipt->total_received_quantity, 3) }}</dd>
                <dt>Accepted</dt>
                <dd class="text-emerald-800">{{ number_format($receipt->total_accepted_quantity, 3) }}</dd>
                <dt>Short</dt>
                <dd class="text-amber-800">{{ number_format($receipt->total_short_quantity, 3) }}</dd>
                <dt>Damaged / Rejected</dt>
                <dd class="text-red-800">{{ number_format($receipt->total_damaged_quantity + $receipt->total_rejected_quantity, 3) }}</dd>
            </dl>
        </div>
    </div>

    <div>
        <div class="sheet-title">
            <h2>Receipt Items</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="sheet">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Specification</th>
                        <th>Brand</th>
                        <th class="sheet-num">Sent</th>
                        <th class="sheet-num">Previously Received</th>
                        <th class="sheet-num">Receive Now</th>
                        <th class="sheet-num">Accepted</th>
                        <th class="sheet-num">Short</th>
                        <th class="sheet-num">Damaged</th>
                        <th class="sheet-num">Rejected</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($receipt->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                <div>{{ $item->product_name }}</div>
                                @if ($item->product_code)
                                    <div class="mt-0.5 text-xs text-slate-500">{{ $item->product_code }}</div>
                                @endif
                            </td>
                            <td>{{ $item->specification_text ?: '—' }}</td>
                            <td>{{ $item->brand_name ?: '—' }}</td>
                            <td class="sheet-num">
                                {{ number_format((float) $item->dispatched_quantity, 3) }}
                                <div class="text-[11px] font-normal text-slate-500">{{ $item->unit_code ?: $item->unit_name }}</div>
                            </td>
                            <td class="sheet-num">{{ number_format((float) $item->previously_received_quantity, 3) }}</td>
                            <td class="sheet-num">{{ number_format((float) $item->received_quantity, 3) }}</td>
                            <td class="sheet-num text-emerald-700">{{ number_format((float) $item->accepted_quantity, 3) }}</td>
                            <td class="sheet-num text-amber-700">{{ number_format((float) $item->short_quantity, 3) }}</td>
                            <td class="sheet-num text-red-700">{{ number_format((float) $item->damaged_quantity, 3) }}</td>
                            <td class="sheet-num text-red-700">{{ number_format((float) $item->rejected_quantity, 3) }}</td>
                            <td>{{ $item->remarks ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($receipt->receipt_remarks || $receipt->internal_remarks)
        <dl class="sheet-details mt-3">
            @if ($receipt->receipt_remarks)
                <dt>Receipt Remarks</dt>
                <dd class="whitespace-pre-line">{{ $receipt->receipt_remarks }}</dd>
            @endif

            @if ($receipt->internal_remarks)
                <dt>Internal Remarks</dt>
                <dd class="whitespace-pre-line">{{ $receipt->internal_remarks }}</dd>
            @endif
        </dl>
    @endif

    @if ($receipt->isDraft())
        <div class="ravion-save-bar sticky bottom-0 z-20 mt-5 rounded-xl border border-amber-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Receipt is still Draft</div>
                    <div class="text-xs text-slate-500">
                        Confirming will post these quantities to the source dispatch. Accepted quantity becomes stock-eligible.
                    </div>
                </div>

                @if(auth()->user()->hasPermission('incoming_materials.confirm'))
                <form method="POST"
                      action="{{ route('dispatch-receipts.confirm', $receipt) }}"
                      onsubmit="return confirm('Confirm this material receipt? The quantities will be posted to the dispatch.');">
                    @csrf
                    @method('PATCH')

                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                        Confirm Receipt
                    </button>
                </form>
                @endif
            </div>
        </div>
    @else
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
            <div class="text-sm font-semibold text-emerald-800">Receipt confirmed</div>
            <div class="mt-0.5 text-xs text-emerald-700">
                Confirmed by {{ $receipt->receivedBy?->name ?: 'System User' }}
                @if ($receipt->received_at)
                    on {{ $receipt->received_at->format('d M Y, h:i A') }}
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
