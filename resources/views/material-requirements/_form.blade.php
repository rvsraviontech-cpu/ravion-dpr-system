@php
    $isEdit = isset($materialRequirement);
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    // An engineer on one site does not have to select it every time.
    $projectId = old('project_id', $isEdit ? $materialRequirement->project_id : ($projects->count() === 1 ? $projects->first()->id : ''));
@endphp

@if(session('error'))
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
@endif

@if($errors->any())
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700" role="alert">
        <p class="mb-1 font-semibold">Please correct the following:</p>
        <ul class="ml-5 list-disc">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

{{-- Behaviour is in resources/js/material-requirement-form.js and material-entry.js --}}
<form method="POST" id="material-requirement-form"
      action="{{ $isEdit ? route('material-requirements.update', $materialRequirement) : route('material-requirements.store') }}"
      data-product-url="{{ route('materials.product-dependencies', ['materialType' => '__PRODUCT__']) }}"
      data-catalogue-url="{{ route('materials.bible-catalogue') }}">
    @csrf
    @if($isEdit)
        @method('PUT')
    @endif

    <section class="{{ $cardClass }}">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <label class="col-span-2 lg:col-span-1"><span class="{{ $labelClass }}">Project <span class="text-red-600">*</span></span>
                <select name="project_id" id="project_id" class="{{ $inputClass }}" required>
                    <option value="">Select project</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->project_name }}</option>
                    @endforeach
                </select>
            </label>

            <label class="col-span-2 lg:col-span-1"><span class="{{ $labelClass }}">Block</span>
                <select name="project_block_id" id="project_block_id" data-site-field="block" class="{{ $inputClass }}">
                    <option value="">Select block</option>
                    @foreach($projectBlocks as $block)
                        <option value="{{ $block->id }}" data-project="{{ $block->project_id }}"
                            @selected((string) old('project_block_id', $isEdit ? $materialRequirement->project_block_id : '') === (string) $block->id)>{{ $block->name }}</option>
                    @endforeach
                </select>
            </label>

            <label><span class="{{ $labelClass }}">Required date</span>
                <input type="date" name="required_date" class="{{ $inputClass }}"
                       value="{{ old('required_date', $isEdit ? $materialRequirement->required_date?->format('Y-m-d') : now()->format('Y-m-d')) }}">
            </label>

            <label><span class="{{ $labelClass }}">Priority <span class="text-red-600">*</span></span>
                <select name="priority" class="{{ $inputClass }}" required>
                    @foreach(['Low', 'Normal', 'High', 'Urgent'] as $priority)
                        <option value="{{ $priority }}" @selected(old('priority', $isEdit ? $materialRequirement->priority : 'Normal') === $priority)>{{ $priority }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </section>

    <x-material-entry :units="$units" :can-add-products="$canAddProducts" />

    <x-material-entry-list title="Materials in this requirement" />

    <label class="mb-4 block"><span class="{{ $labelClass }}">General remarks</span>
        <textarea name="remarks" rows="2" maxlength="3000" placeholder="Optional" class="w-full rounded-lg border-gray-300 text-sm shadow-sm">{{ old('remarks', $isEdit ? $materialRequirement->remarks : '') }}</textarea>
    </label>

    <div class="flex flex-wrap justify-end gap-2">
        <a href="{{ $isEdit ? route('material-requirements.show', $materialRequirement) : route('material-requirements.index') }}" class="btn btn-secondary min-h-11">Cancel</a>
        <button type="submit" class="btn btn-secondary min-h-11 flex-1 sm:flex-none">{{ $isEdit ? 'Update draft' : 'Save draft' }}</button>
        @if(auth()->user()->hasPermission('material_required.create'))
            <button type="submit" name="submit_now" value="1" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Save &amp; submit for approval</button>
        @endif
    </div>

    <script type="application/json" id="entry-form-data">@json(['items' => $formItems, 'recent' => $recentItems])</script>
</form>

@if($canAddProducts)
    <x-product-quick-add :units="$units"
        :needs-approval="! auth()->user()->hasPermission('materials.manage') && ! auth()->user()->hasPermission('material_types.approve')" />
@endif
