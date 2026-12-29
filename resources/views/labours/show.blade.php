@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Labour Profile"
    subtitle="View labour identification, classification, employment, and assignment details."
>
    <x-slot:actions>

        @if(auth()->user()->hasPermission('labour_masters.edit'))
            <x-rds.button
                href="{{ route('labours.edit', $labour) }}"
                variant="primary"
            >
                Edit Labour
            </x-rds.button>
        @endif

        <x-rds.button
            href="{{ route('labours.index') }}"
            variant="secondary"
        >
            Back to List
        </x-rds.button>

    </x-slot:actions>
</x-rds.page-header>

<x-rds.alert />

<div class="space-y-6">

    {{-- Profile Summary --}}
    <x-rds.card flat>

        <div class="flex flex-col gap-6 md:flex-row md:items-start">

            <div class="shrink-0">

                @if($labour->photo_path)
                    <img
                        src="{{ asset('storage/' . $labour->photo_path) }}"
                        alt="{{ $labour->full_name }}"
                        class="h-28 w-28 rounded-xl border border-gray-200 object-cover"
                    >
                @else
                    <div class="flex h-28 w-28 items-center justify-center rounded-xl border border-gray-200 bg-gray-100 text-3xl font-semibold text-gray-600">
                        {{ strtoupper(mb_substr($labour->full_name, 0, 1)) }}
                    </div>
                @endif

            </div>

            <div class="min-w-0 flex-1">

                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">

                    <div>
                        <h2 class="text-xl font-semibold text-gray-900">
                            {{ $labour->full_name }}
                        </h2>

                        <p class="mt-1 text-sm font-medium text-gray-600">
                            {{ $labour->labour_code }}
                        </p>

                        <p class="mt-2 text-sm text-gray-500">
                            {{ $labour->designationRole?->name ?? 'Designation not assigned' }}
                            @if($labour->labourType)
                                · {{ $labour->labourType->labour_type_name }}
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">

                        @if($labour->is_active)
                            <x-rds.badge variant="success">
                                Active Record
                            </x-rds.badge>
                        @else
                            <x-rds.badge variant="danger">
                                Inactive Record
                            </x-rds.badge>
                        @endif

                        @php
                            $employmentVariant = match ($labour->employment_status) {
                                'active' => 'success',
                                'on_leave' => 'warning',
                                'exited', 'suspended' => 'danger',
                                default => 'secondary',
                            };

                            $employmentLabel = match ($labour->employment_status) {
                                'active' => 'Employed',
                                'inactive' => 'Inactive',
                                'on_leave' => 'On Leave',
                                'exited' => 'Exited',
                                'suspended' => 'Suspended',
                                default => ucfirst(str_replace('_', ' ', $labour->employment_status)),
                            };
                        @endphp

                        <x-rds.badge :variant="$employmentVariant">
                            {{ $employmentLabel }}
                        </x-rds.badge>

                    </div>

                </div>

                <dl class="sheet-details mt-3">

                    <dt>Mobile</dt>
                    <dd>{{ $labour->mobile ?: 'Not provided' }}</dd>

                    <dt>Manpower Source</dt>
                    <dd>{{ $labour->manpowerSource?->name ?? 'Not assigned' }}</dd>

                    <dt>Current Project</dt>
                    <dd>{{ $labour->currentProject?->project_name ?? 'Not assigned' }}</dd>

                    <dt>Default Shift</dt>
                    <dd>{{ $labour->defaultShift?->name ?? 'Not assigned' }}</dd>

                </dl>

            </div>

        </div>

    </x-rds.card>

    {{-- Identification --}}
    <x-rds.card flat>

        <div class="mb-5">
            <h2 class="sheet-title">
                Identification & Contact
            </h2>

            <p class="sheet-note">
                Personal identity, contact, and emergency information.
            </p>
        </div>

        <dl class="sheet-details">

            <dt>Full Name</dt>
            <dd>{{ $labour->full_name }}</dd>

            <dt>Gender</dt>
            <dd>{{ $labour->gender?->name ?? 'Not specified' }}</dd>

            <dt>Date of Birth</dt>
            <dd>{{ $labour->date_of_birth?->format('d M Y') ?? 'Not provided' }}</dd>

            <dt>Primary Mobile</dt>
            <dd>{{ $labour->mobile ?: 'Not provided' }}</dd>

            <dt>Alternate Mobile</dt>
            <dd>{{ $labour->alternate_mobile ?: 'Not provided' }}</dd>

            <dt>Identity</dt>
            <dd>
                @if($labour->identity_type || $labour->identity_number)
                    {{ $labour->identity_type ?: 'Identity Document' }}
                    @if($labour->identity_number)
                        — {{ $labour->identity_number }}
                    @endif
                @else
                    Not provided
                @endif
            </dd>

            <dt>Emergency Contact</dt>
            <dd>
                <p>
                    {{ $labour->emergency_contact_name ?: 'Not provided' }}
                </p>

                @if($labour->emergency_contact_mobile)
                    <p class="text-xs text-gray-500">
                        {{ $labour->emergency_contact_mobile }}
                    </p>
                @endif
            </dd>

            <dt>Address</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $labour->address ?: 'No address provided.' }}</dd>

        </dl>

    </x-rds.card>

    {{-- Classification --}}
    <x-rds.card flat>

        <div class="mb-5">
            <h2 class="sheet-title">
                Labour Classification
            </h2>

            <p class="sheet-note">
                Source, category, trade, skill, designation, contractor, shift, and project allocation.
            </p>
        </div>

        <dl class="sheet-details">

            <dt>Manpower Source</dt>
            <dd>{{ $labour->manpowerSource?->name ?? 'Not assigned' }}</dd>

            <dt>Labour Category</dt>
            <dd>{{ $labour->labourCategory?->category_name ?? 'Not assigned' }}</dd>

            <dt>Trade / Manpower Category</dt>
            <dd>{{ $labour->labourType?->labour_type_name ?? 'Not assigned' }}</dd>

            <dt>Skill Category</dt>
            <dd>{{ $labour->skillCategory?->name ?? 'Not assigned' }}</dd>

            <dt>Designation Role</dt>
            <dd>{{ $labour->designationRole?->name ?? 'Not assigned' }}</dd>

            <dt>Contractor / Agency</dt>
            <dd>{{ $labour->contractor?->contractor_name ?? 'Company / Direct Labour' }}</dd>

            <dt>Default Shift</dt>
            <dd>
                <p>
                    {{ $labour->defaultShift?->name ?? 'Not assigned' }}
                </p>

                @if($labour->defaultShift?->start_time && $labour->defaultShift?->end_time)
                    <p class="text-xs text-gray-500">
                        {{ \Carbon\Carbon::createFromFormat(
                            'H:i:s',
                            $labour->defaultShift->start_time
                        )->format('h:i A') }}
                        –
                        {{ \Carbon\Carbon::createFromFormat(
                            'H:i:s',
                            $labour->defaultShift->end_time
                        )->format('h:i A') }}
                    </p>
                @endif
            </dd>

            <dt>Current / Default Project</dt>
            <dd>{{ $labour->currentProject?->project_name ?? 'Not assigned' }}</dd>

            <dt>Residency Status</dt>
            <dd>
                {{ match ($labour->residency_status) {
                    'local' => 'Local',
                    'non_local' => 'Non-Local',
                    default => 'Not Specified',
                } }}
            </dd>

        </dl>

    </x-rds.card>

    {{-- Employment --}}
    <x-rds.card flat>

        <div class="mb-5">
            <h2 class="sheet-title">
                Employment Information
            </h2>

            <p class="sheet-note">
                Joining, exit, employment status, and record availability.
            </p>
        </div>

        <dl class="sheet-details">

            <dt>Joining Date</dt>
            <dd>{{ $labour->joining_date?->format('d M Y') ?? 'Not provided' }}</dd>

            <dt>Exit Date</dt>
            <dd>{{ $labour->exit_date?->format('d M Y') ?? 'Not applicable' }}</dd>

            <dt>Employment Status</dt>
            <dd>{{ $employmentLabel }}</dd>

            <dt>Record Status</dt>
            <dd>{{ $labour->is_active ? 'Active' : 'Inactive' }}</dd>

            <dt>Created By</dt>
            <dd>{{ $labour->createdBy?->name ?? 'System / Unknown' }}</dd>

            <dt>Last Updated By</dt>
            <dd>{{ $labour->updatedBy?->name ?? 'System / Unknown' }}</dd>

        </dl>

    </x-rds.card>

    {{-- Restricted Financial Information --}}
    @if($canViewFinancial)

        <x-rds.card flat>

            <div class="mb-5">
                <h2 class="sheet-title">
                    Restricted Financial Information
                </h2>

                <p class="sheet-note">
                    Internal wage and overtime settings. This section is restricted from Engineer users.
                </p>
            </div>

            <div class="mb-5 rounded-lg border border-amber-200 bg-amber-50 p-4">
                <p class="text-sm font-semibold text-amber-900">
                    Confidential internal information
                </p>

                <p class="mt-1 text-xs leading-5 text-amber-800">
                    Do not disclose wage rates, overtime rates, or labour-cost information to unauthorized users.
                </p>
            </div>

            <dl class="sheet-details">

                <dt>Wage Basis</dt>
                <dd>
                    {{ match ($labour->wage_basis) {
                        'daily' => 'Daily',
                        'hourly' => 'Hourly',
                        'monthly' => 'Monthly',
                        'contractor_managed' => 'Contractor Managed',
                        default => ucfirst(str_replace('_', ' ', $labour->wage_basis)),
                    } }}
                </dd>

                <dt>Current Applicable Rate</dt>
                <dd>
                    @switch($labour->wage_basis)
                        @case('daily')
                            ₹{{ number_format((float) $labour->getRawOriginal('current_daily_rate'), 2) }} / day
                            @break

                        @case('hourly')
                            ₹{{ number_format((float) $labour->getRawOriginal('current_hourly_rate'), 2) }} / hour
                            @break

                        @case('monthly')
                            ₹{{ number_format((float) $labour->getRawOriginal('current_monthly_rate'), 2) }} / month
                            @break

                        @default
                            Contractor Managed
                    @endswitch
                </dd>

                <dt>Normal Shift Hours</dt>
                <dd>{{ number_format((float) $labour->normal_shift_hours, 2) }} hours</dd>

                <dt>OT Calculation</dt>
                <dd>
                    {{ match ($labour->ot_calculation_type) {
                        'fixed_rate' => 'Fixed Hourly OT Rate',
                        'multiplier' => 'Multiplier of Normal Rate',
                        'not_applicable' => 'Not Applicable',
                        default => ucfirst(str_replace('_', ' ', $labour->ot_calculation_type)),
                    } }}
                </dd>

                <dt>OT Rate / Multiplier</dt>
                <dd>
                    @if($labour->ot_calculation_type === 'fixed_rate')
                        ₹{{ number_format((float) $labour->getRawOriginal('current_ot_rate'), 2) }} / hour
                    @elseif($labour->ot_calculation_type === 'multiplier')
                        {{ number_format((float) $labour->getRawOriginal('ot_multiplier'), 2) }} ×
                    @else
                        Not Applicable
                    @endif
                </dd>

            </dl>

        </x-rds.card>

    @endif

    {{-- Remarks --}}
    <x-rds.card flat>

        <dl class="sheet-details">
            <dt>Remarks</dt>
            <dd class="whitespace-pre-line">{{ $labour->remarks ?: 'No remarks available.' }}</dd>
        </dl>

    </x-rds.card>

    {{-- Status Control --}}
    @if(auth()->user()->hasPermission('labour_masters.toggle_status'))

        <x-rds.card>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="text-base font-semibold text-gray-900">
                        Labour Record Status
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Inactive labour profiles will not be available for new attendance entries.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('labours.toggle-status', $labour) }}"
                >
                    @csrf
                    @method('PATCH')

                    <x-rds.button
                        type="submit"
                        variant="{{ $labour->is_active ? 'danger' : 'success' }}"
                    >
                        {{ $labour->is_active
                            ? 'Deactivate Labour'
                            : 'Activate Labour' }}
                    </x-rds.button>
                </form>

            </div>

        </x-rds.card>

    @endif

</div>

@endsection