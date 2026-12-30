@extends('layouts.app')

@section('content')
@php
    use App\Models\MaterialReceived;

    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    $value = fn (string $field) => old($field, $receipt?->{$field});
    $projectId = $source?->project_id
        ?? old('project_id', $receipt?->project_id ?? $chosenProjectId ?? ($projects->count() === 1 ? $projects->first()->id : ''));
    $limited = in_array($type, [MaterialReceived::SOURCE_PURCHASE_ORDER, MaterialReceived::SOURCE_DISPATCH], true);
    $sourceField = [
        MaterialReceived::SOURCE_PURCHASE_ORDER => 'purchase_order_id',
        MaterialReceived::SOURCE_REQUIREMENT => 'material_requirement_id',
        MaterialReceived::SOURCE_DISPATCH => 'material_dispatch_id',
    ][$type] ?? null;
    $from = match ($type) {
        MaterialReceived::SOURCE_PURCHASE_ORDER => $source->vendor_name,
        MaterialReceived::SOURCE_DISPATCH => 'Sent from '.$source->dispatch_from,
        MaterialReceived::SOURCE_REQUIREMENT => 'Material requirement',
        default => 'Direct receipt',
    };
    $moreFields = ['bill_number', 'vehicle_number', 'driver_name', 'storage_location', 'project_block_id', 'project_floor_id', 'project_unit_id'];
    $moreOpen = collect($moreFields)->contains(fn ($field) => filled($value($field)));
    // A dispatch already says which vehicle brought it.
    $fromDispatch = fn (string $field) => $type === MaterialReceived::SOURCE_DISPATCH && ! $receipt ? $source->{$field} : null;
@endphp

<div class="mx-auto max-w-5xl">
    <div class="mb-4 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="break-words text-2xl font-bold text-gray-900">{{ $receipt ? 'Edit '.$receipt->receipt_number : 'Receive Material' }}</h1>
            <p class="mt-1 break-words text-sm text-gray-600">
                @if($sourceNumber)<span class="font-semibold text-brand">{{ $sourceNumber }}</span> · @endif{{ $from }}@if($source) · {{ $source->project?->project_name }}@endif
            </p>
        </div>
        <a href="{{ $receipt ? route('material-received.show', $receipt) : route('material-received.create', array_filter(['project_id' => $projectId])) }}" class="btn btn-secondary">Back</a>
    </div>

    @if($receipt?->return_reason)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            <span class="font-semibold">Sent back by {{ $receipt->returner?->name ?? 'PMO' }}:</span> {{ $receipt->return_reason }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700" role="alert">
            <p class="mb-1 font-semibold">Please correct the following:</p>
            <ul class="ml-5 list-disc">
                @foreach(collect($errors->all())->unique() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
            <p class="mt-2">New photos have to be added again.</p>
        </div>
    @endif

    {{-- Behaviour is in resources/js/material-received-form.js --}}
    <form method="POST" enctype="multipart/form-data" id="material-received-form"
          action="{{ $receipt ? route('material-received.update', $receipt) : route('material-received.store') }}"
          data-product-url="{{ route('materials.product-dependencies', ['materialType' => '__PRODUCT__']) }}"
          data-catalogue-url="{{ route('materials.bible-catalogue') }}">
        @csrf
        @if($receipt) @method('PUT') @endif
        <input type="hidden" name="receipt_source" value="{{ $type }}">

        @if($source)
            <input type="hidden" name="{{ $sourceField }}" value="{{ $source->id }}">
            <input type="hidden" name="project_id" id="project_id" value="{{ $source->project_id }}">

            <section class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="lines-title">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 sm:px-5">
                    <h2 id="lines-title" class="text-lg font-bold text-gray-900">What arrived <span data-line-count class="ml-1 text-sm font-semibold text-gray-500"></span></h2>
                    <button type="button" data-fill-all class="btn btn-secondary">Everything arrived</button>
                </div>

                <div class="divide-y divide-gray-200">
                    @foreach($lines as $index => $line)
                        @php
                            $item = $entered->get($line['id']);
                            $old = fn (string $field, $saved = null) => old("items.$index.$field", $saved);
                            $quantity = fn (string $field) => $old($field, $item && (float) $item->{$field} ? (float) $item->{$field} : '');
                            $lineBrands = $brands->get($line['identity']['material_type_id'], collect());
                            $chosenBrand = $old('brand_master_id', $item?->brand_master_id ?? $line['identity']['brand_master_id']);
                        @endphp
                        <div data-line data-expected="{{ $line['expected'] }}" data-unit="{{ $line['unit_name'] }}" data-name="{{ $line['product_name'] }}" @if($type === MaterialReceived::SOURCE_DISPATCH) data-limited @elseif($limited) data-ordered @endif
                             class="px-4 py-3 data-[entered]:bg-emerald-50/60 sm:px-5">
                            <input type="hidden" name="items[{{ $index }}][id]" value="{{ $item?->id }}">
                            <input type="hidden" name="items[{{ $index }}][source_line_id]" value="{{ $line['id'] }}">

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <div class="min-w-0 flex-1 basis-56">
                                    <p class="break-words font-semibold text-gray-900">{{ $line['product_name'] }}</p>
                                    @if($line['details'] || ($line['brand_name'] && $lineBrands->isEmpty()))
                                        <p class="break-words text-sm text-gray-600">{{ collect([$line['details'], $lineBrands->isEmpty() ? $line['brand_name'] : null])->filter()->implode(' · ') }}</p>
                                    @endif
                                    <p class="text-sm text-gray-600">
                                        Pending <span class="font-semibold text-gray-900">{{ formatQuantity($line['expected']) }} {{ $line['unit_name'] }}</span>
                                        @if($line['total'] - $line['expected'] > 0.0005) of {{ formatQuantity($line['total']) }}@endif
                                        @if($line['requirement_id'] && $type !== MaterialReceived::SOURCE_REQUIREMENT) · for MR-{{ str_pad((string) $line['requirement_id'], 4, '0', STR_PAD_LEFT) }}@endif
                                    </p>
                                </div>

                                @if($lineBrands->isNotEmpty())
                                    <label class="w-full sm:w-44"><span class="sr-only">Brand of {{ $line['product_name'] }}</span>
                                        <select name="items[{{ $index }}][brand_master_id]" class="{{ $inputClass }}">
                                            <option value="">Brand (optional)</option>
                                            @foreach($lineBrands as $brand)
                                                <option value="{{ $brand->id }}" @selected((string) $chosenBrand === (string) $brand->id)>{{ $brand->name }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endif

                                <div class="flex w-full items-center gap-2 sm:w-auto">
                                    <label class="flex min-w-0 flex-1 items-center gap-2"><span class="sr-only">Received quantity of {{ $line['product_name'] }}</span>
                                        <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-received
                                               name="items[{{ $index }}][quantity_received]" value="{{ $quantity('quantity_received') }}"
                                               class="h-11 w-full min-w-0 rounded-lg border-gray-300 text-right text-base font-semibold shadow-sm sm:w-32">
                                        <span class="w-12 shrink-0 text-sm font-semibold text-gray-700">{{ $line['unit_name'] }}</span>
                                    </label>
                                    <button type="button" data-fill class="btn btn-secondary min-h-11" aria-label="All of {{ $line['product_name'] }} arrived">All</button>
                                </div>
                            </div>

                            <details class="mt-1">
                                <summary class="inline-block cursor-pointer py-1.5 text-sm font-semibold text-accent">Damaged, rejected or short?</summary>
                                <div class="mt-1 grid grid-cols-3 gap-3 sm:max-w-xl">
                                    @foreach(['damaged' => 'Damaged', 'rejected' => 'Rejected', 'short' => 'Short'] as $name => $label)
                                        <label><span class="{{ $labelClass }}">{{ $label }}</span>
                                            <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-quantity="{{ $name }}"
                                                   name="items[{{ $index }}][{{ $name }}_quantity]" value="{{ $quantity($name.'_quantity') }}" class="{{ $inputClass }} text-right">
                                        </label>
                                    @endforeach
                                </div>
                                <p class="mt-1 text-xs text-gray-600">Damaged and rejected are part of the received quantity and do not go into stock. Short means it will not come at all; leave it empty if the rest comes later.</p>
                                <label class="mt-2 block"><span class="{{ $labelClass }}">Remarks</span>
                                    <input type="text" maxlength="1000" name="items[{{ $index }}][remarks]" value="{{ $old('remarks', $item?->remarks) }}" placeholder="What is wrong with it?" class="{{ $inputClass }}">
                                </label>
                            </details>
                            <p data-result role="status" hidden></p>
                        </div>
                    @endforeach
                </div>
            </section>
        @else
            <section class="{{ $cardClass }}">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span class="{{ $labelClass }}">Project <span class="text-red-600">*</span></span>
                        <select name="project_id" id="project_id" class="{{ $inputClass }}" required>
                            <option value="">Select project</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->project_name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </section>

            <x-material-entry :units="$units" :can-add-products="$canAddProducts" quantity-label="Received" :show-details="false" show-problems />
            <x-material-entry-list title="Materials received" />
            <script type="application/json" id="entry-form-data">@json(['items' => $formItems, 'recent' => $recentItems])</script>
        @endif

        <section class="{{ $cardClass }}" aria-labelledby="photos-title">
            <h2 id="photos-title" class="text-lg font-bold text-gray-900">Photos</h2>
            <p class="mb-3 text-sm text-gray-600">Challan and material photos help PMO and Accounts approve faster.</p>
            <div class="flex flex-wrap gap-2">
                @foreach(['Challan' => 'Challan', 'Material Photo' => 'Material', 'Bill / Invoice' => 'Bill', 'Delivery Vehicle' => 'Vehicle', 'Material Condition' => 'Damage', 'Other' => 'Other'] as $photoType => $label)
                    <button type="button" data-add-photo="{{ $photoType }}" class="btn btn-secondary min-h-11">+ {{ $label }}</button>
                @endforeach
            </div>

            <div data-photo-list class="mt-3 grid grid-cols-2 gap-3 empty:hidden sm:grid-cols-3 lg:grid-cols-4"></div>
            <template data-photo-template>
                <div data-photo class="overflow-hidden rounded-lg border border-gray-200">
                    <img alt="" class="h-32 w-full bg-gray-100 object-cover">
                    <input type="file" accept="image/*" data-name="file" class="hidden">
                    <input type="hidden" data-name="photo_type">
                    <div class="space-y-1.5 p-2">
                        <div class="flex items-center justify-between gap-2">
                            <span data-photo-label class="text-sm font-semibold text-gray-800"></span>
                            <button type="button" data-remove-photo class="py-1 text-sm font-semibold text-red-700">Remove</button>
                        </div>
                        <select data-name="item_index" aria-label="Which material" class="h-9 w-full rounded-lg border-gray-300 py-1 text-xs"></select>
                    </div>
                </div>
            </template>

            @if($receipt?->photos->isNotEmpty())
                <p class="mb-2 mt-4 text-sm font-semibold text-gray-700">Saved photos</p>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach($receipt->photos as $photo)
                        <div data-saved-photo class="overflow-hidden rounded-lg border border-gray-200">
                            <img src="{{ $photo->file_url }}" alt="{{ $photo->photo_type }}" loading="lazy" class="h-32 w-full bg-gray-100 object-cover">
                            <div class="flex items-center justify-between gap-2 p-2 text-sm">
                                <span class="min-w-0 truncate font-semibold text-gray-800">{{ $photo->photo_type }}</span>
                                <label class="flex items-center gap-1.5 text-red-700"><input type="checkbox" name="remove_photo_ids[]" value="{{ $photo->id }}" class="rounded border-gray-300"> Remove</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="{{ $cardClass }}" aria-labelledby="delivery-title">
            <h2 id="delivery-title" class="mb-3 text-lg font-bold text-gray-900">Delivery</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <label><span class="{{ $labelClass }}">Received date <span class="text-red-600">*</span></span>
                    <input type="date" name="received_date" required max="{{ now()->format('Y-m-d') }}"
                           value="{{ old('received_date', $receipt?->received_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" class="{{ $inputClass }}">
                </label>
                <label><span class="{{ $labelClass }}">Challan number</span>
                    <input type="text" name="challan_number" maxlength="255" value="{{ $value('challan_number') ?? $fromDispatch('challan_number') }}" placeholder="Optional" class="{{ $inputClass }}">
                </label>
                @if(! $limited)
                    <label class="col-span-2"><span class="{{ $labelClass }}">Vendor</span>
                        <select name="vendor_id" class="{{ $inputClass }}">
                            <option value="">Select vendor (optional)</option>
                            @foreach($vendors as $vendor)
                                <option value="{{ $vendor->id }}" @selected((string) $value('vendor_id') === (string) $vendor->id)>{{ $vendor->vendor_name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>

            <details class="mt-3" @if($moreOpen) open @endif>
                <summary class="inline-block cursor-pointer py-1.5 text-sm font-semibold text-accent">Vehicle, bill and storage place</summary>
                <div class="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    @foreach(['vehicle_number' => 'Vehicle number', 'driver_name' => 'Driver', 'bill_number' => 'Bill number', 'storage_location' => 'Stored at'] as $field => $label)
                        <label><span class="{{ $labelClass }}">{{ $label }}</span>
                            <input type="text" name="{{ $field }}" maxlength="{{ $field === 'vehicle_number' ? 100 : 255 }}"
                                   value="{{ $value($field) ?? (in_array($field, ['vehicle_number', 'driver_name']) ? $fromDispatch($field) : '') }}" class="{{ $inputClass }}">
                        </label>
                    @endforeach
                    @foreach(['block' => $projectBlocks, 'floor' => $projectFloors, 'unit' => $projectUnits] as $kind => $rows)
                        <label><span class="{{ $labelClass }}">{{ ucfirst($kind) }}</span>
                            <select name="project_{{ $kind }}_id" data-site-field="{{ $kind }}" class="{{ $inputClass }}">
                                <option value="">Select {{ $kind }}</option>
                                @foreach($rows as $row)
                                    <option value="{{ $row->id }}" data-project="{{ $row->project_id }}"
                                            @if($kind !== 'block') data-block="{{ $row->project_block_id }}" @endif
                                            @if($kind === 'unit') data-floor="{{ $row->project_floor_id }}" @endif
                                            @selected((string) $value("project_{$kind}_id") === (string) $row->id)>{{ $row->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
            </details>

            <label class="mt-3 block"><span class="{{ $labelClass }}">Remarks</span>
                <textarea name="remarks" rows="2" maxlength="3000" placeholder="Optional" class="w-full rounded-lg border-gray-300 text-sm shadow-sm">{{ $value('remarks') }}</textarea>
            </label>
        </section>

        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" class="btn btn-secondary min-h-11 flex-1 sm:flex-none">Save draft</button>
            @if(auth()->user()->hasPermission('material_received.create'))
                <button type="submit" name="submit_now" value="1" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Save &amp; submit</button>
            @endif
        </div>
    </form>

    @unless($source)
        @if($canAddProducts)
            <x-product-quick-add :units="$units"
                :needs-approval="! auth()->user()->hasPermission('materials.manage') && ! auth()->user()->hasPermission('material_types.approve')" />
        @endif
    @endunless
</div>
@endsection
