@extends('layouts.app')

@section('content')

@php
    $priorityClass = match($tomorrowPlan->priority) {
        'Critical' => 'bg-red-100 text-red-800',
        'Urgent' => 'bg-orange-100 text-orange-800',
        default => 'bg-blue-100 text-blue-800',
    };

    $statusClass = match($tomorrowPlan->status) {
        'Approved' => 'bg-green-100 text-green-800',
        'Submitted' => 'bg-orange-100 text-orange-800',
        default => 'bg-yellow-100 text-yellow-800',
    };

    $location = collect([
        $tomorrowPlan->block?->name,
        $tomorrowPlan->floor?->name,
        $tomorrowPlan->projectUnit?->name,
        $tomorrowPlan->room?->name,
        $tomorrowPlan->subspace?->name,
    ])->filter()->implode(' › ');
@endphp

<div class="mx-auto max-w-full">

    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-900">
                    Tomorrow Plan Details
                </h1>

                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                    {{ $tomorrowPlan->status }}
                </span>

                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $priorityClass }}">
                    {{ $tomorrowPlan->priority }}
                </span>
            </div>

            <p class="mt-1 text-gray-500">
                View complete tomorrow planning details.
            </p>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if($tomorrowPlan->status === 'Draft')
                <a href="{{ route('tomorrow-plans.edit', $tomorrowPlan) }}"
                   class="inline-flex items-center justify-center rounded-lg px-4 py-3 text-sm font-semibold sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Edit
                </a>
            @endif

            <a href="{{ route('tomorrow-plans.index') }}"
               class="inline-flex items-center justify-center rounded-lg px-4 py-3 text-sm font-semibold sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Back
            </a>
        </div>
    </div>

    {{-- Primary Summary --}}
    <div class="mb-6 grid grid-cols-1 gap-4 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <div class="sheet-title">
                <h2>Plan Information</h2>
                <p>Project, location and planned execution details.</p>
            </div>

            <dl class="sheet-details">
                <dt>Project</dt>
                <dd>{{ $tomorrowPlan->project?->project_name ?? '-' }}</dd>

                <dt>Planned Date</dt>
                <dd>{{ formatDate($tomorrowPlan->planned_date) }}</dd>

                <dt>Priority</dt>
                <dd>
                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $priorityClass }}">
                        {{ $tomorrowPlan->priority }}
                    </span>
                </dd>

                <dt>Location</dt>
                <dd class="sheet-wide">{{ $location ?: '-' }}</dd>

                <dt>Activity</dt>
                <dd>{{ $tomorrowPlan->activity?->activity_name ?? '-' }}</dd>

                <dt>Planned Quantity</dt>
                <dd>
                    {{ rtrim(rtrim(number_format((float) $tomorrowPlan->planned_quantity, 2, '.', ''), '0'), '.') }}
                    {{ $tomorrowPlan->unit ?? '' }}
                </dd>

                <dt>Contractor</dt>
                <dd>{{ $tomorrowPlan->contractor?->contractor_name ?? '-' }}</dd>

                <dt>Responsible Person</dt>
                <dd>{{ $tomorrowPlan->responsible_person ?? '-' }}</dd>

                <dt>Created By</dt>
                <dd>{{ $tomorrowPlan->creator?->name ?? '-' }}</dd>

                <dt>Status</dt>
                <dd>
                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                        {{ $tomorrowPlan->status }}
                    </span>
                </dd>
            </dl>
        </div>

        {{-- Labour Summary --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
            <div class="mb-5 rounded-xl bg-[#0F2A52] px-4 py-3 text-white">
                <h2 class="text-lg font-bold sm:text-xl">Labour Requirement</h2>
                <p class="mt-1 text-xs text-blue-100">Tomorrow's planned manpower.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-xl bg-blue-50 px-3 py-3 text-center">
                    <div class="text-2xl font-bold text-blue-800">{{ $tomorrowPlan->planned_labour ?? 0 }}</div>
                    <div class="mt-1 text-[10px] font-bold uppercase tracking-wide text-blue-700">Total</div>
                </div>

                <div class="rounded-xl bg-green-50 px-3 py-3 text-center">
                    <div class="text-2xl font-bold text-green-800">{{ $tomorrowPlan->required_skilled_labour ?? 0 }}</div>
                    <div class="mt-1 text-[10px] font-bold uppercase tracking-wide text-green-700">Skilled</div>
                </div>

                <div class="rounded-xl bg-amber-50 px-3 py-3 text-center">
                    <div class="text-2xl font-bold text-amber-800">{{ $tomorrowPlan->required_semiskilled_labour ?? 0 }}</div>
                    <div class="mt-1 text-[10px] font-bold uppercase tracking-wide text-amber-700">Semi-Skilled</div>
                </div>

                <div class="rounded-xl bg-slate-50 px-3 py-3 text-center">
                    <div class="text-2xl font-bold text-slate-800">{{ $tomorrowPlan->required_helpers ?? 0 }}</div>
                    <div class="mt-1 text-[10px] font-bold uppercase tracking-wide text-slate-600">Helpers</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Dependencies --}}
    <div class="mb-6">
        <div class="sheet-title">
            <h2>Resources & Dependencies</h2>
            <p>Materials, machinery, drawings and approvals required.</p>
        </div>

        <dl class="sheet-details">
            <dt>Materials Required</dt>
            <dd class="whitespace-pre-line">{{ $tomorrowPlan->materials_required ?? '-' }}</dd>

            <dt>Machinery Required</dt>
            <dd class="whitespace-pre-line">{{ $tomorrowPlan->machinery_required ?? '-' }}</dd>

            <dt>Drawing Required?</dt>
            <dd>{{ $tomorrowPlan->drawing_required ? 'Yes' : 'No' }}</dd>

            <dt>Client Approval Required?</dt>
            <dd>{{ $tomorrowPlan->client_approval_required ? 'Yes' : 'No' }}</dd>
        </dl>
    </div>

    {{-- Risks --}}
    <div>
        <dl class="sheet-details mb-5">
            <dt>Risk / Remarks</dt>
            <dd>Constraints and planning notes.</dd>
        </dl>

        <dl class="sheet-details">
            <dt>Risks / Constraints</dt>
            <dd class="whitespace-pre-line">{{ $tomorrowPlan->risks_constraints ?? '-' }}</dd>

            <dt>Remarks</dt>
            <dd class="whitespace-pre-line">{{ $tomorrowPlan->remarks ?? '-' }}</dd>
        </dl>
    </div>

</div>

@endsection
