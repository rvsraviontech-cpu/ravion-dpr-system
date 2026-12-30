@extends('layouts.app')

@section('content')

@php
    $inputClass = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100';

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

    $canCreate = $hasPermission('material_required.create');
    $canEdit = $hasPermission('material_required.edit');

    $cancellation = app(\App\Services\MaterialRequirementCancellation::class);

    $canApprove = $hasPermission('material_required.approve')
        || in_array($roleName, ['PMO', 'DGM'], true);
@endphp

<div class="mx-auto max-w-full">

    <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Material Requirements</h1>
            <p class="mt-1 text-sm text-gray-500">
                Project-wise requirements, approval and fulfilment tracking.
            </p>
        </div>

        @if($canCreate)
            <a href="{{ route('material-requirements.create') }}"
               class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                + Add Requirement
            </a>
        @endif
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs text-gray-500">Draft</div>
            <div class="mt-1 text-xl font-bold text-yellow-700">{{ $draftCount }}</div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs text-gray-500">Submitted</div>
            <div class="mt-1 text-xl font-bold text-orange-700">{{ $submittedCount }}</div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs text-gray-500">Approved</div>
            <div class="mt-1 text-xl font-bold text-green-700">{{ $approvedCount }}</div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="text-xs text-gray-500">Urgent Open</div>
            <div class="mt-1 text-xl font-bold text-red-700">{{ $urgentCount }}</div>
        </div>
    </div>

    <form method="GET"
          action="{{ route('material-requirements.index') }}"
          class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">

        <div class="grid grid-cols-1 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <input type="date"
                   name="required_date"
                   value="{{ request('required_date') }}"
                   class="{{ $inputClass }}">

            <select name="project_id" class="{{ $inputClass }}">
                <option value="">All Projects</option>

                @foreach($projects as $project)
                    <option value="{{ $project->id }}"
                        {{ (string) request('project_id') === (string) $project->id ? 'selected' : '' }}>
                        {{ $project->project_name }}
                    </option>
                @endforeach
            </select>

            <select name="priority" class="{{ $inputClass }}">
                <option value="">All Priorities</option>

                @foreach(['Low', 'Normal', 'High', 'Urgent'] as $priority)
                    <option value="{{ $priority }}"
                        {{ request('priority') === $priority ? 'selected' : '' }}>
                        {{ $priority }}
                    </option>
                @endforeach
            </select>

            <select name="status" class="{{ $inputClass }}">
                <option value="">All Statuses</option>

                @foreach(['Draft', 'Submitted', 'Approved', 'Rejected', 'Cancelled'] as $status)
                    <option value="{{ $status }}"
                        {{ request('status') === $status ? 'selected' : '' }}>
                        {{ $status }}
                    </option>
                @endforeach
            </select>

            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   class="{{ $inputClass }}"
                   placeholder="Project / Product / Spec / Brand">

            <div class="flex gap-2">
                <button type="submit"
                        class="flex-1 rounded-lg px-4 py-2 text-sm font-semibold bg-brand text-white hover:bg-brand-hover">
                    Filter
                </button>

                <a href="{{ route('material-requirements.index') }}"
                   class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    Clear
                </a>
            </div>
        </div>
    </form>

    {{-- Mobile --}}
    <div class="space-y-3 xl:hidden">
        @forelse($requirements as $requirement)
            @php
                $statusClasses = match($requirement->status) {
                    'Approved' => 'bg-green-100 text-green-800',
                    'Submitted' => 'bg-blue-100 text-blue-800',
                    'Rejected' => 'bg-red-100 text-red-800',
                    'Cancelled' => 'bg-gray-200 text-gray-700',
                    default => 'bg-yellow-100 text-yellow-800',
                };

                $priorityClasses = match($requirement->priority) {
                    'Urgent' => 'bg-red-100 text-red-800',
                    'High' => 'bg-orange-100 text-orange-800',
                    'Normal' => 'bg-blue-100 text-blue-800',
                    default => 'bg-gray-100 text-gray-800',
                };
            @endphp

            <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-xs text-gray-500">
                            MR-{{ str_pad($requirement->id, 4, '0', STR_PAD_LEFT) }}
                            · {{ $requirement->required_date?->format('d M Y') ?? '-' }}
                        </div>

                        <div class="mt-1 font-bold text-gray-800">
                            {{ $requirement->project?->project_name ?? '-' }}
                        </div>
                    </div>

                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClasses }}">
                        {{ $requirement->status }}
                    </span>
                </div>

                <div class="mt-3 space-y-1.5">
                    @foreach($requirement->items->take(2) as $item)
                        <div class="text-sm text-gray-700">
                            <span class="font-semibold">
                                {{ $item->materialType?->material_type_name ?? '-' }}
                            </span>

                            @if($item->specification_text ?: $item->specification?->specification_name)
                                · {{ $item->specification_text ?: $item->specification?->specification_name }}
                            @endif

                            @if($item->brand)
                                · {{ $item->brand->brand_name }}
                            @endif

                            <span class="font-semibold text-blue-700">
                                × {{ formatQuantity($item->required_quantity) }}
                            </span>
                        </div>
                    @endforeach

                    @if($requirement->items->count() > 2)
                        <div class="text-xs text-gray-500">
                            +{{ $requirement->items->count() - 2 }} more in View
                        </div>
                    @endif
                </div>

                <div class="mt-3 flex items-center justify-between">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $priorityClasses }}">
                        {{ $requirement->priority }}
                    </span>
                </div>

                <dl class="mt-3 grid grid-cols-3 divide-x divide-gray-200 rounded-lg bg-gray-50 py-2 text-center">
                    @foreach(['Required' => [$requirement->total_required_quantity, 'text-gray-900'], 'Supplied' => [$requirement->total_fulfilled_quantity, 'text-green-700'], 'Pending' => [$requirement->total_pending_quantity, 'text-orange-700']] as $label => [$quantity, $colour])
                        <div>
                            <dt class="text-xs text-gray-500">{{ $label }}</dt>
                            <dd class="font-semibold {{ $colour }}">{{ formatQuantity($quantity) }}</dd>
                        </div>
                    @endforeach
                </dl>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <a href="{{ route('material-requirements.show', $requirement) }}"
                       class="rounded-lg px-3 py-2 text-center text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                        View
                    </a>

                    @if($requirement->status === 'Draft' && $canEdit)
                        <a href="{{ route('material-requirements.edit', $requirement) }}"
                           class="rounded-lg px-3 py-2 text-center text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            Edit
                        </a>
                    @else
                        <a href="{{ route('material-requirements.pdf', $requirement) }}"
                           class="rounded-lg px-3 py-2 text-center text-sm font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            PDF
                        </a>
                    @endif
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-gray-200 bg-white px-5 py-10 text-center text-gray-500">
                No material requirements found.
            </div>
        @endforelse

        @if($requirements->hasPages())
            <div class="rounded-xl border border-gray-200 bg-white px-3 py-3 shadow-sm">
                {{ $requirements->links() }}
            </div>
        @endif
    </div>

    {{-- Desktop compact register --}}
    <div class="hidden xl:block">
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="table-sticky-actions w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-gray-100 text-[11px] uppercase tracking-wide text-gray-600">
                        <tr>
                            <th class="px-3 py-2 text-left">MR No.</th>
                            <th class="px-3 py-2 text-left">Project</th>
                            <th class="px-3 py-2 text-left">Status</th>
                            <th class="px-3 py-2 text-left">Priority</th>
                            <th class="w-full px-3 py-2 text-left">Products</th>
                            <th class="px-3 py-2 text-right">Required</th>
                            <th class="px-3 py-2 text-right">Supplied</th>
                            <th class="px-3 py-2 text-right">Pending</th>
                            <th class="px-3 py-2 text-left">Actions</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-200">
                        @forelse($requirements as $index => $requirement)
                            @php
                                $priorityClasses = match($requirement->priority) {
                                    'Urgent' => 'bg-red-100 text-red-800',
                                    'High' => 'bg-orange-100 text-orange-800',
                                    'Normal' => 'bg-blue-100 text-blue-800',
                                    default => 'bg-gray-100 text-gray-800',
                                };

                                $statusClasses = match($requirement->status) {
                                    'Approved' => 'bg-green-100 text-green-800',
                                    'Submitted' => 'bg-blue-100 text-blue-800',
                                    'Rejected' => 'bg-red-100 text-red-800',
                    'Cancelled' => 'bg-gray-200 text-gray-700',
                                    default => 'bg-yellow-100 text-yellow-800',
                                };
                            @endphp

                            <tr class="align-top hover:bg-gray-50">
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <div class="font-semibold text-gray-800">MR-{{ str_pad($requirement->id, 4, '0', STR_PAD_LEFT) }}</div>
                                    <div class="mt-0.5 text-xs text-gray-500">{{ $requirement->required_date?->format('d M Y') ?? '-' }}</div>
                                </td>

                                <td class="min-w-[130px] px-3 py-2.5 font-semibold text-gray-800">
                                    {{ $requirement->project?->project_name ?? '-' }}
                                </td>

                                <td class="px-3 py-2.5">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $statusClasses }}">
                                        {{ $requirement->status }}
                                    </span>
                                </td>

                                <td class="px-3 py-2.5">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $priorityClasses }}">
                                        {{ $requirement->priority }}
                                    </span>
                                </td>

                                <td class="px-3 py-2.5">
                                    @foreach($requirement->items->take(2) as $item)
                                        @php($detail = collect([$item->specification_text ?: $item->specification?->specification_name, $item->brand?->brand_name])->filter()->implode(' · '))
                                        <div class="leading-5 text-gray-700">
                                            <span class="font-semibold">{{ $item->materialType?->material_type_name ?? '-' }}</span>
                                            @if($detail)<span class="text-gray-500">· {{ $detail }}</span>@endif
                                        </div>
                                    @endforeach

                                    @if($requirement->items->count() > 2)
                                        <a href="{{ route('material-requirements.show', $requirement) }}" class="text-xs font-semibold text-accent hover:underline">
                                            +{{ $requirement->items->count() - 2 }} more
                                        </a>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-gray-900">{{ formatQuantity($requirement->total_required_quantity) }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-green-700">{{ formatQuantity($requirement->total_fulfilled_quantity) }}</td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold text-orange-700">{{ formatQuantity($requirement->total_pending_quantity) }}</td>

                                <td class="px-3 py-2.5">
                                    <div class="flex w-28 flex-wrap items-center gap-1.5">
                                        <a href="{{ route('material-requirements.show', $requirement) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>

                                        <a href="{{ route('material-requirements.pdf', $requirement) }}" class="action-icon" title="PDF" aria-label="PDF"><x-action-icon name="pdf" /></a>

                                        @if($requirement->status === 'Draft' && $canEdit)
                                            <a href="{{ route('material-requirements.edit', $requirement) }}" class="action-icon" title="Edit" aria-label="Edit"><x-action-icon name="edit" /></a>
                                        @endif

                                        @if($cancellation->allowed($requirement, auth()->user()))
                                            <a href="{{ route('material-requirements.show', $requirement) }}#cancel" class="action-icon action-icon-danger" title="Cancel requirement" aria-label="Cancel requirement"><x-action-icon name="cancel" /></a>
                                        @endif

                                        @if($requirement->status === 'Draft')
                                            <form method="POST"
                                                  action="{{ route('material-requirements.submit', $requirement) }}">
                                                @csrf
                                                @method('PATCH')

                                                <button type="submit"
                                                        onclick="return confirm('Submit this material requirement for approval?')"
                                                        class="h-8 rounded-lg px-3 text-xs font-semibold bg-brand text-white hover:bg-brand-hover">
                                                    Submit
                                                </button>
                                            </form>
                                        @elseif($requirement->status === 'Submitted' && $canApprove)
                                            <form method="POST"
                                                  action="{{ route('material-requirements.approve', $requirement) }}">
                                                @csrf
                                                @method('PATCH')

                                                <button type="submit"
                                                        onclick="return confirm('Approve this material requirement?')"
                                                        class="h-8 rounded-lg px-3 text-xs font-semibold bg-green-700 text-white hover:bg-green-800">
                                                    Approve
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-6 py-10 text-center text-gray-500">
                                    No material requirements found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($requirements->hasPages())
                <div class="border-t border-gray-200 px-4 py-3">
                    {{ $requirements->links() }}
                </div>
            @endif
        </div>
    </div>
</div>

@endsection
