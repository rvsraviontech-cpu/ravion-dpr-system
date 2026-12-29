@extends('layouts.app')

@section('content')
@php
    $equipmentName =
        $usage->equipment?->equipment_name
        ?: $usage->equipment?->machineryTool?->machine_name
        ?: 'Equipment';

    $equipmentCode =
        $usage->equipment?->equipment_code ?? '—';

    $statusLabel = match ($usage->status) {
    'draft' => 'Draft',
    'submitted' => 'Submitted',
    'verified' => 'Verified',
    'cancelled' => 'Cancelled',
    default => ucfirst(str_replace('_', ' ', $usage->status ?? '')),
};

    $conditionLabel = match ($usage->working_condition) {
        'working' => 'Working',
        'idle' => 'Idle',
        'breakdown' => 'Breakdown',
        'maintenance' => 'Under Maintenance',
        default => ucfirst(str_replace('_', ' ', $usage->working_condition ?? '')),
    };

    $shiftLabel = ucfirst(str_replace('_', ' ', $usage->shift ?? ''));

    $formatHours = function ($value) {
        return $value !== null
            ? number_format((float) $value, 2) . ' hrs'
            : '—';
    };

    $formatQty = function ($value, $decimals = 3) {
        if ($value === null) {
            return '—';
        }

        return rtrim(
            rtrim(number_format((float) $value, $decimals, '.', ''), '0'),
            '.'
        );
    };
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

    {{-- ============================================================
         HEADER
    ============================================================ --}}
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">

        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-900">
                    Daily Machinery Log #{{ $usage->id }}
                </h1>

                @if ($usage->status === 'verified')
    <span class="inline-flex rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-700">
        Verified
    </span>
@elseif ($usage->status === 'submitted')
    <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-700">
        Submitted
    </span>
@elseif ($usage->status === 'draft')
    <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700">
        Draft
    </span>
@elseif ($usage->status === 'cancelled')
    <span class="inline-flex rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
        Cancelled
    </span>
@else
    <span class="inline-flex rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">
        {{ $statusLabel }}
    </span>
@endif
            </div>

            <p class="mt-1 text-sm text-gray-600">
                {{ $usage->project?->project_code }}
                @if ($usage->project?->project_name)
                    — {{ $usage->project->project_name }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap gap-2">

            <a href="{{ route('machinery-daily-usages.index') }}"
               class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                Back to Logs
            </a>

            @if (
    !$usage->isVerified()
    && !$usage->isCancelled()
    && auth()->user()?->hasPermission('machinery_daily_usages.edit')
)
                <a href="{{ route('machinery-daily-usages.edit', $usage) }}"
                   class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Edit
                </a>
            @endif

            @if (auth()->user()?->hasPermission('machinery_daily_usages.create'))
    <a href="{{ route('machinery-daily-usages.create') }}"
       class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
        + New Daily Log
    </a>
@endif

        </div>
    </div>

    @if (session('success'))
        <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-800">
            {{ session('success') }}
        </div>
    @endif

    {{-- ============================================================
         EQUIPMENT SUMMARY
    ============================================================ --}}
    <section class="mb-6">

        <div class="sheet-title">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">

                <div>
                    <div class="text-xs font-medium uppercase tracking-wide text-gray-500">
                        Machinery / Equipment
                    </div>

                    <h2>
                        {{ $equipmentName }}
                    </h2>

                    <div class="mt-1 text-sm text-gray-500">
                        {{ $equipmentCode }}
                    </div>
                </div>

                <div class="text-left md:text-right">
                    <div class="text-xs text-gray-500">
                        Reporting Date
                    </div>

                    <div class="mt-1 text-lg font-semibold text-gray-900">
                        {{ $usage->usage_date?->format('d M Y') ?? '—' }}
                    </div>

                    <div class="mt-1 text-sm text-gray-500">
                        {{ $shiftLabel }} Shift
                    </div>
                </div>

            </div>
        </div>

        <dl class="sheet-details">

            <dt>Quantity Used</dt>
            <dd>
                {{ $formatQty($usage->quantity_used) }}
                {{ $usage->unit }}
            </dd>

            <dt>Ownership</dt>
            <dd>{{ ucwords(str_replace('_', ' ', $usage->equipment?->ownership_type ?? '—')) }}</dd>

            <dt>Tracking</dt>
            <dd>{{ ucwords(str_replace('_', ' ', $usage->equipment?->tracking_mode ?? '—')) }}</dd>

            <dt>Meter Type</dt>
            <dd>{{ ucwords(str_replace('_', ' ', $usage->meter_type ?? 'None')) }}</dd>

            <dt>Condition</dt>
            <dd>{{ $conditionLabel }}</dd>

            <dt>Status</dt>
            <dd>{{ $statusLabel }}</dd>

        </dl>
    </section>

    {{-- ============================================================
         TIME / UTILISATION
    ============================================================ --}}
    <section class="mb-6">

        <div class="sheet-title">
            <h2>
                Usage & Operating Hours
            </h2>
        </div>

        <dl class="sheet-details">

            <dt>Start Time</dt>
            <dd>{{ $usage->start_time ? \Carbon\Carbon::parse($usage->start_time)->format('h:i A') : '—' }}</dd>

            <dt>End Time</dt>
            <dd>{{ $usage->end_time ? \Carbon\Carbon::parse($usage->end_time)->format('h:i A') : '—' }}</dd>

            <dt>Site Duration</dt>
            <dd>{{ $formatHours($usage->site_hours) }}</dd>

            <dt>Operating Hours</dt>
            <dd>{{ $formatHours($usage->final_operating_hours) }}</dd>

            <dt>Idle Hours</dt>
            <dd>{{ $formatHours($usage->idle_hours) }}</dd>

            <dt>Breakdown Hours</dt>
            <dd>{{ $formatHours($usage->breakdown_hours) }}</dd>

        </dl>

        @if ($usage->meter_type && $usage->meter_type !== 'none')
            <div class="border-t border-gray-100 px-5 py-4">

                <div class="mb-3 text-sm font-semibold text-gray-900">
                    Meter Readings
                </div>

                <dl class="sheet-details">

                    <dt>Opening Reading</dt>
                    <dd>{{ $formatQty($usage->opening_meter_reading) }}</dd>

                    <dt>Closing Reading</dt>
                    <dd>{{ $formatQty($usage->closing_meter_reading) }}</dd>

                    <dt>Meter Operating</dt>
                    <dd>{{ $formatHours($usage->meter_operating_hours) }}</dd>

                    <dt>Manual Override</dt>
                    <dd>{{ $formatHours($usage->manual_operating_hours) }}</dd>

                </dl>

                @if ($usage->manual_hours_reason)
                    <dl class="sheet-details mt-4">
                        <dt>Manual Hours / Override Reason</dt>
                        <dd>{{ $usage->manual_hours_reason }}</dd>
                    </dl>
                @endif

            </div>
        @endif
    </section>

    {{-- ============================================================
         WORK / LOCATION
    ============================================================ --}}
    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">

        <section>

            <div class="sheet-title">
                <h2>
                    Work Performed
                </h2>
            </div>

            <dl class="sheet-details">

                <dt>Work Activity</dt>
                <dd>
                    @if ($usage->workActivity)
                        {{ $usage->workActivity->code }}
                        — {{ $usage->workActivity->name }}
                    @else
                        —
                    @endif
                </dd>

                <dt>Work Done Entry</dt>
                <dd>
                    {{ $usage->work_done_item_id
                    ? 'Work Item #' . $usage->work_done_item_id
                    : 'Not Linked' }}
                </dd>

                <dt>Work Description</dt>
                <dd class="whitespace-pre-line">{{ $usage->work_description ?: '—' }}</dd>

            </dl>
        </section>

        <section>

            <div class="sheet-title">
                <h2>
                    Work Location
                </h2>
            </div>

            <dl class="sheet-details">

                <dt>Block</dt>
                <dd>{{ $usage->projectBlock?->name ?: '—' }}</dd>

                <dt>Floor</dt>
                <dd>{{ $usage->projectFloor?->name ?: '—' }}</dd>

                <dt>Unit</dt>
                <dd>{{ $usage->projectUnit?->name ?: '—' }}</dd>

                <dt>Room</dt>
                <dd>{{ $usage->projectRoom?->name ?: $usage->projectRoom?->room_type ?: '—' }}</dd>

                <dt>Sub-space</dt>
                <dd class="sheet-wide">{{ $usage->projectSubspace?->name ?: '—' }}</dd>

            </dl>
        </section>

    </div>

    {{-- ============================================================
         OPERATOR / FUEL
    ============================================================ --}}
    <section class="mb-6">

        <div class="sheet-title">
            <h2>
                Operator & Fuel / Energy
            </h2>
        </div>

        <dl class="sheet-details">

            <dt>ERP Operator</dt>
            <dd>{{ $usage->operatorUser?->name ?: '—' }}</dd>

            <dt>Operator / Driver</dt>
            <dd>{{ $usage->operator_name ?: '—' }}</dd>

            <dt>Operator Mobile</dt>
            <dd>{{ $usage->operator_mobile ?: '—' }}</dd>

            <dt>Fuel / Energy Used</dt>
            <dd>
                @if ($usage->fuel_energy_quantity !== null)
                    {{ $formatQty($usage->fuel_energy_quantity) }}
                    {{ $usage->fuel_energy_unit }}
                @else
                    —
                @endif
            </dd>

        </dl>

        @if ($usage->remarks)
            <dl class="sheet-details mt-3">
                <dt>Remarks</dt>
                <dd class="whitespace-pre-line">{{ $usage->remarks }}</dd>
            </dl>
        @endif

    </section>

    {{-- ============================================================
     WORKFLOW / PMO VERIFICATION
============================================================ --}}

@if ($usage->isSubmitted() || $usage->isVerified() || $usage->isCancelled())

    <section class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 px-5 py-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2 class="font-semibold text-gray-900">
                        Workflow & PMO Verification
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Submission and verification history for this machinery usage record.
                    </p>
                </div>

                @if ($usage->isVerified())
                    <span class="inline-flex w-fit rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-700">
                        PMO Verified
                    </span>
                @elseif ($usage->isCancelled())
                    <span class="inline-flex w-fit rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
                        Cancelled
                    </span>
                @else
                    <span class="inline-flex w-fit rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700">
                        Awaiting PMO Verification
                    </span>
                @endif

            </div>
        </div>

        <dl class="sheet-details">

            <dt>Submitted By</dt>
            <dd>{{ $usage->submittedBy?->name ?: '—' }}</dd>

            <dt>Submitted At</dt>
            <dd>{{ $usage->submitted_at?->format('d M Y, h:i A') ?? '—' }}</dd>

            @if ($usage->isVerified())

                <dt>Verified By</dt>
                <dd>{{ $usage->verifiedBy?->name ?: '—' }}</dd>

                <dt>Verified At</dt>
                <dd>{{ $usage->verified_at?->format('d M Y, h:i A') ?? '—' }}</dd>

            @endif

        </dl>

        @if ($usage->isVerified() && $usage->verification_remarks)

            <dl class="sheet-details mt-3">
                <dt>PMO Verification Remarks</dt>
                <dd class="whitespace-pre-line">{{ $usage->verification_remarks }}</dd>
            </dl>

        @endif

        @if ($usage->isCancelled())

            <div class="border-t border-red-100 bg-red-50 px-5 py-4">

                <dl class="sheet-details">

                    <dt>Cancelled By</dt>
                    <dd class="text-red-900">{{ $usage->cancelledBy?->name ?: '—' }}</dd>

                    <dt>Cancelled At</dt>
                    <dd class="text-red-900">{{ $usage->cancelled_at?->format('d M Y, h:i A') ?? '—' }}</dd>

                </dl>

                @if ($usage->cancellation_reason)
                    <dl class="sheet-details mt-4">
                        <dt>Cancellation Reason</dt>
                        <dd class="whitespace-pre-line">{{ $usage->cancellation_reason }}</dd>
                    </dl>
                @endif

            </div>

        @endif

        @if (
            $usage->isSubmitted()
            && auth()->user()?->hasPermission('machinery_daily_usages.verify')
        )

            <div class="border-t border-gray-200 bg-gray-50 px-5 py-5">

                <form method="POST"
                      action="{{ route('machinery-daily-usages.verify', $usage) }}">

                    @csrf

                    <label for="verification_remarks"
                           class="block text-sm font-medium text-gray-700">
                        PMO Verification Remarks
                        <span class="font-normal text-gray-500">
                            (Optional)
                        </span>
                    </label>

                    <textarea
                        id="verification_remarks"
                        name="verification_remarks"
                        rows="3"
                        maxlength="2000"
                        class="mt-2 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-slate-500 focus:ring-slate-500"
                        placeholder="Enter verification observations or remarks, if any.">{{ old('verification_remarks') }}</textarea>

                    @error('verification_remarks')
                        <p class="mt-1 text-sm text-red-600">
                            {{ $message }}
                        </p>
                    @enderror

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">

                        <p class="text-xs text-gray-500">
                            Verification will lock this record from further editing.
                        </p>

                        <button
                            type="submit"
                            onclick="return confirm('Verify this machinery usage record? Once verified, it will be locked from editing.')"
                            class="inline-flex items-center justify-center rounded-lg px-5 py-2.5 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                            Verify Usage
                        </button>

                    </div>

                </form>

            </div>

        @endif

        @if (
            !$usage->isVerified()
            && !$usage->isCancelled()
            && auth()->user()?->hasPermission('machinery_daily_usages.cancel')
        )

            <div class="border-t border-gray-200 px-5 py-5">

                <details>
                    <summary class="cursor-pointer text-sm font-medium text-red-700">
                        Cancel this machinery usage record
                    </summary>

                    <form method="POST"
                          action="{{ route('machinery-daily-usages.cancel', $usage) }}"
                          class="mt-4">

                        @csrf

                        <label for="cancellation_reason"
                               class="block text-sm font-medium text-gray-700">
                            Cancellation Reason
                            <span class="text-red-600">*</span>
                        </label>

                        <textarea
                            id="cancellation_reason"
                            name="cancellation_reason"
                            rows="3"
                            maxlength="1000"
                            required
                            class="mt-2 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-red-500 focus:ring-red-500"
                            placeholder="Explain why this record is being cancelled.">{{ old('cancellation_reason') }}</textarea>

                        @error('cancellation_reason')
                            <p class="mt-1 text-sm text-red-600">
                                {{ $message }}
                            </p>
                        @enderror

                        <div class="mt-3 flex justify-end">

                            <button
                                type="submit"
                                onclick="return confirm('Cancel this machinery usage record?')"
                                class="inline-flex items-center justify-center rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                                Cancel Record
                            </button>

                        </div>

                    </form>
                </details>

            </div>

        @endif

    </section>

@endif

    {{-- ============================================================
         RECORD INFORMATION
    ============================================================ --}}
    <section>

        <div class="sheet-title">
            <h2>
                Record Information
            </h2>
        </div>

        <dl class="sheet-details">

            <dt>Created By</dt>
            <dd>{{ $usage->createdBy?->name ?: '—' }}</dd>

            <dt>Created At</dt>
            <dd>{{ $usage->created_at?->format('d M Y, h:i A') ?? '—' }}</dd>

            <dt>Last Updated</dt>
            <dd>{{ $usage->updated_at?->format('d M Y, h:i A') ?? '—' }}</dd>

        </dl>
    </section>

</div>
@endsection