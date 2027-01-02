@extends('layouts.app')

@section('content')

@php
    $statusClasses = match($materialReceived->status) {
        'Approved' => 'bg-green-100 text-green-800',
        'Submitted' => 'bg-blue-100 text-blue-800',
        'Rejected' => 'bg-red-100 text-red-800',
        default => 'bg-yellow-100 text-yellow-800',
    };

    $verificationClasses = function (?string $status): string {
        return match($status) {
            'Approved', 'Verified','Bill Verified' => 'bg-green-100 text-green-800',
            'Rejected' => 'bg-red-100 text-red-800',
            'Submitted', 'Pending' => 'bg-yellow-100 text-yellow-800',
            default => 'bg-gray-100 text-gray-700',
        };
    };

    $hasNewItems = $materialReceived->items->isNotEmpty();
    // More than the purchase order asked for. PMO decides on it when approving.
    $extraItems = $materialReceived->items->filter(fn ($item) => (float) $item->excess_quantity > 0);
    $user = auth()->user();
    $canSubmit = $user->hasPermission('material_received.create');
    $canEdit = $canSubmit || $user->hasPermission('material_received.edit');
    // Everything that tells an item apart from others of the same product.
    $itemDetails = fn ($item) => collect([
        $item->materialVariant?->variant_name,
        $item->specification?->specification_name ?? $item->pendingClassification?->raw_specification,
        $item->grade?->grade_name ?? $item->pendingClassification?->raw_grade,
    ])->filter()->unique()->implode(' · ') ?: '-';
    $requirementNumber = fn ($item) => $item->materialRequirementItem
        ? 'MR-'.str_pad((string) $item->materialRequirementItem->material_requirement_id, 4, '0', STR_PAD_LEFT)
        : null;
    $sourceUrl = match (true) {
        $materialReceived->purchaseOrder && $user->hasPermission('purchase_orders.view') => route('purchase-orders.show', $materialReceived->purchaseOrder),
        $materialReceived->materialDispatch && $user->hasPermission('material_dispatches.view') => route('material-dispatches.show', $materialReceived->materialDispatch),
        $materialReceived->materialRequirement && $user->hasPermission('material_required.view') => route('material-requirements.show', $materialReceived->materialRequirement),
        default => null,
    };

    $canVerifyAccounts = auth()->check()
        && (
            auth()->user()->role?->name === 'Admin'
            || auth()->user()->hasPermission('material_received.accountant_verify')
        );
@endphp

<div class="bright mx-auto max-w-full space-y-5">

    {{-- Page Header --}}
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1>
                    Material Receipt {{ $materialReceived->receipt_number ?: '#' . $materialReceived->id }}
                </h1>

                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusClasses }}">
                    {{ $materialReceived->status }}
                </span>
            </div>

            <p class="mt-1 text-sm text-blue-100">
                {{ collect([
                    $materialReceived->project?->project_name,
                    $materialReceived->vendor?->vendor_name ?? $materialReceived->vendor_name,
                    $materialReceived->received_date?->format('d M Y'),
                ])->filter()->implode('  ·  ') }}
            </p>
        </div>

        <div class="grid grid-cols-2 gap-2 print:hidden sm:flex sm:flex-wrap">

            @if($materialReceived->status === 'Draft' && $canEdit)
                <a href="{{ route('material-received.edit', $materialReceived) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>
            @endif

            @if($materialReceived->status === 'Draft' && $canSubmit)
                <form method="POST" action="{{ route('material-received.submit', $materialReceived) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" onclick="return confirm('Submit this material receipt for approval?')" class="btn btn-primary w-full max-sm:min-h-11">Submit</button>
                </form>
            @endif

            @if($materialReceived->status === 'Submitted' && $user->hasPermission('material_received.approve'))
                <form method="POST" action="{{ route('material-received.approve', $materialReceived) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" onclick="return confirm('Approve this material receipt? The accepted quantities go into stock{{ $extraItems->isNotEmpty() ? ', including what is more than ordered' : '' }}.')" class="btn btn-success w-full max-sm:min-h-11">Approve</button>
                </form>
                <button type="button" class="btn btn-secondary max-sm:min-h-11" onclick="document.getElementById('send-back').showModal()">Send back</button>
            @endif

            @if(
                $materialReceived->status === 'Approved'
                && $materialReceived->accountant_verification_status !== 'Bill Verified'
                && $canVerifyAccounts
                && $showBill
            )
                <a href="#bill" class="btn btn-primary max-sm:min-h-11">Verify Bill</a>
            @elseif(
                $materialReceived->status === 'Approved'
                && $materialReceived->accountant_verification_status !== 'Bill Verified'
                && $canVerifyAccounts
            )
                <form method="POST"
                      action="{{ route('material-received.accountant-verify', $materialReceived) }}">
                    @csrf
                    @method('PATCH')

                    <button type="submit"
                            onclick="return confirm('Confirm that Accounts has verified this supplier bill?')"
                            class="btn btn-primary w-full max-sm:min-h-11">
                        Verify Bill
                    </button>
                </form>
            @endif

            <button type="button"
                    onclick="window.print()"
                    class="btn btn-secondary max-sm:min-h-11">
                Print
            </button>

            <a href="{{ route('material-received.index') }}"
               class="btn btn-secondary max-sm:min-h-11">
                Back
            </a>
        </div>

    </div>

    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->has('return_reason'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-800">{{ $errors->first('return_reason') }}</div>
    @endif

    @if($materialReceived->status === 'Draft' && $materialReceived->return_reason)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            <span class="font-semibold">Sent back by {{ $materialReceived->returner?->name ?? 'PMO' }}{{ $materialReceived->returned_at ? ' on '.$materialReceived->returned_at->format('d M Y, h:i A') : '' }}:</span>
            {{ $materialReceived->return_reason }}
        </div>
    @endif

    @if($sameChallan)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span class="font-semibold">Possible double entry:</span> challan {{ $materialReceived->challan_number }} is also on
            <a href="{{ route('material-received.show', $sameChallan) }}" class="font-semibold underline">{{ $sameChallan->receipt_number ?: '#'.$sameChallan->id }}</a>
            ({{ $sameChallan->status }}, {{ $sameChallan->received_date?->format('d M Y') }}).
        </div>
    @endif

    @if($extraItems->isNotEmpty())
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span class="font-semibold">More than ordered:</span>
            {{ $extraItems->map(fn ($item) => $item->display_name.' '.formatQuantity($item->excess_quantity).' '.($item->unit?->unit_code ?: $item->unit?->unit_name).' extra')->implode(', ') }}.
            @if($materialReceived->status === 'Submitted' && $user->hasPermission('material_received.approve')) Approving accepts the extra as well. Send it back if it should not be kept. @endif
        </div>
    @endif

    {{-- Who has checked it so far --}}
    @php
        $steps = [
            ['Site Engineer', $materialReceived->site_engineer_verification_status, $materialReceived->engineer?->name, $materialReceived->submitted_at],
            ['PMO', $materialReceived->pmo_verification_status, $materialReceived->approver?->name, $materialReceived->approved_at],
            ['Accountant', $materialReceived->accountant_verification_status, $materialReceived->accountantVerifier?->name, $materialReceived->accountant_verified_at],
        ];
    @endphp
    <ol class="grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Verification status">
        @foreach($steps as [$who, $stepStatus, $name, $at])
            @php $done = in_array($stepStatus, ['Verified', 'Approved', 'Bill Verified'], true); @endphp
            <li class="flex items-center gap-3 rounded-xl border bg-white px-4 py-3 shadow-sm {{ $done ? 'border-green-300' : ($stepStatus === 'Rejected' ? 'border-red-300' : 'border-gold') }}">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold {{ $done ? 'bg-green-600 text-white' : ($stepStatus === 'Rejected' ? 'bg-red-600 text-white' : 'bg-gold text-brand') }}" aria-hidden="true">{!! $done ? '&#10003;' : $loop->iteration !!}</span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-2 text-sm font-semibold text-brand">
                        {{ $who }}
                        <span class="rounded-full px-2 py-0.5 text-xs {{ $verificationClasses($stepStatus ?? 'Pending') }}">{{ $stepStatus ?? 'Pending' }}</span>
                    </div>
                    <div class="text-xs text-gray-600">{{ $done ? collect([$name, $at?->format('d M Y, h:i A')])->filter()->implode(', ') : 'Not done yet' }}</div>
                </div>
            </li>
        @endforeach
    </ol>

    {{-- Receipt Information: what is filled in, then the names of what is not --}}
    @php
        $details = collect([
            'Received Through' => $materialReceived->source_label,
            'Against' => $materialReceived->source_number,
            'Sent From' => $materialReceived->materialDispatch?->dispatch_from,
            'Project' => $materialReceived->project?->project_name,
            'Vendor' => $materialReceived->vendor?->vendor_name ?? $materialReceived->vendor_name,
            'Received Date' => $materialReceived->received_date?->format('d M Y'),
            'Received Time' => $materialReceived->received_time ? \Illuminate\Support\Carbon::parse($materialReceived->received_time)->format('h:i A') : null,
            'Block' => $materialReceived->block?->name,
            'Floor' => $materialReceived->floor?->name,
            'Unit' => $materialReceived->projectUnit?->name,
            'Storage Location' => $materialReceived->storage_location,
            'Contractor Supply' => $materialReceived->supplied_by_contractor
                ? collect(['Yes', $materialReceived->contractor?->contractor_name])->filter()->implode(', ') : 'No',
            'Vehicle Number' => $materialReceived->vehicle_number,
            'Driver Name' => $materialReceived->driver_name,
            'Challan Number' => $materialReceived->challan_number,
            'Bill Number' => $materialReceived->bill_number,
            'Material Condition' => $materialReceived->material_condition ?? 'Pending Verification',
            'Created By' => $materialReceived->engineer?->name,
        ]);
        $missing = $details->except(['Against', 'Sent From'])->filter(fn ($value) => blank($value))->keys();
    @endphp
    <section class="panel">
        <h2 class="panel-title">Receipt Information</h2>
        <dl class="sheet-details">
            @foreach($details->reject(fn ($value) => blank($value)) as $label => $value)
                <dt>{{ $label }}</dt>
                <dd>@if($label === 'Against' && $sourceUrl)<a href="{{ $sourceUrl }}" class="font-semibold text-accent hover:underline">{{ $value }}</a>@else{{ $value }}@endif</dd>
            @endforeach
            @if($materialReceived->remarks)
                <dt>Remarks</dt>
                <dd class="sheet-wide whitespace-pre-line">{{ $materialReceived->remarks }}</dd>
            @endif
        </dl>
        @if($missing->isNotEmpty())
            <p class="mt-2 text-xs text-gray-600">Not filled in: {{ $missing->implode(', ') }}</p>
        @endif
    </section>

    @if($showBill && ($canVerifyAccounts || $materialReceived->grand_total !== null))
        @include('material-received._bill')
    @endif

    {{-- Material Items --}}
    <section class="panel">

        <div class="panel-title flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div>
                <h2>
                    Material Items
                </h2>

                <p>
                    {{ $hasNewItems
                        ? $materialReceived->items->count() . ' item(s) recorded under this delivery.'
                        : 'Legacy single-material receipt.' }}
                </p>
            </div>

            <div class="text-sm font-semibold text-gray-700">
                Total Quantity:
                <span class="text-blue-700">
                    {{ formatQuantity($materialReceived->total_quantity_received) }}
                </span>
            </div>
        </div>

        {{-- Mobile Material Items --}}
        <div class="space-y-3 lg:hidden">
            @if($hasNewItems)
                @foreach($materialReceived->items as $index => $item)
                    <article>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wide text-gray-500">
                                    Material {{ $index + 1 }}
                                </div>
                                <div class="mt-1 text-base font-bold text-gray-800">
                                    {{ $item->materialType?->material_type_name
                                        ?? $item->pendingClassification?->raw_material_name
                                        ?? '-' }}
                                </div>

                                @if($item->is_pending_classification)
                                    <div class="mt-2 inline-flex rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-bold text-amber-800">
                                        Pending Classification
                                    </div>
                                @endif
                            </div>
                            <div class="text-right">
                                <div class="text-lg font-bold text-[#0F2A52]">
                                    {{ formatQuantity($item->quantity_received) }}
                                </div>
                                <div class="text-xs font-semibold text-gray-500">
                                    {{ $item->unit?->unit_name ?? '-' }}
                                </div>
                                @if((float) $item->excess_quantity > 0)<div class="text-xs font-semibold text-amber-800">{{ formatQuantity($item->excess_quantity) }} extra</div>@endif
                            </div>
                        </div>

                        <dl class="sheet-details mt-3">
                            <dt>Brand</dt>
                            <dd>{{ $item->brand?->brand_name ?? $item->pendingClassification?->raw_brand ?? '-' }}</dd>
                            <dt>Size / Specification</dt>
                            <dd>{{ $itemDetails($item) }}</dd>
                            @if($requirementNumber($item))
                                <dt>For</dt>
                                <dd>{{ $requirementNumber($item) }}</dd>
                            @endif
                        </dl>

                        <dl class="sheet-details mt-3">
                            <dt>Accepted</dt>
                            <dd class="text-green-800">{{ formatQuantity($item->accepted_quantity) }}</dd>
                            <dt>Short</dt>
                            <dd class="text-yellow-800">{{ formatQuantity($item->short_quantity) }}</dd>
                            <dt>Damaged</dt>
                            <dd class="text-orange-800">{{ formatQuantity($item->damaged_quantity) }}</dd>
                            <dt>Rejected</dt>
                            <dd class="text-red-800">{{ formatQuantity($item->rejected_quantity) }}</dd>
                        </dl>

                        @if($item->remarks)
                            <div class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">
                                {{ $item->remarks }}
                            </div>
                        @endif
                    </article>
                @endforeach
            @else
                <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="text-base font-bold text-gray-800">
                        {{ $materialReceived->material_name
                            ?? $materialReceived->material?->material_name
                            ?? '-' }}
                    </div>
                    <div class="mt-2 text-lg font-bold text-[#0F2A52]">
                        {{ formatQuantity($materialReceived->quantity_received) }}
                        {{ $materialReceived->unit ?? '' }}
                    </div>
                    <dl class="sheet-details mt-3">
                        <dt>Brand</dt>
                        <dd>{{ $materialReceived->brand ?? '-' }}</dd>
                        <dt>Specification</dt>
                        <dd>{{ $materialReceived->specification ?? '-' }}</dd>
                    </dl>
                </article>
            @endif
        </div>

        <div class="hidden overflow-x-auto lg:block">

            <table class="sheet">

                <thead>
                    <tr>
                        <th class="sheet-mid">#</th>
                        <th>Material Type</th>
                        <th>Brand</th>
                        <th>Size / Specification / Grade</th>
                        <th>For</th>
                        <th class="sheet-num">Received</th>
                        <th>Unit</th>
                        <th class="sheet-num">Accepted</th>
                        <th class="sheet-num">Short</th>
                        <th class="sheet-num">Damaged</th>
                        <th class="sheet-num">Rejected</th>
                        <th>Remarks</th>
                    </tr>
                </thead>

                <tbody>

                    @if($hasNewItems)

                        @foreach($materialReceived->items as $index => $item)

                            <tr class="align-top">

                                <td class="sheet-mid">
                                    {{ $index + 1 }}
                                </td>

                                <td>
                                    {{ $item->materialType?->material_type_name
                                        ?? $item->pendingClassification?->raw_material_name
                                        ?? '-' }}
                                    @if($item->is_pending_classification)
                                        <div class="text-xs font-semibold text-amber-800">Waiting for classification</div>
                                    @endif
                                </td>

                                <td>
                                    {{ $item->brand?->brand_name ?? $item->pendingClassification?->raw_brand ?? '-' }}
                                </td>

                                <td>
                                    {{ $itemDetails($item) }}
                                </td>

                                <td>
                                    {{ $requirementNumber($item) ?? '-' }}
                                </td>

                                <td class="sheet-num">
                                    {{ formatQuantity($item->quantity_received) }}
                                    @if((float) $item->excess_quantity > 0)<div class="text-xs font-semibold text-amber-800">{{ formatQuantity($item->excess_quantity) }} extra</div>@endif
                                </td>

                                <td>
                                    {{ $item->unit?->unit_name ?? '-' }}
                                </td>

                                <td class="sheet-num">
                                    {{ formatQuantity($item->accepted_quantity) }}
                                </td>

                                <td class="sheet-num">
                                    {{ formatQuantity($item->short_quantity) }}
                                </td>

                                <td class="sheet-num">
                                    {{ formatQuantity($item->damaged_quantity) }}
                                </td>

                                <td class="sheet-num">
                                    {{ formatQuantity($item->rejected_quantity) }}
                                </td>

                                <td>
                                    {{ $item->remarks ?? '-' }}
                                </td>

                            </tr>

                        @endforeach

                    @else

                        <tr class="align-top">

                            <td class="sheet-mid">1</td>

                            <td>
                                {{ $materialReceived->material_name
                                    ?? $materialReceived->material?->material_name
                                    ?? '-' }}
                            </td>

                            <td>
                                {{ $materialReceived->brand ?? '-' }}
                            </td>

                            <td>
                                {{ $materialReceived->specification ?? '-' }}
                            </td>

                            <td>-</td>

                            <td class="sheet-num">
                                {{ formatQuantity($materialReceived->quantity_received) }}
                            </td>

                            <td>
                                {{ $materialReceived->unit ?? '-' }}
                            </td>

                            <td class="sheet-num">
                                {{ formatQuantity($materialReceived->accepted_quantity) }}
                            </td>

                            <td class="sheet-num">
                                {{ formatQuantity($materialReceived->short_quantity) }}
                            </td>

                            <td class="sheet-num">
                                {{ formatQuantity($materialReceived->damaged_quantity) }}
                            </td>

                            <td class="sheet-num">
                                {{ formatQuantity($materialReceived->rejected_quantity) }}
                            </td>

                            <td>
                                {{ $materialReceived->remarks ?? '-' }}
                            </td>

                        </tr>

                    @endif

                </tbody>

            </table>
        </div>
    </section>

    {{-- Material Receipt Photos --}}
    <section class="panel">

        <div class="panel-title flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div>
                <h2>
                    Material Receipt Photos
                </h2>

                <p>
                    Supporting site photos, challans, invoices, vehicle, unloading and material-condition images.
                </p>
            </div>

            <div class="text-sm font-semibold text-gray-700">
                Photos:
                <span class="text-blue-700">
                    {{ $materialReceived->photos->count() }}
                </span>
            </div>
        </div>

        @if(
            in_array($materialReceived->status, ['Submitted', 'Approved'], true)
            && $materialReceived->receipt_source !== \App\Models\MaterialReceived::SOURCE_DISPATCH
            && ($canEdit || $user->hasPermission('material_received.approve') || $user->hasPermission('material_received.accountant_verify'))
        )
            @error('bill_photos')<p class="mb-2 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('bill_photos.*')<p class="mb-2 text-sm text-red-700">{{ $message }}</p>@enderror
            <form method="POST" action="{{ route('material-received.bill-photos', $materialReceived) }}" enctype="multipart/form-data" class="mb-4 max-w-md print:hidden">
                @csrf
                @include('accounts._upload', ['name' => 'bill_photos', 'send' => true,
                    'label' => $materialReceived->photos->where('photo_type', 'Bill / Invoice')->isEmpty() ? 'Add the photo of the vendor\'s bill' : 'Add another bill photo'])
            </form>
        @endif

        @if($materialReceived->photos->isNotEmpty())

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">

                @foreach($materialReceived->photos as $photo)

                    @php
                        $relatedItem = $photo->materialReceivedItem;

                        $relatedMaterial = $relatedItem?->materialType?->material_type_name;

                        $relatedVariant = collect([
                            $relatedItem?->brand?->brand_name,
                            $relatedItem?->specification?->specification_name,
                            $relatedItem?->grade?->grade_name,
                        ])->filter()->implode(' • ');
                    @endphp

                    <article class="overflow-hidden">

                        @if($photo->mime_type === 'application/pdf')
                            <a href="{{ $photo->file_url }}" target="_blank" rel="noopener noreferrer"
                               class="block rounded-lg bg-brand-soft px-4 py-10 text-center font-semibold text-accent">Open PDF</a>
                        @else
                        <button type="button"
                                class="group block w-full rounded-lg bg-brand-soft text-left print:pointer-events-none"
                                onclick="openMaterialPhotoModal(
                                    @js($photo->file_url),
                                    @js($photo->display_caption)
                                )">

                            <img src="{{ $photo->file_url }}"
                                 alt="{{ $photo->display_caption }}"
                                 loading="lazy"
                                 class="h-56 w-full object-cover transition duration-200 group-hover:scale-[1.02]">
                        </button>
                        @endif

                        <div>

                            <div class="my-3 flex flex-wrap items-center gap-2">
                                <span class="inline-flex rounded-full bg-blue-100 px-3 py-1 text-xs font-semibold text-blue-800">
                                    {{ $photo->photo_type }}
                                </span>

                                @if($photo->is_item_level)
                                    <span class="inline-flex rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                                        Item Specific
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">
                                        Whole Receipt
                                    </span>
                                @endif
                            </div>

                            @if($photo->caption)
                                <p class="mb-3 font-semibold text-gray-800">
                                    {{ $photo->caption }}
                                </p>
                            @endif

                            <dl class="sheet-details">

                                <dt>Related Material</dt>
                                <dd>
                                    @if($relatedMaterial)
                                        <span class="font-semibold">
                                            {{ $relatedMaterial }}
                                        </span>

                                        @if($relatedVariant)
                                            <span class="text-gray-500">
                                                — {{ $relatedVariant }}
                                            </span>
                                        @endif
                                    @else
                                        General / Whole Receipt
                                    @endif
                                </dd>

                                <dt>Uploaded By</dt>
                                <dd>{{ $photo->uploader?->name ?? '-' }}</dd>

                                <dt>Uploaded At</dt>
                                <dd>{{ $photo->created_at?->format('d M Y, h:i A') ?? '-' }}</dd>

                                <dt>Original File</dt>
                                <dd class="break-all">{{ $photo->original_name ?? basename($photo->file_path) }}</dd>

                                <dt>Size</dt>
                                <dd>{{ $photo->formatted_file_size }}</dd>

                            </dl>

                            <div class="mt-4 print:hidden">
                                <a href="{{ $photo->file_url }}"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="inline-flex w-full items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                                    Open Full Image
                                </a>
                            </div>

                        </div>

                    </article>

                @endforeach

            </div>

        @else

            <div class="rounded-lg border border-dashed border-blue-200 bg-brand-soft/40 p-4 text-center text-sm text-gray-600">
                No photos have been uploaded for this material receipt.
            </div>

        @endif

    </section>

    {{-- Record Information --}}
    <section class="panel">

        <h2 class="panel-title">
            Record Information
        </h2>

        <dl class="sheet-details">

            <dt>Created At</dt>
            <dd>{{ $materialReceived->created_at?->format('d M Y, h:i A') ?? '-' }}</dd>

            <dt>Last Updated</dt>
            <dd>{{ $materialReceived->updated_at?->format('d M Y, h:i A') ?? '-' }}</dd>

            <dt>Receipt ID</dt>
            <dd>#{{ $materialReceived->id }}</dd>

        </dl>
    </section>

</div>



@if($materialReceived->status === 'Submitted' && $user->hasPermission('material_received.approve'))
    <dialog id="send-back" aria-labelledby="send-back-title"
            class="w-[min(32rem,calc(100vw-1.5rem))] rounded-xl border border-gray-200 p-0 text-gray-800 shadow-2xl backdrop:bg-gray-900/50">
        <form method="POST" action="{{ route('material-received.send-back', $materialReceived) }}" class="space-y-4 p-5">
            @csrf
            @method('PATCH')
            <div>
                <h2 id="send-back-title" class="text-lg font-bold text-gray-900">Send back for correction?</h2>
                <p class="mt-1 text-sm text-gray-600">It becomes a Draft again, so the site can correct and submit it.</p>
            </div>
            <label class="block"><span class="mb-1 block text-sm font-semibold text-gray-700">What needs to be corrected? <span class="text-red-600">*</span></span>
                <textarea name="return_reason" rows="3" maxlength="1000" required class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Challan says 45 bags, not 50"></textarea>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Send back</button>
            </div>
        </form>
    </dialog>
@endif

{{-- Full-size photo modal --}}
<div id="material-photo-modal"
     class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/80 p-4 print:hidden"
     aria-hidden="true">

    <div class="relative flex max-h-[95vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">

        <div class="flex items-center justify-between gap-4 border-b border-gray-200 px-5 py-4">
            <div>
                <h3 class="text-lg font-bold text-gray-800">
                    Material Receipt Photo
                </h3>

                <p id="material-photo-modal-caption"
                   class="mt-1 text-sm text-gray-500">
                    -
                </p>
            </div>

            <button type="button"
                    onclick="closeMaterialPhotoModal()"
                    class="rounded-lg px-4 py-2 text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Close
            </button>
        </div>

        <div class="overflow-auto bg-gray-100 p-4">
            <img id="material-photo-modal-image"
                 src=""
                 alt="Material receipt photo"
                 class="mx-auto max-h-[80vh] max-w-full rounded-lg bg-white object-contain">
        </div>

    </div>
</div>

<script>
    function openMaterialPhotoModal(url, caption) {
        const modal = document.getElementById('material-photo-modal');
        const image = document.getElementById('material-photo-modal-image');
        const captionElement = document.getElementById('material-photo-modal-caption');

        image.src = url;
        captionElement.textContent = caption || 'Material Receipt Photo';

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        modal.setAttribute('aria-hidden', 'false');

        document.body.classList.add('overflow-hidden');
    }

    function closeMaterialPhotoModal() {
        const modal = document.getElementById('material-photo-modal');
        const image = document.getElementById('material-photo-modal-image');

        modal.classList.add('hidden');
        modal.classList.remove('flex');
        modal.setAttribute('aria-hidden', 'true');

        image.src = '';

        document.body.classList.remove('overflow-hidden');
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeMaterialPhotoModal();
        }
    });

    document.getElementById('material-photo-modal')
        ?.addEventListener('click', function (event) {
            if (event.target === this) {
                closeMaterialPhotoModal();
            }
        });
</script>


<style>
    @media print {
        nav,
        aside,
        header,
        .print\:hidden {
            display: none !important;
        }

        body {
            background: #ffffff !important;
        }

        .shadow-sm {
            box-shadow: none !important;
        }
    }
</style>

@endsection
