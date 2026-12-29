@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Weekly Plan Details</h1>
        <p class="text-gray-500 mt-1">View weekly planning target, resources and risks.</p>
    </div>

    <a href="{{ route('weekly-plans.index') }}"
       class="px-4 py-2 rounded shadow border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
        Back
    </a>
</div>

<div>

    <dl class="sheet-details">

        <dt>Project</dt>
        <dd>{{ $weeklyPlan->project?->project_name ?? '-' }}</dd>
        <dt>Week Start Date</dt>
        <dd>{{ formatDate($weeklyPlan->week_start_date) }}</dd>
        <dt>Week End Date</dt>
        <dd>{{ formatDate($weeklyPlan->week_end_date) }}</dd>

        <dt>Activity</dt>
        <dd>{{ $weeklyPlan->activity?->activity_name ?? '-' }}</dd>
        <dt>Planned Quantity</dt>
        <dd>{{ number_format($weeklyPlan->planned_quantity, 2) }}</dd>
        <dt>Unit</dt>
        <dd>{{ $weeklyPlan->unit ?? '-' }}</dd>

        <dt>Planned Labour</dt>
        <dd>{{ $weeklyPlan->planned_labour ?? 0 }}</dd>
        <dt>Assigned Engineer</dt>
        <dd>{{ $weeklyPlan->user?->name ?? '-' }}</dd>
        <dt>Status</dt>
        <dd>{{ $weeklyPlan->status }}</dd>

    </dl>

    <dl class="sheet-details mt-3">

        <dt>Materials Required</dt>
        <dd>
            <div>
                {{ $weeklyPlan->materials_required ?? '-' }}
            </div>
        </dd>

        <dt>Machinery Required</dt>
        <dd>
            <div>
                {{ $weeklyPlan->machinery_required ?? '-' }}
            </div>
        </dd>

        <dt>Risks / Constraints</dt>
        <dd>
            <div>
                {{ $weeklyPlan->risks_constraints ?? '-' }}
            </div>
        </dd>

        <dt>Remarks</dt>
        <dd>
            <div>
                {{ $weeklyPlan->remarks ?? '-' }}
            </div>
        </dd>

    </dl>

</div>

@endsection