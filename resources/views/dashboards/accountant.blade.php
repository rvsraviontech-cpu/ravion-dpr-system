@extends('layouts.app')

@section('content')

<x-waiting-for-you />

<x-rds.page-header title="Accountant Dashboard" subtitle="Supplier bills, purchase orders and labour payments." />

<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <x-rds.stats-card
        title="Bills to verify"
        :value="$billsToVerify"
        description="Approved receipts not yet checked"
        :href="$canSee('material_received.view') ? route('material-received.index', ['status' => 'Approved', 'accountant_status' => 'Pending']) : null"
    />
    <x-rds.stats-card
        title="Purchase orders this month"
        :value="$ordersThisMonth"
        :href="$canSee('purchase_orders.view') ? route('purchase-orders.index') : null"
    />
    <x-rds.stats-card
        title="Labour registers awaiting payment"
        :value="$registersToPay"
        description="Approved, not marked as paid"
        :href="$canSee('weekly_labour_payments.view') ? route('weekly-labour-payments.index', ['status' => 'approved']) : null"
    />
</div>

<h2 class="mb-3 text-base font-semibold text-gray-900">Oldest bills to verify</h2>

<div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-xs text-gray-600">
            <tr>
                <th class="px-4 py-3 text-left font-semibold">Received</th>
                <th class="px-4 py-3 text-left font-semibold">Project</th>
                <th class="px-4 py-3 text-left font-semibold">Vendor</th>
                <th class="px-4 py-3 text-left font-semibold">Challan</th>
                <th class="px-4 py-3 text-left font-semibold">Bill</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($receipts as $receipt)
                <tr class="hover:bg-gray-50">
                    <td class="whitespace-nowrap px-4 py-3">{{ formatDate($receipt->received_date) }}</td>
                    <td class="px-4 py-3 font-semibold text-gray-900">
                        @if($canSee('material_received.view'))
                            <a href="{{ route('material-received.show', $receipt) }}" class="hover:text-accent">{{ $receipt->project?->project_name ?? '-' }}</a>
                        @else
                            {{ $receipt->project?->project_name ?? '-' }}
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $receipt->vendor?->vendor_name ?? $receipt->vendor_name ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $receipt->challan_number ?: '-' }}</td>
                    <td class="px-4 py-3">{{ $receipt->bill_number ?: '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No bills are waiting.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
