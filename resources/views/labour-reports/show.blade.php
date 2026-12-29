@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">
            Labour Report Details
        </h1>

        <p class="text-gray-500 mt-1">
            Complete labour execution details.
        </p>
    </div>

    <a href="{{ route('labour-reports.index') }}"
       class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
        Back
    </a>

</div>

<dl class="sheet-details mb-6">

    <dt>Status</dt>
    <dd>
        <span class="px-3 py-1 rounded text-sm
            {{ $labourReport->status === 'Draft' ? 'bg-yellow-100 text-yellow-800' : '' }}
            {{ $labourReport->status === 'Submitted' ? 'bg-orange-100 text-orange-800' : '' }}
            {{ $labourReport->status === 'Approved' ? 'bg-green-100 text-green-800' : '' }}">
            {{ $labourReport->status }}
        </span>
    </dd>

    <dt>Date</dt>
    <dd>{{ formatDate($labourReport->entry_date) }}</dd>

    <dt>Shift</dt>
    <dd>{{ $labourReport->shift ?? '-' }}</dd>

    <dt>Total Labour</dt>
    <dd class="text-blue-700">{{ $labourReport->total_labour }}</dd>

</dl>

<div class="mb-6">

    <h2 class="sheet-title">
        Project & Location Details
    </h2>

    <dl class="sheet-details">

        <dt>Project</dt>
        <dd>{{ $labourReport->project?->project_name ?? '-' }}</dd>

        <dt>Block</dt>
        <dd>{{ $labourReport->block?->name ?? '-' }}</dd>

        <dt>Floor</dt>
        <dd>{{ $labourReport->floor?->name ?? '-' }}</dd>

        <dt>Unit</dt>
        <dd>{{ $labourReport->unit?->name ?? '-' }}</dd>

        <dt>Room</dt>
        <dd>{{ $labourReport->room?->name ?? '-' }}</dd>

        <dt>Sub-space</dt>
        <dd>{{ $labourReport->subspace?->name ?? '-' }}</dd>

    </dl>

</div>

<div class="mb-6">

    <h2 class="sheet-title">
        Activity Details
    </h2>

    <dl class="sheet-details">

        <dt>Activity</dt>
        <dd>{{ $labourReport->activity?->activity_name ?? '-' }}</dd>

        <dt>Contractor</dt>
        <dd>{{ $labourReport->contractor?->contractor_name ?? '-' }}</dd>

        <dt>Engineer</dt>
        <dd>{{ $labourReport->engineer?->name ?? '-' }}</dd>

    </dl>

</div>

<div class="mb-6">

    <h2 class="sheet-title">
        Labour Classification
    </h2>

    <dl class="sheet-details">

        <dt>Skilled</dt>
        <dd>{{ $labourReport->skilled_count }}</dd>

        <dt>Semi Skilled</dt>
        <dd>{{ $labourReport->semi_skilled_count }}</dd>

        <dt>Helpers</dt>
        <dd>{{ $labourReport->helper_count }}</dd>

        <dt>Semi Helpers</dt>
        <dd>{{ $labourReport->semi_helper_count }}</dd>

        <dt>Supervisors</dt>
        <dd>{{ $labourReport->supervisor_count }}</dd>

        <dt>Technicians</dt>
        <dd>{{ $labourReport->technician_count }}</dd>

        <dt>Machine Operators</dt>
        <dd>{{ $labourReport->machine_operator_count }}</dd>

    </dl>

</div>

<div class="mb-6">

    <h2 class="sheet-title">
        Workforce Demographics
    </h2>

    <dl class="sheet-details">

        <dt>Male</dt>
        <dd>{{ $labourReport->male_count }}</dd>

        <dt>Female</dt>
        <dd>{{ $labourReport->female_count }}</dd>

        <dt>Local</dt>
        <dd>{{ $labourReport->local_count }}</dd>

        <dt>Non Local</dt>
        <dd>{{ $labourReport->non_local_count }}</dd>

    </dl>

</div>

@if($labourReport->remarks)

<dl class="sheet-details">
    <dt>Remarks</dt>
    <dd class="whitespace-pre-line">{{ $labourReport->remarks }}</dd>
</dl>

@endif

@endsection