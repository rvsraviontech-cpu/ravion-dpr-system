@props(['units', 'canAddProducts' => false, 'title' => 'Add material', 'quantityLabel' => 'Quantity', 'showDetails' => true, 'showProblems' => false])
@php
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $optionLabels = ['variant' => 'Size', 'grade' => 'Grade', 'brand' => 'Brand', 'specification' => 'Specification'];
@endphp

{{-- Behaviour is in resources/js/material-entry.js. The form also needs x-material-entry-list,
     the #entry-form-data script and, with canAddProducts, x-product-quick-add after it. --}}
<section {{ $attributes->class('mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5') }} id="material-entry" aria-labelledby="material-entry-title">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 id="material-entry-title" class="text-lg font-bold text-gray-900">{{ $title }}</h2>
        @if($canAddProducts)
            <button type="button" id="new-product" class="btn btn-secondary">+ New product</button>
        @endif
    </div>

    {{-- The categories narrow the search beside them; the search also works on its own. --}}
    <div class="grid gap-3 lg:grid-cols-[minmax(0,9fr)_minmax(0,5fr)]">
        <div id="entry-categories" data-keeps-results>
            <x-category-picker :autofill="false" class="max-sm:grid-cols-2 max-sm:[&>label:last-child]:col-span-2" />
            <button type="button" id="clear-categories" hidden class="mt-1 py-1 text-xs font-semibold text-accent hover:underline">Clear categories</button>
        </div>
        <x-rds.product-selector name="entry_product_id" label="Product" placeholder="Search, e.g. cement"
                                catalogue-only="true" :can-create="$canAddProducts" results-class="left-0 lg:left-auto lg:right-0" />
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
            <label><span class="{{ $labelClass }}">{{ $quantityLabel }} <span class="text-red-600">*</span></span>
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
            @if($showDetails)
                <label><span class="{{ $labelClass }}">Other details</span>
                    <input type="text" id="entry_details" maxlength="500" placeholder="Optional" class="{{ $inputClass }}">
                </label>
            @endif
            <label><span class="{{ $labelClass }}">Remarks</span>
                <input type="text" id="entry_remarks" maxlength="1000" placeholder="Optional" class="{{ $inputClass }}">
            </label>
        </div>

        @if($showProblems)
            <details id="entry-problem" class="mt-3">
                <summary class="inline-block cursor-pointer py-1 text-sm font-semibold text-accent">Damaged, rejected or short?</summary>
                <div class="mt-2 grid grid-cols-3 gap-3 lg:max-w-xl">
                    <label><span class="{{ $labelClass }}">Damaged</span>
                        <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-extra="damaged_quantity" data-word="damaged" data-part class="{{ $inputClass }} text-right">
                    </label>
                    <label><span class="{{ $labelClass }}">Rejected</span>
                        <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-extra="rejected_quantity" data-word="rejected" data-part class="{{ $inputClass }} text-right">
                    </label>
                    <label><span class="{{ $labelClass }}">Short</span>
                        <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-extra="short_quantity" data-word="short" class="{{ $inputClass }} text-right">
                    </label>
                </div>
                <p class="mt-1 text-xs text-gray-600">Damaged and rejected are part of the received quantity and do not go into stock. Short is what the challan says but did not come.</p>
            </details>
        @endif

        <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
            <button type="button" id="cancel-item" class="btn btn-secondary min-h-11">Cancel</button>
            <button type="button" id="add-item" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Add to list</button>
        </div>
    </div>

    <p id="entry-message" role="status" class="mt-3 text-sm" hidden></p>
</section>
