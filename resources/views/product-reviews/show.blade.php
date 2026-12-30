@extends('layouts.app')

@section('content')
@php
    $isProduct = $review->entry_type === 'product';
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
@endphp
<div class="mx-auto max-w-5xl space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $review->entry_name }}</h1>
            <p class="mt-1 text-sm text-gray-500">
                {{ $review->type_label }}{{ $isProduct ? '' : ' for '.$product->material_type_name }}
                added by {{ $review->requester?->name ?? 'a former user' }} on {{ $review->created_at->format('d M Y, h:i A') }}{{ $review->project ? ' for '.$review->project->project_name : '' }}
            </p>
        </div>
        <a href="{{ route('product-reviews.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if($errors->any())
        <div class="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @unless($review->isPending())
        <div class="rounded-lg border border-gray-200 bg-white p-4 text-sm text-gray-800">
            {{ $review->outcome }}. Reviewed by {{ $review->reviewer?->name ?? '-' }} on {{ $review->reviewed_at?->format('d M Y, h:i A') }}.
        </div>
    @endunless

    @if($review->isPending())
        <form method="POST" action="{{ route('product-reviews.approve', $review) }}" class="{{ $cardClass }}">
            @csrf
            <h2 class="text-lg font-bold text-gray-900">Check and approve</h2>
            <p class="mb-4 mt-1 text-sm text-gray-500">Correct anything that is wrong, then approve.</p>

            @if($isProduct)
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="sm:col-span-2"><span class="{{ $labelClass }}">Product name</span>
                        <input name="name" maxlength="255" required value="{{ old('name', $product->material_type_name) }}" class="{{ $inputClass }}">
                    </label>
                    <label><span class="{{ $labelClass }}">Default unit</span>
                        <select name="unit_master_id" required class="{{ $inputClass }}">
                            @foreach($units as $unit)
                                <option value="{{ $unit->id }}" @selected((int) old('unit_master_id', $product->unit_master_id) === $unit->id)>{{ $unit->unit_name }}{{ $unit->unit_code ? " ({$unit->unit_code})" : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <x-category-picker :path="$paths->first()" name="sub_category_id" class="mt-3" />
                @if($paths->isEmpty())
                    <p class="mt-2 text-sm text-amber-700">The engineer did not select a category. Please select one.</p>
                @endif
            @elseif($review->entry_type === 'variant')
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span class="{{ $labelClass }}">Sub item</span>
                        <input name="sub_item" maxlength="100" value="{{ old('sub_item', $entry['sub_item'] ?? '') }}" class="{{ $inputClass }}">
                    </label>
                    <label><span class="{{ $labelClass }}">Size</span>
                        <input name="size" maxlength="150" value="{{ old('size', $entry['size'] ?? '') }}" class="{{ $inputClass }}">
                    </label>
                </div>
            @else
                <label class="block max-w-md"><span class="{{ $labelClass }}">{{ $review->type_label }}</span>
                    <input name="name" maxlength="255" required value="{{ old('name', $entry['name'] ?? $review->entry_name) }}" class="{{ $inputClass }}"
                           @if($review->entry_type === 'brand') data-brand-names="{{ route('materials.brand-names') }}" @endif>
                </label>
            @endif
            @unless($isProduct)
                <p class="mt-2 text-xs text-gray-500">If {{ $product->material_type_name }} already has one with the corrected name, the two are joined.</p>
            @endunless

            <div class="mt-5 flex flex-wrap gap-2">
                <button class="btn btn-success">Approve</button>
                <button form="reject-review" class="btn btn-danger" onclick="return confirm('Reject this entry? Nobody will be able to choose it any more, and the engineer will be told.')">Reject</button>
            </div>
        </form>
        <form id="reject-review" method="POST" action="{{ route('product-reviews.reject', $review) }}">@csrf</form>

        @if($isProduct)
            <x-product-options :product="$product" :options="$options" />

            @if($review->is_new)
                <form method="POST" action="{{ route('product-reviews.join', $review) }}" class="{{ $cardClass }}" id="join-form">
                    @csrf
                    <h2 class="text-lg font-bold text-gray-900">Same as an existing product?</h2>
                    <p class="mb-4 mt-1 text-sm text-gray-500">Select that product. The engineer's requirement, sizes, grades and brands move to it, and this entry is closed.</p>

                    @if($similar->isNotEmpty())
                        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
                            <span class="text-gray-600">Similar names:</span>
                            @foreach($similar as $match)
                                <button type="button" data-join-with='@json(['id' => $match->id, 'name' => $match->material_type_name])'
                                        class="rounded-full border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-800 hover:border-accent hover:bg-blue-50">{{ $match->material_type_name }}</button>
                            @endforeach
                        </div>
                    @endif

                    <x-rds.product-selector name="target_id" label="Existing product" placeholder="Search the Product Master" catalogue-only="true" />
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label><span class="{{ $labelClass }}">Sub item (optional)</span>
                            <input name="sub_item" maxlength="100" value="{{ old('sub_item') }}" class="{{ $inputClass }}">
                        </label>
                        <label><span class="{{ $labelClass }}">Size (optional)</span>
                            <input name="size" maxlength="150" value="{{ old('size') }}" class="{{ $inputClass }}" placeholder="If the name was really a size, e.g. 16 mm">
                        </label>
                    </div>
                    <button class="btn btn-primary mt-4">Join with this product</button>
                </form>
                <script>
                    document.querySelectorAll('[data-join-with]').forEach(button => button.addEventListener('click', () => {
                        const root = document.querySelector('#join-form [x-data]');
                        window.Alpine.$data(root).selectProduct(JSON.parse(button.dataset.joinWith));
                    }));
                </script>
            @endif
        @endif
    @endif

    <section class="{{ $cardClass }}">
        <h2 class="mb-3 text-lg font-bold text-gray-900">Used in requirements</h2>
        <div class="overflow-x-auto">
            <table class="sheet">
                <thead><tr><th scope="col">Requirement</th><th scope="col">Project</th><th scope="col">Status</th><th scope="col" class="sheet-num">Quantity</th></tr></thead>
                <tbody>
                    @forelse($usedIn as $item)
                        <tr>
                            <td><a class="text-accent hover:underline" href="{{ route('material-requirements.show', $item->material_requirement_id) }}">MR-{{ str_pad($item->material_requirement_id, 4, '0', STR_PAD_LEFT) }}</a></td>
                            <td>{{ $item->materialRequirement?->project?->project_name ?? '-' }}</td>
                            <td>{{ $item->materialRequirement?->status ?? '-' }}</td>
                            <td class="sheet-num">{{ formatQuantity($item->required_quantity) }} {{ $item->unit_label }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="sheet-mid text-gray-500">Not used in a saved requirement yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
