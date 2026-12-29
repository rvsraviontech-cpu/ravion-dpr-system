@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Attendance Status Details"
    subtitle="View attendance behaviour, payable settings, and system status."
>
    <x-slot:actions>

        @if(auth()->user()->hasPermission('labour_master_data.manage'))
            <x-rds.button
                href="{{ route('attendance-statuses.edit', $attendanceStatus) }}"
                variant="primary"
            >
                Edit Attendance Status
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('attendance-statuses.index') }}"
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

            <dt>Status Code</dt>
            <dd>{{ $attendanceStatus->code }}</dd>

            <dt>Status Name</dt>
            <dd>{{ $attendanceStatus->name }}</dd>

            <dt>Short Name</dt>
            <dd>{{ $attendanceStatus->short_name ?: '—' }}</dd>

            <dt>Payable Factor</dt>
            <dd>{{ number_format((float) $attendanceStatus->payable_factor, 2) }}</dd>

            <dt>Sort Order</dt>
            <dd>{{ $attendanceStatus->sort_order }}</dd>

            <dt>Record Type</dt>
            <dd>
                @if($attendanceStatus->is_system)
                    <x-rds.badge variant="warning">
                        System Status
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        Custom Status
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Active Status</dt>
            <dd>
                @if($attendanceStatus->is_active)
                    <x-rds.badge variant="success">
                        Active
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="danger">
                        Inactive
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Counts as Present</dt>
            <dd>
                @if($attendanceStatus->counts_as_present)
                    <x-rds.badge variant="success">
                        Yes
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        No
                    </x-rds.badge>
                @endif
            </dd>

            <dt>Counts as Absent</dt>
            <dd>
                @if($attendanceStatus->counts_as_absent)
                    <x-rds.badge variant="danger">
                        Yes
                    </x-rds.badge>
                @else
                    <x-rds.badge variant="secondary">
                        No
                    </x-rds.badge>
                @endif
            </dd>

        </dl>

    </x-rds.card>

    <x-rds.card>

        <div class="mb-5">
            <h2 class="text-base font-semibold text-gray-900">
                Attendance Behaviour
            </h2>

            <p class="mt-1 text-sm text-gray-500">
                These settings control validation and attendance summary behaviour.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

            <div class="rounded-lg border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-800">
                    Normal Hours
                </p>

                <div class="mt-2">
                    @if($attendanceStatus->allows_normal_hours)
                        <x-rds.badge variant="success">
                            Allowed
                        </x-rds.badge>
                    @else
                        <x-rds.badge variant="secondary">
                            Not Allowed
                        </x-rds.badge>
                    @endif
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-800">
                    OT Hours
                </p>

                <div class="mt-2">
                    @if($attendanceStatus->allows_ot_hours)
                        <x-rds.badge variant="success">
                            Allowed
                        </x-rds.badge>
                    @else
                        <x-rds.badge variant="secondary">
                            Not Allowed
                        </x-rds.badge>
                    @endif
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-800">
                    Working Status
                </p>

                <div class="mt-2">
                    @if($attendanceStatus->requires_working_status)
                        <x-rds.badge variant="warning">
                            Required
                        </x-rds.badge>
                    @else
                        <x-rds.badge variant="secondary">
                            Not Required
                        </x-rds.badge>
                    @endif
                </div>
            </div>

        </div>

    </x-rds.card>

    <x-rds.card flat>

        <dl class="sheet-details">
            <dt>Remarks</dt>
            <dd class="whitespace-pre-line">{{ $attendanceStatus->remarks ?: 'No remarks available.' }}</dd>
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
                        Activate or deactivate custom attendance statuses.
                    </p>
                </div>

                @if($attendanceStatus->canBeDeactivated() || ! $attendanceStatus->is_active)

                    <form
                        method="POST"
                        action="{{ route('attendance-statuses.toggle-status', $attendanceStatus) }}"
                    >
                        @csrf
                        @method('PATCH')

                        <x-rds.button
                            type="submit"
                            variant="{{ $attendanceStatus->is_active ? 'danger' : 'success' }}"
                        >
                            {{ $attendanceStatus->is_active ? 'Deactivate Status' : 'Activate Status' }}
                        </x-rds.button>
                    </form>

                @else

                    <x-rds.badge variant="warning">
                        Protected System Status
                    </x-rds.badge>

                @endif

            </div>

        </x-rds.card>
    @endif

</div>

@endsection