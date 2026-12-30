@php
    $isEdit = isset($materialRequirement);
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    // An engineer on one site does not have to select it every time.
    $projectId = old('project_id', $isEdit ? $materialRequirement->project_id : ($projects->count() === 1 ? $projects->first()->id : ''));
    $optionLabels = ['variant' => 'Size', 'grade' => 'Grade', 'brand' => 'Brand', 'specification' => 'Specification'];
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

{{-- Behaviour is in resources/js/material-requirement-form.js --}}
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
                <select name="project_block_id" id="project_block_id" class="{{ $inputClass }}">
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

    <section class="{{ $cardClass }}" id="material-entry" aria-labelledby="material-entry-title">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="material-entry-title" class="text-lg font-bold text-gray-900">Add material</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" id="toggle-browse" aria-expanded="false" aria-controls="browse-categories" class="btn btn-secondary">Browse by category</button>
                @if($canAddProducts)
                    <button type="button" id="new-product" class="btn btn-secondary">+ New product</button>
                @endif
            </div>
        </div>

        <x-rds.product-selector name="entry_product_id" :label="null" placeholder="Type a material or size, e.g. cement or 12mm TMT"
                                catalogue-only="true" :can-create="$canAddProducts" />

        <div id="browse-categories" hidden class="mt-3 rounded-lg border border-gray-200 bg-slate-50 p-3">
            <x-category-picker :autofill="false" />
            <label class="mt-3 block"><span class="{{ $labelClass }}">Product</span>
                <select id="entry_browse_product" class="{{ $inputClass }}" disabled><option value="">Select sub category first</option></select>
            </label>
        </div>

        <div id="recent-materials" hidden class="mt-3 flex flex-wrap items-center gap-2">
            <span class="text-sm text-gray-600">Used recently:</span>
        </div>

        <div id="selected-product" hidden class="mt-4 border-t border-gray-200 pt-4">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h3 id="selected-product-name" class="min-w-0 break-words text-base font-bold text-gray-900"></h3>
                <span id="selected-product-waiting" hidden class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">New, waiting for approval</span>
                <span id="editing-badge" hidden class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800">Editing item</span>
            </div>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <label id="sub-item-field"><span class="{{ $labelClass }}">Sub item</span>
                    <select id="entry_sub_item" class="{{ $inputClass }}"></select>
                </label>
                @foreach($optionLabels as $type => $label)
                    <div data-option-field="{{ $type }}">
                        <div class="mb-1 flex items-baseline justify-between gap-2">
                            <label for="entry_{{ $type }}" class="text-sm font-semibold text-gray-700">{{ $label }}@if($type === 'variant') <span class="text-red-600">*</span>@endif</label>
                            @if($canAddProducts)
                                <button type="button" data-add-option="{{ $type }}" class="-my-2 whitespace-nowrap py-2 text-xs font-semibold text-accent hover:underline" aria-label="Add new {{ strtolower($label) }}">+ New</button>
                            @endif
                        </div>
                        <select id="entry_{{ $type }}" class="{{ $inputClass }}"></select>
                    </div>
                @endforeach
            </div>

            @if($canAddProducts)
                <div id="empty-options" class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="text-sm text-gray-600">Add if needed:</span>
                    @foreach($optionLabels as $type => $label)
                        <button type="button" data-add-option="{{ $type }}" data-when-empty class="rounded-full border border-dashed border-gray-400 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:border-accent hover:text-accent">+ {{ $label }}</button>
                    @endforeach
                </div>
            @endif

            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <label><span class="{{ $labelClass }}">Quantity <span class="text-red-600">*</span></span>
                    <input type="number" inputmode="decimal" id="entry_quantity" min="0.001" step="0.001" placeholder="0" class="{{ $inputClass }} text-right font-semibold">
                </label>
                <label><span class="{{ $labelClass }}">Unit <span class="text-red-600">*</span></span>
                    <select id="entry_unit" class="{{ $inputClass }}">
                        <option value="">Select unit</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->unit_code ?: $unit->symbol ?: $unit->unit_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="{{ $labelClass }}">Other details</span>
                    <input type="text" id="entry_details" maxlength="500" placeholder="Optional" class="{{ $inputClass }}">
                </label>
                <label><span class="{{ $labelClass }}">Remarks</span>
                    <input type="text" id="entry_remarks" maxlength="1000" placeholder="Optional" class="{{ $inputClass }}">
                </label>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                <button type="button" id="cancel-item" class="btn btn-secondary min-h-11">Cancel</button>
                <button type="button" id="add-item" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Add to list</button>
            </div>
        </div>

        <p id="entry-message" role="status" class="mt-3 text-sm" hidden></p>
    </section>

    <section class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="requirement-list-title">
        <div class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 sm:px-5">
            <h2 id="requirement-list-title" class="text-lg font-bold text-gray-900">Materials in this requirement</h2>
            <span id="item-count" class="shrink-0 whitespace-nowrap rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">0</span>
        </div>
        <div id="requirement-items" class="divide-y divide-gray-100"></div>
        <p id="no-items" class="px-5 py-8 text-center text-sm text-gray-500">Nothing added yet. Search for a material above.</p>
        <div id="item-inputs"></div>
    </section>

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

    <script type="application/json" id="requirement-form-data">@json(['items' => $formItems, 'recent' => $recentItems])</script>
</form>

@if($canAddProducts)
    <x-product-quick-add :units="$units"
        :needs-approval="! auth()->user()->hasPermission('materials.manage') && ! auth()->user()->hasPermission('material_types.approve')" />
@endif
