@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Edit Monthly Plan</h1>
        <p class="text-gray-500 mt-1">Update monthly planning target, resources and status.</p>
    </div>

    <a href="{{ route('monthly-plans.index') }}"
       class="px-4 py-2 rounded shadow border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
        Back
    </a>
</div>

@if ($errors->any())
    <div class="bg-red-100 text-red-800 p-4 rounded mb-4">
        <ul class="list-disc ml-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="bg-white rounded shadow p-6">

<form method="POST" action="{{ route('monthly-plans.update', $monthlyPlan) }}">
    @csrf
    @method('PUT')

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">

        <div>
            <label class="block text-sm font-semibold mb-1">Project</label>
            <select name="project_id" class="border p-2 rounded w-full" required>
                <option value="">Select Project</option>
                @foreach($projects as $project)
                    <option value="{{ $project->id }}"
                        {{ old('project_id', $monthlyPlan->project_id) == $project->id ? 'selected' : '' }}>
                        {{ $project->project_name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Plan Month</label>
            <select name="plan_month" class="border p-2 rounded w-full" required>
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}"
                        {{ old('plan_month', $monthlyPlan->plan_month) == $m ? 'selected' : '' }}>
                        {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                    </option>
                @endfor
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Plan Year</label>
            <input type="number"
                   name="plan_year"
                   value="{{ old('plan_year', $monthlyPlan->plan_year) }}"
                   class="border p-2 rounded w-full"
                   required>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Month Start Date</label>
            <input type="date"
                   name="month_start_date"
                   value="{{ old('month_start_date', $monthlyPlan->month_start_date) }}"
                   class="border p-2 rounded w-full"
                   required>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Month End Date</label>
            <input type="date"
                   name="month_end_date"
                   value="{{ old('month_end_date', $monthlyPlan->month_end_date) }}"
                   class="border p-2 rounded w-full"
                   required>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Assigned Engineer</label>
            <select name="user_id" class="border p-2 rounded w-full">
                <option value="">Select Engineer</option>
                @foreach($engineers as $engineer)
                    <option value="{{ $engineer->id }}"
                        {{ old('user_id', $monthlyPlan->user_id) == $engineer->id ? 'selected' : '' }}>
                        {{ $engineer->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Activity Division</label>
            <select id="activity_division_id" class="border p-2 rounded w-full">
                <option value="">Select Activity Division</option>
                @foreach($activityDivisions as $division)
                    <option value="{{ $division->id }}">
                        {{ $division->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Activity</label>
            <select name="activity_id"
                    id="activity_id"
                    class="border p-2 rounded w-full"
                    required>
                <option value="">Select Activity</option>
                @foreach($activities as $activity)
                    <option value="{{ $activity->id }}"
                            data-division="{{ $activity->activity_division_id }}"
                            {{ old('activity_id', $monthlyPlan->activity_id) == $activity->id ? 'selected' : '' }}>
                        {{ $activity->activity_name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Planned Quantity</label>
            <input type="number"
                   step="0.01"
                   name="planned_quantity"
                   value="{{ old('planned_quantity', $monthlyPlan->planned_quantity) }}"
                   class="border p-2 rounded w-full"
                   required>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Unit</label>
            <input type="text"
                   name="unit"
                   value="{{ old('unit', $monthlyPlan->unit) }}"
                   class="border p-2 rounded w-full">
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Planned Labour</label>
            <input type="number"
                   name="planned_labour"
                   value="{{ old('planned_labour', $monthlyPlan->planned_labour) }}"
                   class="border p-2 rounded w-full">
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Status</label>
            <select name="status" class="border p-2 rounded w-full" required>
                @foreach(['Planned', 'In Progress', 'Completed', 'Delayed'] as $status)
                    <option value="{{ $status }}"
                        {{ old('status', $monthlyPlan->status) == $status ? 'selected' : '' }}>
                        {{ $status }}
                    </option>
                @endforeach
            </select>
        </div>

    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">

        <div>
            <label class="block text-sm font-semibold mb-1">Materials Required</label>
            <textarea name="materials_required"
                      rows="3"
                      class="border p-2 rounded w-full">{{ old('materials_required', $monthlyPlan->materials_required) }}</textarea>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Machinery Required</label>
            <textarea name="machinery_required"
                      rows="3"
                      class="border p-2 rounded w-full">{{ old('machinery_required', $monthlyPlan->machinery_required) }}</textarea>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Risks / Constraints</label>
            <textarea name="risks_constraints"
                      rows="4"
                      class="border p-2 rounded w-full">{{ old('risks_constraints', $monthlyPlan->risks_constraints) }}</textarea>
        </div>

        <div>
            <label class="block text-sm font-semibold mb-1">Remarks</label>
            <textarea name="remarks"
                      rows="4"
                      class="border p-2 rounded w-full">{{ old('remarks', $monthlyPlan->remarks) }}</textarea>
        </div>

    </div>

    <button type="submit"
            class="px-6 py-2 rounded bg-brand text-white hover:bg-brand-hover">
        Update Monthly Plan
    </button>

</form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const divisionDropdown = document.getElementById('activity_division_id');
    const activityDropdown = document.getElementById('activity_id');
    const selectedActivityId = "{{ old('activity_id', $monthlyPlan->activity_id) }}";

    const allActivities = Array.from(activityDropdown.options);

    function filterActivities() {
        const selectedDivision = divisionDropdown.value;

        activityDropdown.innerHTML = '<option value="">Select Activity</option>';

        allActivities.forEach(option => {
            if (
                option.value === '' ||
                option.dataset.division === selectedDivision
            ) {
                const clonedOption = option.cloneNode(true);

                if (clonedOption.value === selectedActivityId) {
                    clonedOption.selected = true;
                }

                activityDropdown.appendChild(clonedOption);
            }
        });
    }

    const selectedOption = allActivities.find(option => option.value === selectedActivityId);

    if (selectedOption && selectedOption.dataset.division) {
        divisionDropdown.value = selectedOption.dataset.division;
    }

    divisionDropdown.addEventListener('change', filterActivities);

    filterActivities();
});
</script>

@endsection