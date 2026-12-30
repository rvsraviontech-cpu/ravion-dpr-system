{{-- Sizes, grades, brands and specifications of a product. Place it outside other forms. --}}
@props(['product', 'options'])

@php
    $groups = [
        'variant' => ['Sub items & sizes', 'No sub items or sizes yet.'],
        'grade' => ['Grades', 'No grades yet.'],
        'brand' => ['Brands', 'No brands yet.'],
        'specification' => ['Additional specifications', 'No additional specifications yet.'],
    ];
    $placeholders = ['grade' => 'e.g. 53 Grade, Fe 550', 'brand' => 'e.g. UltraTech', 'specification' => 'e.g. ISI marked'];
    $inputClass = 'min-w-0 flex-1 rounded-lg border-gray-300 px-2.5 py-2 text-sm';
@endphp

<section id="product-options" data-product-options
         data-url="{{ route('materials.product-options.store', $product) }}"
         data-brands-url="{{ route('materials.brand-names') }}"
         {{ $attributes->merge(['class' => 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm']) }}>
    <h2 class="text-lg font-bold text-gray-900">Sizes, grades, brands and specifications</h2>
    <p class="mt-1 text-sm text-gray-500">Type a name and press Enter. Each one is saved immediately and can be chosen in Material Required.</p>
    <p data-panel-message role="status" class="mt-2 min-h-5 text-sm"></p>
    <script type="application/json" data-panel-options>@json($options)</script>

    <div class="mt-2 grid gap-4 md:grid-cols-2">
        @foreach($groups as $type => [$title, $empty])
            <div data-type="{{ $type }}" class="flex min-w-0 flex-col rounded-lg border border-gray-200">
                <h3 class="flex items-center justify-between border-b border-gray-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-gray-900">
                    {{ $title }} <span data-count class="text-xs font-normal text-gray-500">0</span>
                </h3>
                <div class="flex flex-wrap gap-2 border-b border-gray-200 p-3">
                    @if($type === 'variant')
                        <input name="sub_item" maxlength="100" aria-label="Sub item" placeholder="Sub item, e.g. Red" class="{{ $inputClass }} basis-32">
                        <input name="size" maxlength="150" aria-label="Size" placeholder="Size, e.g. 12 mm" class="{{ $inputClass }} basis-28">
                    @else
                        <input name="name" maxlength="255" aria-label="New {{ $type }}" placeholder="{{ $placeholders[$type] }}" class="{{ $inputClass }}">
                    @endif
                    <button type="button" data-save class="btn btn-primary">Add</button>
                    <button type="button" data-cancel hidden class="btn btn-secondary">Cancel</button>
                </div>
                <ul data-list class="max-h-56 overflow-y-auto"></ul>
                <p data-empty class="px-3 py-3 text-sm text-gray-500">{{ $empty }}</p>
            </div>
        @endforeach
    </div>
</section>
