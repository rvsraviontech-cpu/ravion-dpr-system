@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Gender Details"
    subtitle="View gender classification details and record status."
>
    <x-slot:actions>

        @if(auth()->user()->hasPermission('labour_master_data.manage'))
            <x-rds.button
                href="{{ route('genders.edit', $gender) }}"
                variant="primary"
            >
                Edit Gender
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('genders.index') }}"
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

            <dt>Gender Code</dt>
            <dd>{{ $gender->code }}</dd>

            <dt>Gender Name</dt>
            <dd>{{ $gender->name }}</dd>

            <dt>Sort Order</dt>
            <dd>{{ $gender->sort_order }}</dd>

            <dt>Record Type</dt>
            <dd>
                @if($gender->is_system)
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
                @if($gender->is_active)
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
            <dd class="sheet-wide whitespace-pre-line">{{ $gender->remarks ?: 'No remarks available.' }}</dd>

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
                        Activate or deactivate custom gender records.
                    </p>
                </div>

                @if($gender->canBeDeactivated() || ! $gender->is_active)

                    <form
                        method="POST"
                        action="{{ route('genders.toggle-status', $gender) }}"
                    >
                        @csrf
                        @method('PATCH')

                        <x-rds.button
                            type="submit"
                            variant="{{ $gender->is_active ? 'danger' : 'success' }}"
                        >
                            {{ $gender->is_active ? 'Deactivate Gender' : 'Activate Gender' }}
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