{{-- Window to add a product, size, grade, brand or specification. Place it outside other forms. --}}
@props(['units', 'needsApproval' => true])

@php
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
@endphp

<dialog id="quick-add" aria-labelledby="quick-add-title"
        data-product-url="{{ route('materials.quick-products.store') }}"
        data-option-url="{{ route('materials.product-options.store', ['materialType' => '__PRODUCT__']) }}"
        data-brands-url="{{ route('materials.brand-names') }}"
        data-search-url="{{ route('materials.product-search') }}"
        data-catalogue-url="{{ route('materials.bible-catalogue') }}"
        class="w-[min(42rem,calc(100vw-1.5rem))] rounded-xl border border-gray-200 p-0 text-gray-800 shadow-2xl backdrop:bg-gray-900/50">
    <div class="flex max-h-[85vh] flex-col">
        <div class="flex items-start justify-between gap-3 border-b border-gray-200 px-5 py-4">
            <div class="min-w-0">
                <h2 id="quick-add-title" class="text-lg font-bold text-gray-900"></h2>
                <p data-for-product class="break-words text-sm text-gray-500"></p>
            </div>
            <button type="button" data-close class="btn btn-secondary px-3" aria-label="Close">Close</button>
        </div>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
            <div data-show="product" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="sm:col-span-2"><span class="{{ $labelClass }}">Product name <span class="text-red-600">*</span></span>
                        <input name="product_name" maxlength="255" autocomplete="off" class="{{ $inputClass }}" placeholder="e.g. Waterproof cement paint">
                    </label>
                    <label><span class="{{ $labelClass }}">Unit <span class="text-red-600">*</span></span>
                        <select name="unit_master_id" class="{{ $inputClass }}">
                            <option value="">Select unit</option>
                            @foreach($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->unit_code ?: $unit->symbol ?: $unit->unit_name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div data-similar hidden class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                    <p class="mb-2 text-sm text-amber-900">Is it one of these? Tap to use it.</p>
                    <div data-similar-list class="flex flex-wrap gap-2"></div>
                </div>
                <div>
                    <p class="mb-2 text-sm text-gray-600">Category{{ $needsApproval ? ': select it if you know it. PMO will fill it in otherwise.' : '' }}</p>
                    <x-category-picker :autofill="false" data-quick-category />
                </div>
                <p class="border-t border-gray-100 pt-3 text-sm text-gray-600">Fill these only if the product has them.</p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach([
                    'sub_item' => ['product variant', 'Sub item', 100, 'e.g. Red, Heavy duty'],
                    'size' => ['product variant', 'Size', 150, 'e.g. 12 mm, 4 ft x 8 ft'],
                    'grade' => ['product grade', 'Grade', 255, 'e.g. 53 Grade, Fe 550'],
                    'brand' => ['product brand', 'Brand', 255, 'e.g. UltraTech'],
                    'specification' => ['product specification', 'Additional specification', 255, 'e.g. ISI marked'],
                ] as $name => [$modes, $label, $max, $placeholder])
                    <label data-show="{{ $modes }}"><span class="{{ $labelClass }}">{{ $label }}</span>
                        <input name="{{ $name }}" maxlength="{{ $max }}" autocomplete="off" class="{{ $inputClass }}" placeholder="{{ $placeholder }}">
                    </label>
                @endforeach
            </div>
        </div>

        <div class="border-t border-gray-200 px-5 py-4">
            <p data-error role="alert" hidden class="mb-3 text-sm font-medium text-red-700"></p>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="min-w-0 flex-1 text-xs text-gray-500">{{ $needsApproval ? 'You can use it straight away. Admin and PMO get an alert to check it.' : '' }}</p>
                <button type="button" data-save class="btn btn-primary min-h-11">Add and select</button>
            </div>
        </div>
    </div>
</dialog>
