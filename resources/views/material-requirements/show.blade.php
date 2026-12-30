@extends('layouts.app')

@section('content')

@php
    $roleName = auth()->user()->role?->name;

    $hasPermission = function (string $permission) use ($roleName): bool {
        if ($roleName === 'Admin') {
            return true;
        }

        return auth()->user()
            ->role
            ?->permissions()
            ->where('name', $permission)
            ->where('is_active', true)
            ->exists() ?? false;
    };

    $canEdit = $hasPermission('material_required.edit');

    $canApprove = $hasPermission('material_required.approve')
        || in_array($roleName, ['PMO', 'DGM'], true);

    $statusClasses = match($materialRequirement->status) {
        'Approved' => 'bg-green-100 text-green-800',
        'Submitted' => 'bg-blue-100 text-blue-800',
        'Rejected' => 'bg-red-100 text-red-800',
        'Cancelled' => 'bg-gray-200 text-gray-700',
        default => 'bg-yellow-100 text-yellow-800',
    };

    $priorityClasses = match($materialRequirement->priority) {
        'Urgent' => 'bg-red-100 text-red-800',
        'High' => 'bg-orange-100 text-orange-800',
        'Normal' => 'bg-blue-100 text-blue-800',
        default => 'bg-gray-100 text-gray-800',
    };
@endphp

<div class="mx-auto max-w-full">

    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold text-gray-900">
                    Material Requirement MR-{{ str_pad($materialRequirement->id, 4, '0', STR_PAD_LEFT) }}
                </h1>

                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusClasses }}">
                    {{ $materialRequirement->status }}
                </span>

                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $priorityClasses }}">
                    {{ $materialRequirement->priority }}
                </span>
            </div>

        </div>

        <div class="flex flex-wrap gap-2">
            @if($materialRequirement->status === 'Draft' && $canEdit)
                <a href="{{ route('material-requirements.edit', $materialRequirement) }}"
                   class="btn btn-secondary">
                    Edit
                </a>
            @endif

            @if($materialRequirement->status === 'Draft')
                <form method="POST"
                      action="{{ route('material-requirements.submit', $materialRequirement) }}">
                    @csrf
                    @method('PATCH')

                    <button type="submit"
                            onclick="return confirm('Submit this material requirement for approval?')"
                            class="btn btn-primary">
                        Submit
                    </button>
                </form>
            @endif

            @if($materialRequirement->status === 'Submitted' && $canApprove)
                <form method="POST"
                      action="{{ route('material-requirements.approve', $materialRequirement) }}">
                    @csrf
                    @method('PATCH')

                    <button type="submit"
                            onclick="return confirm('Approve this material requirement?')"
                            class="btn btn-success">
                        Approve
                    </button>
                </form>
            @endif

            @if($materialRequirement->status === 'Approved' && $hasPermission('material_received.create'))
                <a href="{{ route('material-received.create', ['project_id' => $materialRequirement->project_id]) }}" class="btn btn-primary">Receive Material</a>
            @endif

            @if($canCancel)
                <button type="button" class="btn btn-danger" onclick="document.getElementById('cancel-requirement').showModal()">
                    Cancel MR
                </button>
            @endif

            <a href="{{ route('material-requirements.pdf', $materialRequirement) }}"
               class="btn btn-secondary">
                Download PDF
            </a>

            <a href="{{ route('material-requirements.index') }}"
               class="btn btn-secondary">
                Back
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if($materialRequirement->is_cancelled)
        <div class="mb-4 rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm text-gray-800">
            <span class="font-semibold">Cancelled</span> by {{ $materialRequirement->canceller?->name ?? '-' }} on {{ $materialRequirement->cancelled_at?->format('d M Y, h:i A') ?? '-' }}.
            Reason: {{ $materialRequirement->cancellation_reason }}
        </div>
    @endif

    @php
        $items = $materialRequirement->items;
        $blank = fn ($value) => trim((string) $value) === '';
        // A column appears only when at least one item fills it.
        $hasSpecification = $items->contains(fn ($item) => ! $blank($item->specification_label));
        $hasGrade = $items->contains(fn ($item) => ! $blank($item->grade?->grade_name));
        $hasBrand = $items->contains(fn ($item) => ! $blank($item->brand?->brand_name));
        $hasRemarks = $items->contains(fn ($item) => ! $blank($item->remarks));
    @endphp

    <dl class="sheet-details mb-4">
        <dt>Project</dt>
        <dd class="font-semibold">{{ $materialRequirement->project?->project_name ?? '-' }}</dd>
        <dt>Block</dt>
        <dd>{{ $materialRequirement->block?->name ?? '-' }}</dd>
        <dt>Required date</dt>
        <dd class="font-semibold">{{ $materialRequirement->required_date?->format('d M Y') ?? '-' }}</dd>

        <dt>Requested by</dt>
        <dd>{{ $materialRequirement->creator?->name ?? '-' }}</dd>
        <dt>Approved by</dt>
        <dd>{{ $materialRequirement->approver?->name ?? '-' }}</dd>
        <dt>DPR ref.</dt>
        <dd>{{ $materialRequirement->dpr_id ? '#'.$materialRequirement->dpr_id : '-' }}</dd>

        <dt>Created</dt>
        <dd>{{ $materialRequirement->created_at?->format('d M Y, h:i A') ?? '-' }}</dd>
        <dt>Approved</dt>
        <dd>{{ $materialRequirement->approved_at?->format('d M Y, h:i A') ?? '-' }}</dd>
        <dt>Last updated</dt>
        <dd>{{ $materialRequirement->updated_at?->format('d M Y, h:i A') ?? '-' }}</dd>

        @if(! $blank($materialRequirement->remarks))
            <dt>Remarks</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ trim($materialRequirement->remarks) }}</dd>
        @endif
    </dl>

    <div class="mb-1.5 flex items-baseline justify-between">
        <h2 class="text-sm font-semibold text-gray-900">Materials required</h2>
        <span class="text-xs text-gray-500">{{ $items->count() }} {{ $items->count() === 1 ? 'item' : 'items' }}</span>
    </div>

    {{-- Quantities stay per item: units differ, so there is no total row. --}}
    <div class="overflow-x-auto">
        <table class="sheet">
            <thead>
                <tr>
                    <th scope="col" class="sheet-mid md:w-9">#</th>
                    <th scope="col" class="w-full md:w-auto">Material</th>
                    @if($hasSpecification)<th scope="col" class="hidden md:table-cell">Specification</th>@endif
                    @if($hasGrade)<th scope="col" class="hidden md:table-cell">Grade</th>@endif
                    @if($hasBrand)<th scope="col" class="hidden md:table-cell">Brand</th>@endif
                    <th scope="col" class="sheet-mid">Unit</th>
                    <th scope="col" class="sheet-num"><span class="md:hidden">Req.</span><span class="hidden md:inline">Required</span></th>
                    <th scope="col" class="sheet-num"><span class="md:hidden">Supp.</span><span class="hidden md:inline">Supplied</span></th>
                    <th scope="col" class="sheet-num"><span class="md:hidden">Pend.</span><span class="hidden md:inline">Pending</span></th>
                    @if($hasRemarks)<th scope="col" class="hidden md:table-cell">Remarks</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    @php
                        // On a phone the text columns fold under the material name.
                        $folded = collect([
                            $item->specification_label,
                            $item->grade?->grade_name,
                            $item->brand?->brand_name,
                            $item->remarks,
                        ])->reject($blank)->unique(fn ($part) => mb_strtolower(trim($part)));
                    @endphp
                    <tr>
                        <td class="sheet-mid text-gray-500">{{ $loop->iteration }}</td>
                        <td>
                            {{ $item->materialType?->material_type_name ?? '-' }}
                            @if($folded->isNotEmpty())
                                <div class="text-xs leading-4 text-gray-500 md:hidden">{{ $folded->implode(', ') }}</div>
                            @endif
                        </td>
                        @if($hasSpecification)<td class="hidden md:table-cell">{{ $item->specification_label }}</td>@endif
                        @if($hasGrade)<td class="hidden md:table-cell">{{ $item->grade?->grade_name }}</td>@endif
                        @if($hasBrand)<td class="hidden md:table-cell">{{ $item->brand?->brand_name }}</td>@endif
                        <td class="sheet-mid">{{ $item->unit_label ?: '-' }}</td>
                        <td class="sheet-num font-semibold">{{ formatQuantity($item->required_quantity) }}</td>
                        <td class="sheet-num">{{ formatQuantity((float) $item->fulfilled_quantity) }}</td>
                        @php($pending = $materialRequirement->is_cancelled ? 0 : $item->pending_quantity)
                        <td class="sheet-num {{ $pending > 0 ? 'text-orange-700' : '' }}">{{ formatQuantity($pending) }}</td>
                        @if($hasRemarks)<td class="hidden md:table-cell">{{ $item->remarks }}</td>@endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="sheet-mid text-gray-500">No materials recorded.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canCancel)
    @include('material-requirements._cancel')
@endif

@endsection
