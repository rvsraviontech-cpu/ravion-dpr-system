{{-- One Work Activity of the Work Done form. $index is its number, or __INDEX__ in the template for new ones. --}}
<x-rds.location-selector
    :index="$index"
    :blocks="$projectBlocks"
    :floors="$projectFloors"
    :units="$projectUnits"
    :rooms="$projectRooms"
    :subspaces="$projectSubspaces"
    :values="$work"
/>

<div class="rounded-lg border border-gray-200 bg-white p-3 sm:p-4">

    <x-rds.section-title
        title="Work Execution"
        subtitle="Select the work activity, then enter completed quantity, unit, contractor and execution progress."
        icon="⚙️"
    />

    <div class="mb-4 rounded-lg border border-blue-100 bg-blue-50/50 p-3 sm:p-4" data-bible-picker>
  <div class="mb-3 text-sm font-bold text-slate-800">Work Execution Selection <span class="text-red-500">*</span></div>
  <label class="block text-sm font-semibold mb-3">Search work operations
    <input type="search" data-bible-search class="{{ $inputClass }}" placeholder="Search operation, stage, trade, assembly, element or work item">
  </label>
  <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
    <label class="text-sm font-semibold">Work Stage<select data-bible-stage class="{{ $inputClass }}"><option value="">All stages</option>@foreach($bibleStages as $stage)<option value="{{ $stage->id }}">{{ $stage->stage_name }}</option>@endforeach</select></label>
    <label class="text-sm font-semibold">Trade<select data-bible-trade class="{{ $inputClass }}"><option value="">All trades</option></select></label>
    <label class="text-sm font-semibold">Assembly<select data-bible-assembly class="{{ $inputClass }}"><option value="">All assemblies</option></select></label>
    <label class="text-sm font-semibold">Element<select data-bible-element class="{{ $inputClass }}"><option value="">All elements</option></select></label>
    <label class="text-sm font-semibold">Work Item<select data-bible-work-item class="{{ $inputClass }}"><option value="">All work items</option></select></label>
    <label class="text-sm font-semibold">Micro Operation<select data-bible-operation class="{{ $inputClass }}" required><option value="">Select an operation</option></select></label>
  </div>
  <input type="hidden" name="works[{{ $index }}][bible_operation_id]" value="{{ $work['bible_operation_id'] ?? '' }}" data-bible-id>
  {{-- Older entries were made with these lists. Their choice is kept. --}}
  @foreach(['work_activity_id', 'work_stage_id', 'activity_division_id', 'activity_id', 'activity_mapping_id'] as $field)
  <input type="hidden" name="works[{{ $index }}][{{ $field }}]" value="{{ $work[$field] ?? '' }}">
  @endforeach
  <p class="mt-2 text-xs text-slate-600" data-bible-message>Choose by category or search directly. Unassigned project types do not block reporting.</p>
</div>
<div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div>
            <label class="{{ $labelClass }}">
                Quantity Completed <span class="text-red-500">*</span>
            </label>

            <input type="number"
                   min="0.001"
                   step="0.001"
                   name="works[{{ $index }}][quantity_completed]"
                   value="{{ $work['quantity_completed'] ?? '' }}"
                   class="{{ $inputClass }}"
                   required>
        </div>

        <div>
            <label class="{{ $labelClass }}">
                Unit
            </label>

            <select name="works[{{ $index }}][unit]" class="{{ $inputClass }}" data-ref-canonical-unit-field>
                    <option value="">Select reporting unit</option>
                    <option value="Sqft" {{ (string) ($work['unit'] ?? '') === 'Sqft' ? 'selected' : '' }}>Sqft</option>
                    <option value="Sqm" {{ (string) ($work['unit'] ?? '') === 'Sqm' ? 'selected' : '' }}>Sqm</option>
                    <option value="Cum" {{ (string) ($work['unit'] ?? '') === 'Cum' ? 'selected' : '' }}>Cum</option>
                    <option value="Cuft" {{ (string) ($work['unit'] ?? '') === 'Cuft' ? 'selected' : '' }}>Cuft</option>
                    <option value="Rft" {{ (string) ($work['unit'] ?? '') === 'Rft' ? 'selected' : '' }}>Rft</option>
                    <option value="Rm" {{ (string) ($work['unit'] ?? '') === 'Rm' ? 'selected' : '' }}>Rm</option>
                    <option value="Nos" {{ (string) ($work['unit'] ?? '') === 'Nos' ? 'selected' : '' }}>Nos</option>
                    <option value="Bags" {{ (string) ($work['unit'] ?? '') === 'Bags' ? 'selected' : '' }}>Bags</option>
                    <option value="Kg" {{ (string) ($work['unit'] ?? '') === 'Kg' ? 'selected' : '' }}>Kg</option>
                    <option value="MT" {{ (string) ($work['unit'] ?? '') === 'MT' ? 'selected' : '' }}>MT</option>
                    <option value="Ltr" {{ (string) ($work['unit'] ?? '') === 'Ltr' ? 'selected' : '' }}>Ltr</option>
                    <option value="Load" {{ (string) ($work['unit'] ?? '') === 'Load' ? 'selected' : '' }}>Load</option>
                    <option value="Hours" {{ (string) ($work['unit'] ?? '') === 'Hours' ? 'selected' : '' }}>Hours</option>
                    <option value="Days" {{ (string) ($work['unit'] ?? '') === 'Days' ? 'selected' : '' }}>Days</option>
                    <option value="Set" {{ (string) ($work['unit'] ?? '') === 'Set' ? 'selected' : '' }}>Set</option>
                    <option value="Pair" {{ (string) ($work['unit'] ?? '') === 'Pair' ? 'selected' : '' }}>Pair</option>
                    @if(!empty($work['unit']) && !in_array($work['unit'], ['Sqft','Sqm','Cum','Cuft','Rft','Rm','Nos','Bags','Kg','MT','Ltr','Load','Hours','Days','Set','Pair'], true))
                        <option value="{{ $work['unit'] }}" selected>{{ $work['unit'] }}</option>
                    @endif
                </select>
        </div>

        <div>
            <label class="{{ $labelClass }}">
                Contractor
            </label>

            <select name="works[{{ $index }}][contractor_id]"
                    class="{{ $inputClass }}">
                <option value="">Select Contractor</option>

                @foreach($contractors as $contractor)
                    <option value="{{ $contractor->id }}"
                        {{ (string) ($work['contractor_id'] ?? '') === (string) $contractor->id ? 'selected' : '' }}>
                        {{ $contractor->contractor_name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="{{ $labelClass }}">
                Execution Status <span class="text-red-500">*</span>
            </label>

            <select name="works[{{ $index }}][execution_status]"
                    class="{{ $inputClass }}"
                    data-ref-execution-status-field
                    required>

                @foreach($executionStatuses as $status)
                    <option value="{{ $status }}"
                        {{ ($work['execution_status'] ?? 'In Progress') === $status ? 'selected' : '' }}>
                        {{ $status }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="">
            <label class="{{ $labelClass }}">
                Execution Progress %
            </label>

            <input type="number"
                   min="0"
                   max="100"
                   step="0.01"
                   name="works[{{ $index }}][progress_percentage]"
                   value="{{ $work['progress_percentage'] ?? '' }}"
                   class="{{ $inputClass }}"
                   placeholder="Optional">
        </div>

    </div>
</div>


<div class="rounded-lg border border-slate-200 bg-white p-3 sm:p-4" data-ref-reported-materials>
    <div class="flex items-center justify-between gap-2"><div><h3 class="font-bold text-slate-800">📦 Materials Used</h3><p class="text-xs text-slate-500">Information only. Only positive-stock materials. Add entries to the table below; no stock deduction.</p></div></div>
    <div data-ref-reported-material-rows class="mt-3 space-y-2"></div>
    <p data-ref-reported-material-message class="mt-2 text-xs text-slate-500">Select a project to load available inventory.</p>
</div>
@include('work-done._labour')
<div class="rounded-lg border border-slate-200 bg-white p-3 sm:p-4" data-ref-machinery-panel>
    <div><h3 class="font-bold text-slate-800">🚜 Machinery &amp; Equipment Used</h3><p class="text-xs text-slate-500">Record equipment used on this activity; no rates or costs.</p></div>
    <div data-ref-machinery-rows class="mt-3"></div>
</div>
<div class="rounded-lg border border-gray-200 bg-white p-3 sm:p-4">

    <x-rds.section-title
        title="Work Done Remarks"
        subtitle="Add measurement notes, constraints, observations or execution comments."
        icon="📝"
    />

    <textarea name="works[{{ $index }}][remarks]"
              rows="3"
              maxlength="3000"
              class="{{ $inputClass }}"
              placeholder="Optional remarks">{{ $work['remarks'] ?? '' }}</textarea>
</div>

<x-rds.photo-uploader
    :index="$index"
    :photo-types="$photoTypes"
    :rows="$work['photos'] ?? []"
/>
