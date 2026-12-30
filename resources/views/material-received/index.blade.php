@extends('layouts.app')

@section('content')

@php
    $inputClass = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-3 text-base text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100 sm:py-2 sm:text-sm';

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

    $canCreate = $hasPermission('material_received.create');
    $canEdit = $canCreate || $hasPermission('material_received.edit');
    $canApprove = $hasPermission('material_received.approve');
    $canVerifyBill = $hasPermission('material_received.accountant_verify')
        || $roleName === 'Accountant';
@endphp

<div class="mx-auto max-w-full">

    {{-- Page Header --}}
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">

        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                Material Received
            </h1>

            <p class="mt-1 text-gray-500">
                Track inward material entries, receipt approval and supplier bill verification.
            </p>
        </div>

        @if($canCreate)
            <a href="{{ route('material-received.create') }}"
               class="inline-flex w-full items-center justify-center rounded-lg px-5 py-3 font-semibold shadow-sm sm:w-auto sm:py-2.5 bg-brand text-white hover:bg-brand-hover">
                + Receive Material
            </a>
        @endif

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

    @if($isAccountant && $effectiveAccountantStatusFilter === 'Pending')
        <div class="mb-5 rounded-lg border border-purple-200 bg-purple-50 px-4 py-3 text-purple-800">
            Showing PMO-approved receipts whose supplier bills still require Accounts verification.
        </div>
    @endif

    {{-- Summary Cards --}}
    @if($isAccountant)
        <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-2 xl:grid-cols-4 md:gap-4">

            <a href="{{ route('material-received.index', [
                    'status' => 'Approved',
                    'accountant_status' => 'Pending',
                ]) }}"
               class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-purple-300 hover:shadow">

                <p class="text-sm text-gray-500">
                    Bills Pending Verification
                </p>

                <p class="mt-2 text-2xl font-bold text-purple-700">
                    {{ $pendingAccountantCount }}
                </p>
            </a>

            <a href="{{ route('material-received.index', [
                    'accountant_status' => 'Bill Verified',
                ]) }}"
               class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-green-300 hover:shadow">

                <p class="text-sm text-gray-500">
                    Bills Verified Today
                </p>

                <p class="mt-2 text-2xl font-bold text-green-700">
                    {{ $billVerifiedTodayCount }}
                </p>
            </a>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    PMO Approved Receipts
                </p>

                <p class="mt-2 text-2xl font-bold text-green-700">
                    {{ $approvedCount }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    Qty Received Today
                </p>

                <p class="mt-2 text-2xl font-bold text-blue-700">
                    {{ formatQuantity($totalReceivedToday) }}
                </p>
            </div>

        </div>
    @else
        <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-2 xl:grid-cols-4 md:gap-4">

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    Qty Received Today
                </p>

                <p class="mt-2 text-2xl font-bold text-blue-700">
                    {{ formatQuantity($totalReceivedToday) }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    Draft Entries
                </p>

                <p class="mt-2 text-2xl font-bold text-yellow-700">
                    {{ $draftCount }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    Submitted Entries
                </p>

                <p class="mt-2 text-2xl font-bold text-orange-700">
                    {{ $submittedCount }}
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
                <p class="text-sm text-gray-500">
                    Approved Entries
                </p>

                <p class="mt-2 text-2xl font-bold text-green-700">
                    {{ $approvedCount }}
                </p>
            </div>

        </div>
    @endif

    {{-- Filters --}}
    <div class="mb-6" x-data="{ filtersOpen: false }">
        <button type="button"
                @click="filtersOpen = !filtersOpen"
                class="mb-3 flex w-full items-center justify-between rounded-xl border border-gray-200 bg-white px-4 py-3 text-left shadow-sm lg:hidden">
            <div>
                <div class="text-sm font-bold text-gray-800">Filters</div>
                <div class="text-xs text-gray-500">Date, project, receipt status, accounts status and search</div>
            </div>

            <svg class="h-5 w-5 text-gray-500 transition-transform"
                 :class="filtersOpen ? 'rotate-180' : ''"
                 fill="none"
                 stroke="currentColor"
                 viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </button>

        <div x-show="filtersOpen" x-cloak class="lg:hidden">
<form method="GET"
          action="{{ route('material-received.index') }}"
          class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-6">

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Date
                </label>

                <input type="date"
                       name="received_date"
                       value="{{ request('received_date') }}"
                       class="{{ $inputClass }}">
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Project
                </label>

                <select name="project_id"
                        class="{{ $inputClass }}">

                    <option value="">All Projects</option>

                    @foreach($projects as $project)
                        <option value="{{ $project->id }}"
                            {{ (string) request('project_id') === (string) $project->id ? 'selected' : '' }}>
                            {{ $project->project_name }}
                        </option>
                    @endforeach

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Receipt Status
                </label>

                <select name="status"
                        class="{{ $inputClass }}">

                    <option value="">All Receipt Statuses</option>

                    @foreach(['Draft', 'Submitted', 'Approved', 'Rejected'] as $status)
                        <option value="{{ $status }}"
                            {{ $effectiveStatusFilter === $status ? 'selected' : '' }}>
                            {{ $status }}
                        </option>
                    @endforeach

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Accounts Status
                </label>

                <select name="accountant_status"
                        class="{{ $inputClass }}">

                    <option value="all"
                        {{ $effectiveAccountantStatusFilter === 'all' ? 'selected' : '' }}>
                        All Accounts Statuses
                    </option>

                    <option value="Pending"
                        {{ $effectiveAccountantStatusFilter === 'Pending' ? 'selected' : '' }}>
                        Pending Verification
                    </option>

                    <option value="Bill Verified"
                        {{ $effectiveAccountantStatusFilter === 'Bill Verified' ? 'selected' : '' }}>
                        Bill Verified
                    </option>

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Search
                </label>

                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       class="{{ $inputClass }}"
                       placeholder="Bill, challan, vendor, material">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit"
                        class="w-full rounded-lg px-5 py-3 text-sm font-semibold sm:w-auto sm:py-2.5 bg-brand text-white hover:bg-brand-hover">
                    Filter
                </button>

                <a href="{{ $isAccountant
                        ? route('material-received.index', ['accountant_status' => 'all'])
                        : route('material-received.index') }}"
                   class="w-full rounded-lg px-5 py-3 text-center text-sm font-semibold sm:w-auto sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Clear
                </a>
            </div>

        </div>

    </form>
        </div>

        <div class="hidden lg:block">
<form method="GET"
          action="{{ route('material-received.index') }}"
          class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-6">

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Date
                </label>

                <input type="date"
                       name="received_date"
                       value="{{ request('received_date') }}"
                       class="{{ $inputClass }}">
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Project
                </label>

                <select name="project_id"
                        class="{{ $inputClass }}">

                    <option value="">All Projects</option>

                    @foreach($projects as $project)
                        <option value="{{ $project->id }}"
                            {{ (string) request('project_id') === (string) $project->id ? 'selected' : '' }}>
                            {{ $project->project_name }}
                        </option>
                    @endforeach

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Receipt Status
                </label>

                <select name="status"
                        class="{{ $inputClass }}">

                    <option value="">All Receipt Statuses</option>

                    @foreach(['Draft', 'Submitted', 'Approved', 'Rejected'] as $status)
                        <option value="{{ $status }}"
                            {{ $effectiveStatusFilter === $status ? 'selected' : '' }}>
                            {{ $status }}
                        </option>
                    @endforeach

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Accounts Status
                </label>

                <select name="accountant_status"
                        class="{{ $inputClass }}">

                    <option value="all"
                        {{ $effectiveAccountantStatusFilter === 'all' ? 'selected' : '' }}>
                        All Accounts Statuses
                    </option>

                    <option value="Pending"
                        {{ $effectiveAccountantStatusFilter === 'Pending' ? 'selected' : '' }}>
                        Pending Verification
                    </option>

                    <option value="Bill Verified"
                        {{ $effectiveAccountantStatusFilter === 'Bill Verified' ? 'selected' : '' }}>
                        Bill Verified
                    </option>

                </select>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-gray-700">
                    Search
                </label>

                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       class="{{ $inputClass }}"
                       placeholder="Bill, challan, vendor, material">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit"
                        class="rounded-lg px-5 py-2.5 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                    Filter
                </button>

                <a href="{{ $isAccountant
                        ? route('material-received.index', ['accountant_status' => 'all'])
                        : route('material-received.index') }}"
                   class="rounded-lg px-5 py-2.5 text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Clear
                </a>
            </div>

        </div>

    </form>
        </div>
    </div>

    {{-- Mobile Material Received Register --}}
    <div class="space-y-4 lg:hidden">

        <div class="flex items-end justify-between">
            <div>
                <h2 class="text-lg font-bold text-gray-800">
                    Material Receipts
                </h2>

                <p class="text-xs text-gray-500">
                    {{ $materialReceiveds->total() }} matching receipt{{ $materialReceiveds->total() === 1 ? '' : 's' }}
                </p>
            </div>

            <div class="text-xs text-gray-500">
                {{ $materialReceiveds->firstItem() ?? 0 }}–{{ $materialReceiveds->lastItem() ?? 0 }}
            </div>
        </div>

        @forelse($materialReceiveds as $index => $materialReceived)

            @php
                $hasNewItems = $materialReceived->items->isNotEmpty();

                $receiptStatusClasses = match($materialReceived->status) {
                    'Approved' => 'bg-green-100 text-green-800',
                    'Submitted' => 'bg-blue-100 text-blue-800',
                    'Rejected' => 'bg-red-100 text-red-800',
                    default => 'bg-yellow-100 text-yellow-800',
                };

                $accountsStatus = $materialReceived->accountant_verification_status === 'Bill Verified'
                    ? 'Bill Verified'
                    : 'Pending';

                $accountsStatusClasses = $accountsStatus === 'Bill Verified'
                    ? 'bg-green-100 text-green-800'
                    : 'bg-purple-100 text-purple-800';

                $itemCount = $hasNewItems ? $materialReceived->items->count() : 1;

                $primaryItem = $hasNewItems
                    ? $materialReceived->items->first()
                    : null;

                $primaryMaterialName = $hasNewItems
                    ? ($primaryItem?->materialType?->material_type_name
                        ?? $primaryItem?->pendingClassification?->raw_material_name
                        ?? '-')
                    : ($materialReceived->material_name
                        ?? $materialReceived->material?->material_name
                        ?? '-');

                $primaryQuantity = $hasNewItems
                    ? formatQuantity($primaryItem?->quantity_received)
                    : formatQuantity($materialReceived->quantity_received);

                $primaryUnit = $hasNewItems
                    ? ($primaryItem?->unit?->unit_name ?? '')
                    : ($materialReceived->unit ?? '');

                $vendorName = $materialReceived->vendor?->vendor_name
                    ?? $materialReceived->vendor_name
                    ?? '-';
            @endphp

            <article class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">

                <div class="bg-[#0F2A52] px-4 py-4 text-white">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-xs font-medium text-blue-100">
                                {{ $materialReceived->received_date?->format('d M Y') ?? '-' }}
                            </div>

                            <h3 class="mt-1 truncate text-base font-bold">
                                {{ $materialReceived->project?->project_name ?? '-' }}
                            </h3>

                            @if($materialReceived->storage_location)
                                <div class="mt-1 truncate text-xs text-blue-100">
                                    {{ $materialReceived->storage_location }}
                                </div>
                            @endif
                        </div>

                        <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $receiptStatusClasses }}">
                            {{ $materialReceived->status }}
                        </span>
                    </div>
                </div>

                <div class="p-4">

                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-blue-50 px-3 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-blue-700">
                                Materials
                            </div>

                            <div class="mt-1 text-lg font-bold text-blue-800">
                                {{ $itemCount }}
                            </div>
                        </div>

                        <div class="rounded-xl bg-purple-50 px-3 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-purple-700">
                                Accounts
                            </div>

                            <div class="mt-1 text-xs font-bold {{ $accountsStatus === 'Bill Verified' ? 'text-green-700' : 'text-purple-800' }}">
                                {{ $accountsStatus }}
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 rounded-xl border border-gray-200 bg-gray-50 px-3 py-3">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-gray-500">
                            Primary Material
                        </div>

                        <div class="mt-1 font-semibold text-gray-800">
                            {{ $primaryMaterialName }}
                        </div>

                        <div class="mt-1 text-sm font-bold text-[#0F2A52]">
                            {{ $primaryQuantity }} {{ $primaryUnit }}
                        </div>

                        @if($hasNewItems && $materialReceived->items->count() > 1)
                            <div class="mt-1 text-xs text-gray-500">
                                +{{ $materialReceived->items->count() - 1 }} more material item{{ $materialReceived->items->count() - 1 === 1 ? '' : 's' }}
                            </div>
                        @endif
                    </div>

                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-gray-200 px-3 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-gray-500">
                                Received from
                            </div>
                            <div class="mt-1 text-sm font-semibold text-gray-800">
                                {{ $materialReceived->materialDispatch?->dispatch_from ?? ($vendorName !== '-' ? $vendorName : $materialReceived->source_label) }}
                            </div>
                            @if($materialReceived->source_number)
                                <div class="mt-0.5 text-xs font-semibold text-accent">{{ $materialReceived->source_number }}</div>
                            @endif
                        </div>

                        <div class="rounded-xl border border-gray-200 px-3 py-3">
                            <div class="text-[10px] font-bold uppercase tracking-wide text-gray-500">
                                Challan / Bill
                            </div>

                            <div class="mt-1 text-xs font-semibold text-gray-800">
                                {{ $materialReceived->challan_number ?: '-' }}
                            </div>

                            @if($materialReceived->bill_number)
                                <div class="mt-1 text-xs text-gray-500">
                                    Bill: {{ $materialReceived->bill_number }}
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($materialReceived->status === 'Draft' && $materialReceived->return_reason)
                        <p class="mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"><span class="font-semibold">Sent back:</span> {{ $materialReceived->return_reason }}</p>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $receiptStatusClasses }}">
                            Receipt: {{ $materialReceived->status }}
                        </span>

                        <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $accountsStatusClasses }}">
                            Accounts: {{ $accountsStatus }}
                        </span>
                        @if($materialReceived->has_extra)
                            <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">More than ordered</span>
                        @endif
                    </div>

                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <a href="{{ route('material-received.show', $materialReceived) }}"
                           class="rounded-xl px-4 py-3 text-center text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            View
                        </a>

                        @if(
                            $materialReceived->status === 'Draft'
                            && $canEdit
                        )
                            <a href="{{ route('material-received.edit', $materialReceived) }}"
                               class="rounded-xl px-4 py-3 text-center text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                                Edit
                            </a>
                        @else
                            <div class="flex items-center justify-center rounded-xl bg-gray-100 px-4 py-3 text-center text-xs font-semibold text-gray-500">
                                {{ $materialReceived->status }}
                            </div>
                        @endif
                    </div>

                    @if(
                        (
                            $materialReceived->status === 'Submitted'
                            && $canApprove
                        )
                        || (
                            $materialReceived->status === 'Approved'
                            && $accountsStatus !== 'Bill Verified'
                            && $canVerifyBill
                        )
                    )
                        <div class="mt-3 space-y-2">

                            @if(
                                $materialReceived->status === 'Submitted'
                                && $canApprove
                            )
                                <form method="POST"
                                      action="{{ route('material-received.approve', $materialReceived) }}">
                                    @csrf
                                    @method('PATCH')

                                    <button type="submit"
                                            onclick="return confirm('Approve this material receipt?{{ $materialReceived->has_extra ? ' It has more than was ordered.' : '' }}')"
                                            class="w-full rounded-xl px-4 py-3 text-sm font-semibold bg-green-700 text-white hover:bg-green-800">
                                        Approve Receipt
                                    </button>
                                </form>
                            @endif

                            @if(
                                $materialReceived->status === 'Approved'
                                && $accountsStatus !== 'Bill Verified'
                                && $canVerifyBill
                            )
                                <form method="POST"
                                      action="{{ route('material-received.accountant-verify', $materialReceived) }}">
                                    @csrf
                                    @method('PATCH')

                                    <button type="submit"
                                            onclick="return confirm('Confirm that Accounts has verified this supplier bill?')"
                                            class="w-full rounded-xl px-4 py-3 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                                        Verify Supplier Bill
                                    </button>
                                </form>
                            @endif

                        </div>
                    @endif

                </div>
            </article>

        @empty
            <div class="rounded-2xl border border-gray-200 bg-white px-5 py-10 text-center shadow-sm">
                <div class="text-base font-semibold text-gray-700">
                    No material receipts found
                </div>

                <p class="mt-2 text-sm text-gray-500">
                    Adjust the filters or create the first material receipt.
                </p>

                @if($canCreate)
                    <a href="{{ route('material-received.create') }}"
                       class="mt-4 inline-flex rounded-xl px-5 py-3 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                        + Receive Material
                    </a>
                @endif
            </div>
        @endforelse

        @if($materialReceiveds->hasPages())
            <div class="rounded-xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                {{ $materialReceiveds->links() }}
            </div>
        @endif
    </div>

    {{-- Receipt Table --}}
    <div class="hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm lg:block">

        <div class="overflow-x-auto">

            <table class="table-sticky-actions w-full text-sm">

                <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-2 py-3 text-center">#</th>
                        <th class="px-2 py-3 text-left">Date</th>
                        <th class="px-2 py-3 text-left">Project</th>
                        <th class="px-2 py-3 text-left">Material</th>
                        <th class="px-2 py-3 text-left">Specification</th>
                        <th class="px-2 py-3 text-left">Brand</th>
                        <th class="px-2 py-3 text-right">Qty</th>
                        <th class="px-2 py-3 text-left">Unit</th>
                        <th class="px-2 py-3 text-left">Received from</th>
                        <th class="px-2 py-3 text-left">Receipt Status</th>
                        <th class="px-2 py-3 text-left">Accounts Status</th>
                        <th class="px-2 py-3 text-center">Actions</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200">

                    @forelse($materialReceiveds as $index => $materialReceived)

                        @php
                            $hasNewItems = $materialReceived->items->isNotEmpty();

                            $receiptStatusClasses = match($materialReceived->status) {
                                'Approved' => 'bg-green-100 text-green-800',
                                'Submitted' => 'bg-blue-100 text-blue-800',
                                'Rejected' => 'bg-red-100 text-red-800',
                                default => 'bg-yellow-100 text-yellow-800',
                            };

                            $accountsStatus = $materialReceived->accountant_verification_status === 'Bill Verified'
                                ? 'Bill Verified'
                                : 'Pending';

                            $accountsStatusClasses = $accountsStatus === 'Bill Verified'
                                ? 'bg-green-100 text-green-800'
                                : 'bg-purple-100 text-purple-800';
                        @endphp

                        <tr class="align-top hover:bg-gray-50">

                            <td class="px-2 py-3 text-center">
                                {{ $materialReceiveds->firstItem() + $index }}
                            </td>

                            <td class="whitespace-nowrap px-2 py-3">
                                {{ $materialReceived->received_date?->format('d M Y') ?? '-' }}
                                <div class="text-xs text-gray-500">{{ $materialReceived->receipt_number }}</div>
                            </td>

                            <td class="px-2 py-3">
                                <div class="font-semibold text-gray-800">
                                    {{ $materialReceived->project?->project_name ?? '-' }}
                                </div>

                                @if($materialReceived->storage_location)
                                    <div class="mt-1 text-xs text-gray-500">
                                        {{ $materialReceived->storage_location }}
                                    </div>
                                @endif
                            </td>

                            {{-- Material --}}
                            <td class="px-2 py-3">
                                @if($hasNewItems)
                                    <div class="space-y-2">
                                        @foreach($materialReceived->items->take(2) as $item)
                                            <div class="min-h-[42px] py-1">
                                                <div class="font-semibold text-gray-800">
                                                    {{ $item->materialType?->material_type_name
                                                        ?? $item->pendingClassification?->raw_material_name
                                                        ?? '-' }}
                                                </div>

                                                @if($item->work_package_display_name)
                                                    <div class="text-xs text-gray-500">
                                                        {{ $item->work_package_display_name }}
                                                    </div>
                                                @endif

                                                @if($item->is_pending_classification)
                                                    <div class="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                                                        Pending Classification
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if($materialReceived->items->count() > 2)
                                            <a href="{{ route('material-received.show', $materialReceived) }}" class="text-xs font-semibold text-accent">+ {{ $materialReceived->items->count() - 2 }} more</a>
                                        @endif
                                    </div>
                                @else
                                    {{ $materialReceived->material_name
                                        ?? $materialReceived->material?->material_name
                                        ?? '-' }}
                                @endif
                            </td>

                            {{-- Specification --}}
                            <td class="px-2 py-3">
                                @if($hasNewItems)
                                    <div class="space-y-2">
                                        @foreach($materialReceived->items->take(2) as $item)
                                            <div class="min-h-[42px] py-1">
                                                {{ collect([$item->materialVariant?->variant_name, $item->specification?->specification_name, $item->grade?->grade_name])->filter()->unique()->implode(' · ') ?: '-' }}
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    {{ $materialReceived->specification ?? '-' }}
                                @endif
                            </td>

                            {{-- Brand --}}
                            <td class="px-2 py-3">
                                @if($hasNewItems)
                                    <div class="space-y-2">
                                        @foreach($materialReceived->items->take(2) as $item)
                                            <div class="min-h-[42px] py-1">
                                                {{ $item->brand?->brand_name ?? '-' }}
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    {{ $materialReceived->brand ?? '-' }}
                                @endif
                            </td>

                            {{-- Quantity --}}
                            <td class="px-2 py-3 text-right">
                                @if($hasNewItems)
                                    <div class="space-y-2">
                                        @foreach($materialReceived->items->take(2) as $item)
                                            <div class="min-h-[42px] py-1 font-semibold">
                                                {{ formatQuantity($item->quantity_received) }}
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    {{ formatQuantity($materialReceived->quantity_received) }}
                                @endif
                            </td>

                            {{-- Unit --}}
                            <td class="px-2 py-3">
                                @if($hasNewItems)
                                    <div class="space-y-2">
                                        @foreach($materialReceived->items->take(2) as $item)
                                            <div class="min-h-[42px] py-1">
                                                {{ $item->unit?->unit_name ?? '-' }}
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    {{ $materialReceived->unit ?? '-' }}
                                @endif
                            </td>

                            <td class="px-2 py-3">
                                @php($sender = $materialReceived->materialDispatch?->dispatch_from ?? $materialReceived->vendor?->vendor_name ?? $materialReceived->vendor_name)
                                <div class="text-gray-800">{{ $sender ?: $materialReceived->source_label }}</div>
                                @if($materialReceived->source_number)
                                    <div class="whitespace-nowrap text-xs font-semibold text-accent">{{ $materialReceived->source_number }}</div>
                                @elseif($sender)
                                    <div class="text-xs text-gray-500">{{ $materialReceived->source_label }}</div>
                                @endif
                            </td>

                            <td class="px-2 py-3">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $receiptStatusClasses }}">
                                    {{ $materialReceived->status }}
                                </span>
                                @if($materialReceived->status === 'Draft' && $materialReceived->return_reason)
                                    <div class="mt-1 text-xs font-semibold text-amber-800" title="{{ $materialReceived->return_reason }}">Sent back</div>
                                @endif
                                @if($materialReceived->has_extra)
                                    <div class="mt-1 text-xs font-semibold text-amber-800">More than ordered</div>
                                @endif
                            </td>

                            <td class="px-2 py-3">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $accountsStatusClasses }}">
                                    {{ $accountsStatus }}
                                </span>

                                @if($accountsStatus === 'Bill Verified')
                                    <div class="mt-1 text-xs text-gray-500">
                                        {{ $materialReceived->accountantVerifier?->name ?? '-' }}

                                        @if($materialReceived->accountant_verified_at)
                                            <br>
                                            {{ $materialReceived->accountant_verified_at->format('d M Y, h:i A') }}
                                        @endif
                                    </div>
                                @endif
                            </td>

                            <td class="px-2 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">

                                    <a href="{{ route('material-received.show', $materialReceived) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>

                                    @if(
                                        $materialReceived->status === 'Draft'
                                        && $canEdit
                                    )
                                        <a href="{{ route('material-received.edit', $materialReceived) }}" class="action-icon" title="Edit" aria-label="Edit"><x-action-icon name="edit" /></a>
                                    @endif

                                    @if(
                                        $materialReceived->status === 'Submitted'
                                        && $canApprove
                                    )
                                        <form method="POST"
                                              action="{{ route('material-received.approve', $materialReceived) }}">
                                            @csrf
                                            @method('PATCH')

                                            <button type="submit"
                                                    onclick="return confirm('Approve this material receipt?{{ $materialReceived->has_extra ? ' It has more than was ordered.' : '' }}')"
                                                    class="w-full rounded px-3 py-1.5 text-center text-xs font-semibold bg-green-700 text-white hover:bg-green-800">
                                                Approve
                                            </button>
                                        </form>
                                    @endif

                                    @if(
                                        $materialReceived->status === 'Approved'
                                        && $accountsStatus !== 'Bill Verified'
                                        && $canVerifyBill
                                    )
                                        <form method="POST"
                                              action="{{ route('material-received.accountant-verify', $materialReceived) }}">
                                            @csrf
                                            @method('PATCH')

                                            <button type="submit"
                                                    onclick="return confirm('Confirm that Accounts has verified this supplier bill?')"
                                                    class="w-full rounded px-3 py-1.5 text-center text-xs font-semibold bg-brand text-white hover:bg-brand-hover">
                                                Verify Bill
                                            </button>
                                        </form>
                                    @endif

                                </div>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="12"
                                class="px-6 py-12 text-center text-gray-500">
                                No material receipts found for the selected filters.
                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>
        </div>

        @if($materialReceiveds->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $materialReceiveds->links() }}
            </div>
        @endif

    </div>

</div>

@endsection
