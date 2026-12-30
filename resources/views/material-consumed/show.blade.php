@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $status = $materialConsumed->status;
    $canSubmit = $user->hasPermission('material_consumed.create');
    $canEdit = $canSubmit || $user->hasPermission('material_consumed.edit');
    $canDecide = $status === 'Submitted' && $user->hasPermission('material_consumed.approve');
    $statusClass = match ($status) {
        'Approved' => 'bg-green-100 text-green-800',
        'Submitted' => 'bg-blue-100 text-blue-800',
        'Rejected' => 'bg-red-100 text-red-800',
        default => 'bg-yellow-100 text-yellow-800',
    };
    $place = collect([$materialConsumed->block, $materialConsumed->floor, $materialConsumed->getRelation('unit'), $materialConsumed->room, $materialConsumed->subspace])
        ->filter()->pluck('name')->implode(' / ');
    // Old entries hold one material on the entry itself.
    $rows = $materialConsumed->items->isNotEmpty()
        ? $materialConsumed->items->map(fn ($item) => [
            'name' => $item->materialType?->material_type_name ?? '-',
            'brand' => $item->brand?->brand_name,
            'details' => collect([$item->materialVariant?->variant_name, $item->specification?->specification_name, $item->grade?->grade_name])->filter()->unique()->implode(' · '),
            'used' => $item->quantity_consumed,
            'wasted' => (float) $item->wastage_quantity,
            'unit' => $item->unit?->unit_code ?: $item->unit?->unit_name,
            'work' => $item->activity?->activity_name,
            'division' => $item->activityDivision?->name,
            'reason' => $item->wastage_reason,
            'remarks' => $item->remarks,
            'stock' => $stockOf($item),
        ])
        : collect([[
            'name' => $materialConsumed->material?->material_name ?? '-', 'brand' => null, 'details' => '',
            'used' => $materialConsumed->quantity_consumed, 'wasted' => (float) $materialConsumed->wastage_quantity, 'unit' => $materialConsumed->getAttribute('unit'),
            'work' => $materialConsumed->activity?->activity_name, 'division' => $materialConsumed->activityDivision?->name,
            'reason' => $materialConsumed->wastage_reason, 'remarks' => null, 'stock' => null,
        ]]);
    $showStock = $status === 'Submitted' && $materialConsumed->items->isNotEmpty();
    $inStock = fn (array $row) => formatQuantity($row['stock']['book_stock_qty'] ?? 0);
@endphp

<div class="mx-auto max-w-full">
    <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold text-gray-900">Material Consumption #{{ $materialConsumed->id }}</h1>
                <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $status }}</span>
            </div>
            <p class="mt-1 text-sm text-gray-500">{{ $materialConsumed->project?->project_name ?? '-' }} · {{ $materialConsumed->consumed_date?->format('d M Y') ?? '-' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-2 print:hidden sm:flex sm:flex-wrap">
            @if($status === 'Draft' && $canSubmit)
                <form method="POST" action="{{ route('material-consumed.submit', $materialConsumed) }}">
                    @csrf @method('PATCH')
                    <button type="submit" onclick="return confirm('Submit this material consumption for approval?')" class="btn btn-primary w-full max-sm:min-h-11">Submit</button>
                </form>
            @endif
            @if($status === 'Draft' && $canEdit)
                <a href="{{ route('material-consumed.edit', $materialConsumed) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>
                <form method="POST" action="{{ route('material-consumed.destroy', $materialConsumed) }}">
                    @csrf @method('DELETE')
                    <button type="submit" onclick="return confirm('Delete this draft?')" class="btn btn-danger w-full max-sm:min-h-11">Delete</button>
                </form>
            @endif
            @if($canDecide)
                <form method="POST" action="{{ route('material-consumed.approve', $materialConsumed) }}">
                    @csrf @method('PATCH')
                    <button type="submit" onclick="return confirm('Approve this material consumption? The quantities leave the stock.')" class="btn btn-success w-full max-sm:min-h-11">Approve</button>
                </form>
                <button type="button" class="btn btn-secondary max-sm:min-h-11" onclick="document.getElementById('send-back').showModal()">Send back</button>
            @endif
            <button type="button" onclick="window.print()" class="btn btn-secondary max-sm:min-h-11">Print</button>
            <a href="{{ route('material-consumed.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    @if(session('error') || $errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ session('error') ?? $errors->first() }}</div>
    @endif
    @if($status === 'Draft' && $materialConsumed->return_reason)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            <span class="font-semibold">Sent back by {{ $materialConsumed->returner?->name ?? 'PMO' }}{{ $materialConsumed->returned_at ? ' on '.$materialConsumed->returned_at->format('d M Y, h:i A') : '' }}:</span>
            {{ $materialConsumed->return_reason }}
        </div>
    @endif
    @if($notCovered->isNotEmpty())
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <span class="font-semibold">Not yet covered by approved stock:</span>
            {{ $notCovered->map(fn ($row) => $row['label'].' ('.formatQuantity($row['taken']).' '.$row['unit'].' used, '.formatQuantity(max(0, $row['book_stock_qty'])).' in stock'.($row['waiting_qty'] > 0 ? ', '.formatQuantity($row['waiting_qty']).' waiting in Material Received' : '').')')->implode(', ') }}.
            @if($canDecide && $user->hasPermission('material_received.view'))
                <a href="{{ route('material-received.index', ['project_id' => $materialConsumed->project_id, 'status' => 'Submitted']) }}" class="font-semibold underline">See the receipts to approve</a>
            @endif
        </div>
    @endif

    <section class="mb-5">
        <h2 class="sheet-title">Consumption Information</h2>
        <dl class="sheet-details">
            <dt>Project</dt>
            <dd>{{ $materialConsumed->project?->project_name ?? '-' }}</dd>
            <dt>Used On</dt>
            <dd>{{ $materialConsumed->consumed_date?->format('d M Y') ?? '-' }}</dd>
            <dt>Place</dt>
            <dd>{{ $place ?: '-' }}</dd>
            <dt>Contractor</dt>
            <dd>{{ $materialConsumed->contractor?->contractor_name ?? '-' }}</dd>
            <dt>Entered By</dt>
            <dd>{{ $materialConsumed->engineer?->name ?? '-' }}, {{ $materialConsumed->created_at?->format('d M Y, h:i A') }}</dd>
            <dt>Approved By</dt>
            <dd>{{ $status === 'Approved' ? collect([$materialConsumed->approver?->name, $materialConsumed->approved_at?->format('d M Y, h:i A')])->filter()->implode(', ') ?: 'Approved' : '-' }}</dd>
            @if((float) $materialConsumed->related_work_output_quantity > 0)
                <dt>Quantity of Work Done</dt>
                <dd>{{ formatQuantity($materialConsumed->related_work_output_quantity) }}</dd>
            @endif
            @if($materialConsumed->dpr_id)
                <dt>DPR</dt>
                <dd>#{{ $materialConsumed->dpr_id }}</dd>
            @endif
            @if($materialConsumed->remarks)
                <dt>Remarks</dt>
                <dd class="sheet-wide whitespace-pre-line">{{ $materialConsumed->remarks }}</dd>
            @endif
        </dl>
    </section>

    <section>
        <div class="sheet-title"><h2>Materials</h2></div>

        <div class="space-y-3 lg:hidden print:hidden">
            @foreach($rows as $row)
                <article>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="break-words font-bold text-gray-900">{{ $row['name'] }}</h3>
                            <p class="break-words text-sm text-gray-600">{{ collect([$row['details'], $row['brand']])->filter()->implode(' · ') }}</p>
                        </div>
                        <p class="shrink-0 text-lg font-bold text-brand">{{ formatQuantity($row['used']) }} <span class="text-sm">{{ $row['unit'] }}</span></p>
                    </div>
                    <dl class="sheet-details mt-2">
                        @if($showStock)<dt>In Stock</dt><dd>{{ $inStock($row) }} {{ $row['unit'] }}</dd>@endif
                        @if($row['wasted'] > 0)<dt>Wasted</dt><dd class="font-semibold text-red-700">{{ formatQuantity($row['wasted']) }} {{ $row['unit'] }}@if($row['reason']), {{ $row['reason'] }}@endif</dd>@endif
                        @if($row['work'] || $row['division'])<dt>Work</dt><dd>{{ $row['work'] ?? $row['division'] }}</dd>@endif
                        @if($row['remarks'])<dt>Remarks</dt><dd>{{ $row['remarks'] }}</dd>@endif
                    </dl>
                </article>
            @endforeach
        </div>

        <div class="hidden overflow-x-auto lg:block print:block">
            <table class="sheet">
                <thead>
                    <tr>
                        <th class="sheet-mid">#</th>
                        <th>Material</th>
                        <th>Size / Specification / Grade</th>
                        <th>Brand</th>
                        @if($showStock)<th class="sheet-num">In Stock</th>@endif
                        <th class="sheet-num">Used</th>
                        <th class="sheet-num">Wasted</th>
                        <th>Unit</th>
                        <th>Work</th>
                        <th>Why Wasted</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr class="align-top">
                            <td class="sheet-mid">{{ $loop->iteration }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['details'] ?: '-' }}</td>
                            <td>{{ $row['brand'] ?? '-' }}</td>
                            @if($showStock)<td class="sheet-num">{{ $inStock($row) }}</td>@endif
                            <td class="sheet-num">{{ formatQuantity($row['used']) }}</td>
                            <td class="sheet-num {{ $row['wasted'] > 0 ? 'text-red-700' : '' }}">{{ formatQuantity($row['wasted']) }}</td>
                            <td>{{ $row['unit'] ?: '-' }}</td>
                            <td>{{ $row['work'] ?? $row['division'] ?? '-' }}</td>
                            <td>{{ $row['reason'] ?: '-' }}</td>
                            <td>{{ $row['remarks'] ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>

@if($canDecide)
    <dialog id="send-back" aria-labelledby="send-back-title"
            class="w-[min(32rem,calc(100vw-1.5rem))] rounded-xl border border-gray-200 p-0 text-gray-800 shadow-2xl backdrop:bg-gray-900/50">
        <form method="POST" action="{{ route('material-consumed.send-back', $materialConsumed) }}" class="space-y-4 p-5">
            @csrf @method('PATCH')
            <div>
                <h2 id="send-back-title" class="text-lg font-bold text-gray-900">Send back for correction?</h2>
                <p class="mt-1 text-sm text-gray-600">It becomes a Draft again, so the site can correct and submit it.</p>
            </div>
            <label class="block"><span class="mb-1 block text-sm font-semibold text-gray-700">What needs to be corrected? <span class="text-red-600">*</span></span>
                <textarea name="return_reason" rows="3" maxlength="1000" required class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. 20 bags were used, not 200"></textarea>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Send back</button>
            </div>
        </form>
    </dialog>
@endif

<style>
    @media print {
        nav, aside, header { display: none !important; }
        body { background: #fff !important; }
    }
</style>
@endsection
