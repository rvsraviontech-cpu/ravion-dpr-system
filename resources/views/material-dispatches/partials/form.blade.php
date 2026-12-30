@php
    use App\Models\MaterialDispatch;

    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    $value = fn (string $field, $default = null) => old($field, $materialDispatch?->{$field} ?? $default);
    $sourceType = $value('source_type', MaterialDispatch::SOURCE_HEAD_OFFICE);
    $sources = [
        MaterialDispatch::SOURCE_HEAD_OFFICE => ['Head Office', 'Ravion Head Office'],
        MaterialDispatch::SOURCE_WAREHOUSE => ['Warehouse', 'Warehouse'],
        MaterialDispatch::SOURCE_SITE => ['Another site', ''],
    ];
    $transport = [
        'vehicle_number' => 'Vehicle number', 'driver_name' => 'Driver', 'driver_mobile' => 'Driver mobile', 'challan_number' => 'Challan number',
        'transport_mode' => 'Transport mode', 'transporter_name' => 'Transporter', 'reference_number' => 'Reference number',
    ];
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

{{-- Behaviour is in resources/js/material-dispatch-form.js and material-entry.js --}}
<form method="POST" id="material-dispatch-form"
      action="{{ $materialDispatch ? route('material-dispatches.update', $materialDispatch) : route('material-dispatches.store') }}"
      data-dispatch="{{ $materialDispatch?->id }}"
      data-requirements-url="{{ route('material-dispatches.approved-requirement-items') }}"
      data-stock-url="{{ route('material-dispatches.site-stock', ['project' => '__PROJECT__']) }}"
      data-product-url="{{ route('materials.product-dependencies', ['materialType' => '__PRODUCT__']) }}"
      data-catalogue-url="{{ route('materials.bible-catalogue') }}">
    @csrf
    @if($materialDispatch) @method('PUT') @endif

    <section class="{{ $cardClass }}">
        <div class="grid gap-4 lg:grid-cols-2">
            <div>
                <fieldset>
                    <legend class="{{ $labelClass }}">Sent from <span class="text-red-600">*</span></legend>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach($sources as $key => [$label, $default])
                            <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border border-gray-300 px-2 text-center text-sm font-semibold text-gray-700 has-[:checked]:border-brand has-[:checked]:bg-brand has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
                                <input type="radio" name="source_type" value="{{ $key }}" class="sr-only" @if($default) data-default-from="{{ $default }}" @endif @checked($sourceType === $key)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label id="dispatch-from-field" class="mt-3 block"><span class="{{ $labelClass }}">Name of the place <span class="text-red-600">*</span></span>
                    <input type="text" name="dispatch_from" id="dispatch_from" maxlength="255" value="{{ $value('dispatch_from', $sources[$sourceType][1] ?? '') }}" class="{{ $inputClass }}">
                </label>
                <label id="source-site-field" class="mt-3 block" hidden><span class="{{ $labelClass }}">Sending site <span class="text-red-600">*</span></span>
                    <select name="source_project_id" id="source_project_id" class="{{ $inputClass }}">
                        <option value="">Select site</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) $value('source_project_id') === (string) $project->id)>{{ $project->project_name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="grid grid-cols-2 content-start gap-3">
                <label class="col-span-2"><span class="{{ $labelClass }}">To site <span class="text-red-600">*</span></span>
                    <select name="project_id" id="project_id" class="{{ $inputClass }}" required>
                        <option value="">Select site</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" data-location="{{ $project->location }}" @selected((string) $value('project_id') === (string) $project->id)>{{ $project->project_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="{{ $labelClass }}">Dispatch date <span class="text-red-600">*</span></span>
                    <input type="date" name="dispatch_date" required class="{{ $inputClass }}"
                           value="{{ old('dispatch_date', $materialDispatch?->dispatch_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}">
                </label>
                <label><span class="{{ $labelClass }}">Expected at site</span>
                    <input type="date" name="expected_delivery_date" class="{{ $inputClass }}"
                           value="{{ old('expected_delivery_date', $materialDispatch?->expected_delivery_date?->format('Y-m-d')) }}">
                </label>
            </div>
        </div>
    </section>

    @foreach(['needed' => ['Still needed at the site', 'From its approved requirements, less what is ordered or already on the way.'], 'stock' => ['In stock at the sending site', 'It leaves the stock of that site when you tap Dispatch Materials.']] as $key => [$title, $text])
        <section id="{{ $key }}-section" hidden class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="{{ $key }}-title">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 sm:px-5">
                <div>
                    <h2 id="{{ $key }}-title" class="text-lg font-bold text-gray-900">{{ $title }}</h2>
                    <p class="text-sm text-gray-600">{{ $text }}</p>
                </div>
                @if($key === 'stock')
                    <input type="search" id="stock-search" hidden placeholder="Search stock" aria-label="Search stock" class="h-10 w-full rounded-lg border-gray-300 text-sm sm:w-56">
                @endif
            </div>
            <div id="{{ $key }}-list" class="max-h-96 divide-y divide-gray-100 overflow-y-auto"></div>
            <p id="{{ $key }}-empty" role="status" class="px-5 py-5 text-sm text-gray-600"></p>
        </section>
    @endforeach

    <x-material-entry :units="$units" :can-add-products="$canAddProducts" title="Add other material" />

    <x-material-entry-list title="Materials in this dispatch" empty="Nothing added yet." />

    <section class="{{ $cardClass }}" aria-labelledby="transport-title">
        <h2 id="transport-title" class="mb-3 text-lg font-bold text-gray-900">Vehicle and challan</h2>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach($transport as $field => $label)
                <label><span class="{{ $labelClass }}">{{ $label }}</span>
                    <input type="text" name="{{ $field }}" maxlength="{{ $field === 'driver_mobile' ? 30 : 100 }}" value="{{ $value($field) }}" class="{{ $inputClass }}">
                </label>
            @endforeach
        </div>
        <div class="mt-3 grid gap-3 lg:grid-cols-2">
            @foreach(['dispatch_from_address' => 'Sender address', 'delivery_address' => 'Delivery address', 'dispatch_notes' => 'Notes for the site', 'internal_remarks' => 'Internal remarks'] as $field => $label)
                <label><span class="{{ $labelClass }}">{{ $label }}</span>
                    <textarea name="{{ $field }}" id="{{ $field }}" rows="2" @if($field === 'dispatch_from_address') maxlength="500" @endif placeholder="Optional" class="w-full rounded-lg border-gray-300 text-sm shadow-sm">{{ $value($field) }}</textarea>
                </label>
            @endforeach
        </div>
    </section>

    <div class="flex flex-wrap justify-end gap-2">
        <a href="{{ $materialDispatch ? route('material-dispatches.show', $materialDispatch) : route('material-dispatches.index') }}" class="btn btn-secondary min-h-11">Cancel</a>
        <button type="submit" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Save dispatch</button>
    </div>

    <script type="application/json" id="entry-form-data">@json(['items' => $formItems, 'recent' => $recentItems])</script>
</form>

@if($canAddProducts)
    <x-product-quick-add :units="$units"
        :needs-approval="! auth()->user()->hasPermission('materials.manage') && ! auth()->user()->hasPermission('material_types.approve')" />
@endif
