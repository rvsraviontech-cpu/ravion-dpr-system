@extends('layouts.app')

@section('content')

@php
    $inputClass = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 sm:py-2.5 sm:text-sm';
    $labelClass = 'mb-1.5 block text-sm font-semibold text-gray-700';

    $poDefaultItems = collect();
    if (!empty($selectedPurchaseOrder)) {
        foreach ($selectedPurchaseOrder->items as $poItem) {
            foreach ($poItem->allocations as $allocation) {
                $pending = max(0, round(
                    (float) $allocation->allocated_quantity
                    - ((float) $allocation->received_quantity + (float) $allocation->short_quantity),
                    3
                ));
                if ($pending <= 0) continue;

                $poDefaultItems->push([
                    'entry_mode' => 'existing',
                    'purchase_order_item_id' => $poItem->id,
                    'purchase_order_item_allocation_id' => $allocation->id,
                    'material_type_id' => $poItem->material_type_id,
                    'material_variant_id' => $poItem->material_variant_id,
                    'brand_master_id' => $poItem->brand_master_id,
                    'material_specification_id' => $poItem->material_specification_id,
                    'material_grade_id' => $poItem->material_grade_id,
                    'quantity_received' => '',
                    'accepted_quantity' => '',
                    'short_quantity' => 0,
                    'damaged_quantity' => 0,
                    'rejected_quantity' => 0,
                    'unit_master_id' => $poItem->unit_master_id,
                    'purpose_used_for' => '',
                    'remarks' => '',
                    'po_ordered_quantity' => $poItem->ordered_quantity,
                    'po_previously_accounted' => round((float) $allocation->received_quantity + (float) $allocation->short_quantity, 3),
                    'po_pending_quantity' => $pending,
                    'rate' => $poItem->rate,
                    'discount_amount' => $poItem->discount_amount,
                    'tax_percent' => $poItem->tax_percent,
                    'tax_amount' => null,
                    'line_amount' => null,
                ]);
            }
        }
    }

    $oldItems = old('items', $poDefaultItems->isNotEmpty() ? $poDefaultItems->all() : [[
        'entry_mode' => 'existing',
        'purchase_order_item_id' => '',
        'purchase_order_item_allocation_id' => '',
        'material_type_id' => '',
        'material_variant_id' => '',
        'brand_master_id' => '',
        'material_specification_id' => '',
        'material_grade_id' => '',
        'temporary_material_name' => '',
        'temporary_brand' => '',
        'temporary_specification' => '',
        'temporary_grade' => '',
        'temporary_classification_notes' => '',
        'quantity_received' => '',
        'accepted_quantity' => '',
        'short_quantity' => 0,
        'damaged_quantity' => 0,
        'rejected_quantity' => 0,
        'unit_master_id' => '',
        'purpose_used_for' => '',
        'remarks' => '',
    ]]);

    $oldPhotos = old('photos', [[
        'photo_type' => 'Material Photo',
        'caption' => '',
        'item_index' => '',
    ]]);

    $materialTypeOptionsForJs = $materialTypes->map(fn ($type) => [
        'id' => $type->id,
        'name' => $type->material_type_name,
        'group' => $type->material_group,
        'unit_id' => $type->unit_master_id,
        'unit_name' => optional($type->unit)->unit_name,
        'search' => strtolower(collect([
            $type->material_type_name,
            $type->material_group,
            $brands->where('material_type_id', $type->id)->pluck('brand_name')->implode(' '),
            $specifications->where('material_type_id', $type->id)->pluck('specification_name')->implode(' '),
            $grades->where('material_type_id', $type->id)->pluck('grade_name')->implode(' '),
        ])->filter()->implode(' ')),
    ])->values();

    $brandOptionsForJs = $brands->map(fn ($brand) => [
        'id' => $brand->id, 'name' => $brand->brand_name, 'material_type_id' => $brand->material_type_id,
    ])->values();

    $specificationOptionsForJs = $specifications->map(fn ($specification) => [
        'id' => $specification->id, 'name' => $specification->specification_name, 'material_type_id' => $specification->material_type_id,
    ])->values();

    $gradeOptionsForJs = $grades->map(fn ($grade) => [
        'id' => $grade->id, 'name' => $grade->grade_name, 'material_type_id' => $grade->material_type_id,
    ])->values();

    $unitOptionsForJs = $units->map(fn ($unit) => [
        'id' => $unit->id, 'name' => $unit->unit_name,
    ])->values();
@endphp

<div class="mx-auto max-w-full">
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 sm:text-3xl">Add Material Receipt</h1>
            <p class="mt-1 text-gray-500">Enter what physically arrived at site. No activity or work-package classification is required.</p>
        </div>
        <a href="{{ route('material-received.index') }}"
           class="inline-flex w-full items-center justify-center rounded-lg px-5 py-3 font-semibold sm:w-auto sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Back</a>
    </div>

    @if(session('error'))
        <div class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-700">{{ session('error') }}</div>
    @endif

    @if($errors->any())
        <div class="mb-5 rounded-lg border border-red-300 bg-red-50 p-4 text-red-700">
            <p class="mb-2 font-semibold">Please correct the following:</p>
            <ul class="ml-5 list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('material-received.store') }}" id="material-receipt-form" enctype="multipart/form-data">
        @csrf
        @include('material-received.partials.delivery-information')
        @include('material-received.partials.material-items')
        @include('material-received.partials.material-photos')

        <div class="ravion-save-bar sticky bottom-[68px] z-30 mt-6 grid grid-cols-1 gap-3 border-t border-gray-200 bg-white/95 py-3 backdrop-blur sm:flex sm:flex-wrap lg:static lg:border-0 lg:bg-transparent lg:py-0">
            <button type="submit" class="w-full rounded-xl px-7 py-3.5 font-semibold shadow-sm sm:w-auto sm:py-3 bg-brand text-white hover:bg-brand-hover">Save Material Receipt</button>
            <a href="{{ route('material-received.index') }}" class="w-full rounded-xl px-7 py-3.5 text-center font-semibold sm:w-auto sm:py-3 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancel</a>
        </div>
    </form>
</div>

@include('material-received.partials.javascript')
@endsection
