@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Manpower Source Details"
    subtitle="View labour source classification, contractor dependency, and record status."
>
    <x-slot:actions>

        @if(
    auth()->user()->hasPermission('labour_master_data.manage')
    && ! $manpowerSource->is_system
)
            <x-rds.button
                href="{{ route('manpower-sources.edit', $manpowerSource) }}"
                variant="primary"
            >
                Edit Manpower Source
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('manpower-sources.index') }}"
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

            <dt>Source Code</dt>
            <dd>{{ $manpowerSource->code }}</dd>

            <dt>Source Name</dt>
            <dd>{{ $manpowerSource->name }}</dd>

            <dt>Contractor Requirement</dt>
            <dd>
                @if($manpowerSource->requires_contractor)
                    <x-rds.badge variant="warning">
                        Contractor Required
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        Contractor Not Required
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Sort Order</dt>
            <dd>{{ $manpowerSource->sort_order }}</dd>

            <dt>Record Type</dt>
            <dd>
                @if($manpowerSource->is_system)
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
                @if($manpowerSource->is_active)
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
            <dd class="sheet-wide whitespace-pre-line">{{ $manpowerSource->remarks ?: 'No remarks available.' }}</dd>

        </dl>

    </x-rds.card>

    @if(auth()->user()->hasPermission('labour_master_data.manage'))

        <x-rds.card>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Status Control
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Activate or deactivate custom manpower source records.
                    </p>
                </div>

                @if(
                    $manpowerSource->canBeDeactivated()
                    || ! $manpowerSource->is_active
                )

                    <form
                        method="POST"
                        action="{{ route('manpower-sources.toggle-status', $manpowerSource) }}"
                    >
                        @csrf
                        @method('PATCH')

                        <x-rds.button
                            type="submit"
                            variant="{{ $manpowerSource->is_active ? 'danger' : 'success' }}"
                        >
                            {{ $manpowerSource->is_active
                                ? 'Deactivate Manpower Source'
                                : 'Activate Manpower Source' }}
                        </x-rds.button>
                    </form>

                @else

                    <x-rds.badge variant="warning">
                        Protected System Record
                    </x-rds.badge>

                @endif

            </div>

        </x-rds.card>

    @endif

</div>

@endsection