@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Monthly Plan Details</h1>
        <p class="text-gray-500 mt-1">View monthly planning target, resources and risks.</p>
    </div>

    <a href="{{ route('monthly-plans.index') }}"
       class="px-4 py-2 rounded shadow border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
        Back
    </a>
</div>

<div>

    <dl class="sheet-details">

        <dt>Project</dt>
        <dd>{{ $monthlyPlan->project?->project_name ?? '-' }}</dd>
        <dt>Month</dt>
        <dd>{{ DateTime::createFromFormat('!m', $monthlyPlan->plan_month)->format('F') }} {{ $monthlyPlan->plan_year }}</dd>
        <dt>Status</dt>
        <dd>{{ $monthlyPlan->status }}</dd>

        <dt>Start Date</dt>
        <dd>{{ formatDate($monthlyPlan->month_start_date) }}</dd>
        <dt>End Date</dt>
        <dd>{{ formatDate($monthlyPlan->month_end_date) }}</dd>
        <dt>Engineer</dt>
        <dd>{{ $monthlyPlan->user?->name ?? '-' }}</dd>

        <dt>Activity</dt>
        <dd>{{ $monthlyPlan->activity?->activity_name ?? '-' }}</dd>
        <dt>Planned Quantity</dt>
        <dd>{{ number_format($monthlyPlan->planned_quantity, 2) }}</dd>
        <dt>Unit</dt>
        <dd>{{ $monthlyPlan->unit ?? '-' }}</dd>

        <dt>Planned Labour</dt>
        <dd>{{ $monthlyPlan->planned_labour ?? 0 }}</dd>

    </dl>

    <dl class="sheet-details mt-3">

        <dt>Materials Required</dt>
        <dd>
            <div>
                {{ $monthlyPlan->materials_required ?? '-' }}
            </div>
        </dd>

        <dt>Machinery Required</dt>
        <dd>
            <div>
                {{ $monthlyPlan->machinery_required ?? '-' }}
            </div>
        </dd>

        <dt>Risks / Constraints</dt>
        <dd>
            <div>
                {{ $monthlyPlan->risks_constraints ?? '-' }}
            </div>
        </dd>

        <dt>Remarks</dt>
        <dd>
            <div>
                {{ $monthlyPlan->remarks ?? '-' }}
            </div>
        </dd>

    </dl>

</div>

@endsection