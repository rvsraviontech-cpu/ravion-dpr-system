@extends('layouts.app')

@section('content')

<div class="max-w-5xl mx-auto">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">

        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                {{ $machineryTool->machine_name }}
            </h1>

            <p class="text-sm text-gray-500 mt-1">
                Machinery & Equipment Master
            </p>
        </div>

        <div class="flex gap-2">

            <a
                href="{{ route('machinery-tools.index') }}"
                class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-700"
            >
                Back
            </a>

            <a
                href="{{ route('machinery-tools.edit', $machineryTool) }}"
                class="px-4 py-2 rounded-lg text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
            >
                Edit
            </a>

        </div>

    </div>

    <div>

        <dl class="sheet-details">

            @foreach([
                'Code' => $machineryTool->code,
                'Category' => $machineryTool->category,
                'Unit' => $machineryTool->unit,
                'Tracking Mode' => ucfirst($machineryTool->tracking_mode),
                'Meter Type' => ucwords(str_replace('_', ' ', $machineryTool->meter_type)),
                'Fuel / Power' => ucfirst($machineryTool->fuel_type),
            ] as $label => $value)

                <dt>{{ $label }}</dt>
                <dd>{{ $value ?: '—' }}</dd>

            @endforeach

        </dl>

        <div class="mt-5">

            <h2 class="sheet-title">
                Operational Behaviour
            </h2>

            <dl class="sheet-details">

                @foreach([
                    'Operator Required' => $machineryTool->requires_operator,
                    'Meter Required' => $machineryTool->requires_meter_reading,
                    'Fuel Tracking' => $machineryTool->requires_fuel_tracking,
                    'Active' => $machineryTool->is_active,
                ] as $label => $enabled)

                    <dt>{{ $label }}</dt>
                    <dd class="{{ $enabled ? 'text-green-700' : 'text-gray-500' }}">{{ $enabled ? 'Yes' : 'No' }}</dd>

                @endforeach

            </dl>

        </div>

        @if($machineryTool->description)
            <div class="border-t border-gray-200 p-6">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-400">
                    Description
                </div>

                <div class="mt-2 text-sm text-gray-700 whitespace-pre-line">
                    {{ $machineryTool->description }}
                </div>
            </div>
        @endif

    </div>

</div>

@endsection