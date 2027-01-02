@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Verify Material Received</h1>
        <p class="text-gray-500 mt-1">
            Review received material quantity, condition and verification status.
        </p>
    </div>

    <a href="{{ route('material-verifications.index') }}"
       class="px-4 py-2 rounded shadow border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
        Back
    </a>
</div>

<div class="mb-6">

    <h2 class="sheet-title">Material Received Details</h2>

    <dl class="sheet-details">
        <dt>Project</dt>
        <dd>{{ $materialReceived->project?->project_name ?? '-' }}</dd>
        <dt>Block</dt>
        <dd>{{ $materialReceived->block?->name ?? '-' }}</dd>
        <dt>Floor</dt>
        <dd>{{ $materialReceived->floor?->name ?? '-' }}</dd>

        <dt>Unit</dt>
        <dd>{{ $materialReceived->projectUnit?->name ?? '-' }}</dd>
        <dt>Material</dt>
        <dd>{{ $materialReceived->material?->material_name ?? $materialReceived->material_name ?? '-' }}</dd>
        <dt>Category</dt>
        <dd>{{ $materialReceived->materialCategory?->category_name ?? '-' }}</dd>

        <dt>Received Date</dt>
        <dd>{{ formatDate($materialReceived->received_date) }}</dd>
        <dt>Received Qty</dt>
        <dd>{{ number_format($materialReceived->quantity_received, 2) }} {{ $materialReceived->unit }}</dd>
        <dt>Condition</dt>
        <dd>{{ $materialReceived->material_condition ?? '-' }}</dd>

        <dt>Vendor</dt>
        <dd>{{ $materialReceived->vendor_name ?? '-' }}</dd>
        <dt>Challan No</dt>
        <dd>{{ $materialReceived->challan_number ?? '-' }}</dd>
        <dt>Vehicle No</dt>
        <dd>{{ $materialReceived->vehicle_number ?? '-' }}</dd>
    </dl>

</div>

<div class="bg-white rounded shadow p-6">

    <h2 class="text-xl font-bold text-gray-700 mb-4">PMO Verification</h2>

    <form method="POST"
          action="{{ route('material-verifications.verify', $materialReceived) }}">

        @csrf

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">

            <div>
                <label class="block text-sm font-semibold mb-1">Verification Status</label>
                <select name="verification_status"
                        class="border p-2 rounded w-full"
                        required>
                    <option value="Verified">Verified</option>
                    <option value="Rejected">Rejected</option>
                    <option value="Hold">Hold</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">Accepted Quantity</label>
                <input type="number"
                       step="0.01"
                       name="accepted_quantity"
                       value="{{ old('accepted_quantity', $materialReceived->accepted_quantity ?? $materialReceived->quantity_received) }}"
                       class="border p-2 rounded w-full"
                       required>
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">Short Quantity</label>
                <input type="number"
                       step="0.01"
                       name="short_quantity"
                       value="{{ old('short_quantity', $materialReceived->short_quantity ?? 0) }}"
                       class="border p-2 rounded w-full">
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">Damaged Quantity</label>
                <input type="number"
                       step="0.01"
                       name="damaged_quantity"
                       value="{{ old('damaged_quantity', $materialReceived->damaged_quantity ?? 0) }}"
                       class="border p-2 rounded w-full">
            </div>

            <div>
                <label class="block text-sm font-semibold mb-1">Rejected Quantity</label>
                <input type="number"
                       step="0.01"
                       name="rejected_quantity"
                       value="{{ old('rejected_quantity', $materialReceived->rejected_quantity ?? 0) }}"
                       class="border p-2 rounded w-full">
            </div>

        </div>

        <div class="mb-6">
            <label class="block text-sm font-semibold mb-1">Verification Remarks</label>
            <textarea name="verification_remarks"
                      rows="4"
                      class="border p-2 rounded w-full">{{ old('verification_remarks') }}</textarea>
        </div>

        <button type="submit"
                class="px-6 py-2 rounded bg-brand text-white hover:bg-brand-hover">
            Save Verification
        </button>

    </form>

</div>

@endsection