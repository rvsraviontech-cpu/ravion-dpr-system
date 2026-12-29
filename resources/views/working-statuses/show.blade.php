@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Working Status Details"
    subtitle="View working condition behaviour, idle classification, and record status."
>
    <x-slot:actions>

        @if(
            auth()->user()->hasPermission('labour_master_data.manage')
            && ! $workingStatus->is_system
        )
            <x-rds.button
                href="{{ route('working-statuses.edit', $workingStatus) }}"
                variant="primary"
            >
                Edit Working Status
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('working-statuses.index') }}"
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

            <dt>Working Status Code</dt>
            <dd>{{ $workingStatus->code }}</dd>

            <dt>Working Status Name</dt>
            <dd>{{ $workingStatus->name }}</dd>

            <dt>Sort Order</dt>
            <dd>{{ $workingStatus->sort_order }}</dd>

            <dt>Counts as Idle</dt>
            <dd>
                @if($workingStatus->counts_as_idle)
                    <x-rds.badge variant="warning">
                        Yes
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        No
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Reason Required</dt>
            <dd>
                @if($workingStatus->requires_reason)
                    <x-rds.badge variant="warning">
                        Required
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        Not Required
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Record Type</dt>
            <dd>
                @if($workingStatus->is_system)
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
                @if($workingStatus->is_active)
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
            <dd class="sheet-wide whitespace-pre-line">{{ $workingStatus->remarks ?: 'No remarks available.' }}</dd>

        </dl>

    </x-rds.card>

    @if(
        auth()->user()->hasPermission('labour_master_data.manage')
        && ! $workingStatus->is_system
    )

        <x-rds.card>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Status Control
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Activate or deactivate this custom working status.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('working-statuses.toggle-status', $workingStatus) }}"
                >
                    @csrf
                    @method('PATCH')

                    <x-rds.button
                        type="submit"
                        variant="{{ $workingStatus->is_active ? 'danger' : 'success' }}"
                    >
                        {{ $workingStatus->is_active
                            ? 'Deactivate Working Status'
                            : 'Activate Working Status' }}
                    </x-rds.button>
                </form>

            </div>

        </x-rds.card>

    @endif

</div>

@endsection