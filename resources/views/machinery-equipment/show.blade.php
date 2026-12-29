@extends('layouts.app')

@section('content')

<div class="max-w-7xl mx-auto space-y-5">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                {{ $machineryEquipment->equipment_code }}
            </h1>

            <p class="text-sm text-gray-500 mt-1">
                {{ $machineryEquipment->display_name }}
            </p>
        </div>

        <div class="flex gap-2">
            <a
                href="{{ route('machinery-equipment.index') }}"
                class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50"
            >
                Back
            </a>

            <a
                href="{{ route('machinery-equipment.edit', $machineryEquipment) }}"
                class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
            >
                Edit Equipment
            </a>
        </div>

    </div>

    <dl class="sheet-details">

        <dt>Equipment Type</dt>
        <dd>{{ $machineryEquipment->machineryTool?->machine_name ?? '—' }}</dd>

        <dt>Ownership</dt>
        <dd>{{ $machineryEquipment->ownership_label }}</dd>

        <dt>Current Project</dt>
        <dd>{{ $machineryEquipment->currentProject?->project_name ?? 'Not Allocated' }}</dd>

        <dt>Status</dt>
        <dd>
            <span
                @class([
                    'inline-flex rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-green-100 text-green-700' => in_array($machineryEquipment->status, ['available', 'working']),
                    'bg-blue-100 text-blue-700' => $machineryEquipment->status === 'allocated',
                    'bg-yellow-100 text-yellow-700' => in_array($machineryEquipment->status, ['idle', 'maintenance']),
                    'bg-red-100 text-red-700' => $machineryEquipment->status === 'breakdown',
                    'bg-gray-100 text-gray-600' => in_array($machineryEquipment->status, ['returned', 'inactive']),
                ])
            >
                {{ $machineryEquipment->status_label }}
            </span>
        </dd>

    </dl>

    <div>

        <h2 class="sheet-title">
            Equipment Details
        </h2>

        <dl class="sheet-details">

            <dt>Equipment Code</dt>
            <dd>{{ $machineryEquipment->equipment_code }}</dd>

            <dt>Asset Number</dt>
            <dd>{{ $machineryEquipment->asset_number ?: '—' }}</dd>

            <dt>Tracking</dt>
            <dd>{{ $machineryEquipment->tracking_mode === 'pooled' ? 'Pooled' : 'Individual' }}</dd>

            <dt>Quantity</dt>
            <dd>
                {{ rtrim(rtrim(number_format((float) $machineryEquipment->quantity, 3), '0'), '.') }}
                {{ $machineryEquipment->unit }}
            </dd>

            <dt>Make</dt>
            <dd>{{ $machineryEquipment->make ?: '—' }}</dd>

            <dt>Model</dt>
            <dd>{{ $machineryEquipment->model ?: '—' }}</dd>

            <dt>Serial Number</dt>
            <dd>{{ $machineryEquipment->serial_number ?: '—' }}</dd>

            <dt>Registration Number</dt>
            <dd>{{ $machineryEquipment->registration_number ?: '—' }}</dd>

            <dt>Manufacture Year</dt>
            <dd>{{ $machineryEquipment->manufacture_year ?: '—' }}</dd>

            <dt>Capacity</dt>
            <dd>
                @if($machineryEquipment->capacity)
                    {{ rtrim(rtrim(number_format((float) $machineryEquipment->capacity, 3), '0'), '.') }}
                    {{ $machineryEquipment->capacity_unit }}
                @else
                    —
                @endif
            </dd>

            <dt>Meter Type</dt>
            <dd>{{ ucwords(str_replace('_', ' ', $machineryEquipment->meter_type)) }}</dd>

            <dt>Current Meter</dt>
            <dd>{{ $machineryEquipment->current_meter_reading ?? '—' }}</dd>

            <dt>Fuel / Power</dt>
            <dd>{{ ucfirst($machineryEquipment->fuel_type) }}</dd>

            <dt>Commissioned</dt>
            <dd>{{ $machineryEquipment->commissioned_date?->format('d M Y') ?? '—' }}</dd>

        </dl>

    </div>

    @if($machineryEquipment->isRented() || $machineryEquipment->isContractorProvided())

        <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-6">

            <h2 class="text-lg font-bold text-gray-900 mb-4">
                Equipment Source
            </h2>

            @if($machineryEquipment->isRented())
                <div class="text-sm text-gray-700">
                    <span class="font-semibold">Vendor:</span>
                    {{ $machineryEquipment->vendor?->vendor_name ?? '—' }}
                </div>
            @else
                <div class="text-sm text-gray-700">
                    <span class="font-semibold">Contractor:</span>
                    {{ $machineryEquipment->contractor?->contractor_name ?? '—' }}
                </div>
            @endif

        </div>

    @endif

    @if($machineryEquipment->remarks)

        <dl class="sheet-details">
            <dt>Remarks</dt>
            <dd class="whitespace-pre-line">{{ $machineryEquipment->remarks }}</dd>
        </dl>

    @endif

</div>

@endsection