@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Shift Details"
    subtitle="View shift timings, normal working hours, overnight behaviour, and record status."
>
    <x-slot:actions>

        @if(auth()->user()->hasPermission('labour_master_data.manage'))

            <x-rds.button
                href="{{ route('shifts.edit', $shift) }}"
                variant="primary"
            >
                Edit Shift
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('shifts.index') }}"
            variant="secondary"
        >
            Back to List
        </x-rds.button>

    </x-slot:actions>
</x-rds.page-header>

<x-rds.alert />

<div class="space-y-6">

    <x-rds.card flat>

        <dl class="sheet-details">

            <dt>Shift Code</dt>
            <dd>{{ $shift->code }}</dd>

            <dt>Shift Name</dt>
            <dd>{{ $shift->name }}</dd>

            <dt>Start Time</dt>
            <dd>
                {{ $shift->start_time
                ? \Carbon\Carbon::createFromFormat('H:i:s', $shift->start_time)->format('h:i A')
                : 'Not Defined' }}
            </dd>

            <dt>End Time</dt>
            <dd>
                {{ $shift->end_time
                ? \Carbon\Carbon::createFromFormat('H:i:s', $shift->end_time)->format('h:i A')
                : 'Not Defined' }}
            </dd>

            <dt>Normal Working Hours</dt>
            <dd>{{ number_format((float) $shift->normal_hours, 2) }} Hours</dd>

            <dt>OT Start Time</dt>
            <dd>{{ $shift->formatted_ot_start_time ?? 'Uses Shift End Time' }}</dd>

<dt>Check-In Grace</dt>
<dd>{{ $shift->grace_in_minutes }} Minutes</dd>

<dt>Check-Out Grace</dt>
<dd>{{ $shift->grace_out_minutes }} Minutes</dd>

            <dt>Crosses Midnight</dt>
            <dd>
                @if($shift->crosses_midnight)
                    <x-rds.badge variant="warning">
                        Yes — Ends Next Day
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        No — Same Day Shift
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Sort Order</dt>
            <dd>{{ $shift->sort_order }}</dd>

            <dt>Record Type</dt>
            <dd>
                @if($shift->is_system)
                    <x-rds.badge variant="warning">
                        System Record
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        Custom Record
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Status</dt>
            <dd>
                @if($shift->is_active)
                    <x-rds.badge variant="success">
                        Active
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="danger">
                        Inactive
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Remarks</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $shift->remarks ?: 'No remarks available.' }}</dd>

        </dl>

    </x-rds.card>

    @if(
        auth()->user()->hasPermission('labour_master_data.manage')
        && ! $shift->is_system
    )

        <x-rds.card>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Status Control
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Activate or deactivate this custom shift.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('shifts.toggle-status', $shift) }}"
                >
                    @csrf
                    @method('PATCH')

                    <x-rds.button
                        type="submit"
                        variant="{{ $shift->is_active ? 'danger' : 'success' }}"
                    >
                        {{ $shift->is_active
                            ? 'Deactivate Shift'
                            : 'Activate Shift' }}
                    </x-rds.button>
                </form>

            </div>

        </x-rds.card>

    @endif

</div>

@endsection