{{-- Trade > Main > Sub Category. resources/js/product-api.js fills the lists. --}}
@props(['path' => null, 'name' => null, 'autofill' => true])

@php($selectClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm font-normal disabled:bg-gray-50 disabled:text-gray-400')

<div {{ $attributes->merge(['class' => 'grid gap-3 sm:grid-cols-3']) }}
     @if($autofill)
         data-category-picker="{{ route('materials.bible-catalogue') }}"
         data-trade="{{ $path?->trade_id }}" data-main="{{ $path?->main_id }}" data-sub="{{ $path?->sub_id }}"
     @endif>
    @foreach(['trade' => 'Trade category', 'main' => 'Main category', 'sub' => 'Sub category'] as $level => $label)
        <label class="min-w-0 text-sm font-semibold text-gray-700">
            <span class="mb-1 block">{{ $label }}</span>
            <select data-category="{{ $level }}" class="{{ $selectClass }}"
                    @if($level === 'sub' && $name) name="{{ $name }}" @endif>
                <option value="">Select</option>
            </select>
        </label>
    @endforeach
</div>
