@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Skill Category Details"
    subtitle="View skill classification details and record status."
>
    <x-slot:actions>

        @if(
            auth()->user()->hasPermission('labour_master_data.manage')
            && ! $skillCategory->is_system
        )
            <x-rds.button
                href="{{ route('skill-categories.edit', $skillCategory) }}"
                variant="primary"
            >
                Edit Skill Category
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('skill-categories.index') }}"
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

            <dt>Skill Code</dt>
            <dd>{{ $skillCategory->code }}</dd>

            <dt>Skill Category</dt>
            <dd>{{ $skillCategory->name }}</dd>

            <dt>Sort Order</dt>
            <dd>{{ $skillCategory->sort_order }}</dd>

            <dt>Record Type</dt>
            <dd>
                @if($skillCategory->is_system)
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
                @if($skillCategory->is_active)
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
            <dd class="sheet-wide whitespace-pre-line">{{ $skillCategory->remarks ?: 'No remarks available.' }}</dd>

        </dl>

    </x-rds.card>

    @if(
        auth()->user()->hasPermission('labour_master_data.manage')
        && ! $skillCategory->is_system
    )

        <x-rds.card>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Status Control
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Activate or deactivate this custom skill category.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('skill-categories.toggle-status', $skillCategory) }}"
                >
                    @csrf
                    @method('PATCH')

                    <x-rds.button
                        type="submit"
                        variant="{{ $skillCategory->is_active ? 'danger' : 'success' }}"
                    >
                        {{ $skillCategory->is_active
                            ? 'Deactivate Skill Category'
                            : 'Activate Skill Category' }}
                    </x-rds.button>
                </form>

            </div>

        </x-rds.card>

    @endif

</div>

@endsection