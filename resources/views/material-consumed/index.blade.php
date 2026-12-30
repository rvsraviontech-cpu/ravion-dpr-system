@extends('layouts.app')

@section('content')
@php
    $inputClass = 'h-11 w-full rounded-lg border-gray-300 text-sm shadow-sm lg:h-10';
    $user = auth()->user();
    $canCreate = $user->hasPermission('material_consumed.create');
    $canEdit = $canCreate || $user->hasPermission('material_consumed.edit');
    $canApprove = $user->hasPermission('material_consumed.approve');
    $statusClass = fn (?string $status) => match ($status) {
        'Approved' => 'bg-green-100 text-green-800',
        'Submitted' => 'bg-blue-100 text-blue-800',
        'Rejected' => 'bg-red-100 text-red-800',
        default => 'bg-yellow-100 text-yellow-800',
    };
    // Old entries hold one material on the entry itself.
    $materials = fn ($entry) => $entry->items->isNotEmpty()
        ? $entry->items->map(fn ($item) => [
            'name' => $item->materialType?->material_type_name ?? '-',
            'details' => collect([$item->materialVariant?->variant_name, $item->specification?->specification_name, $item->grade?->grade_name, $item->brand?->brand_name])->filter()->unique()->implode(' · '),
            'used' => formatQuantity($item->quantity_consumed).' '.($item->unit?->unit_code ?: $item->unit?->unit_name),
            'wasted' => (float) $item->wastage_quantity > 0 ? formatQuantity($item->wastage_quantity) : null,
        ])
        : collect([[
            'name' => $entry->material?->material_name ?? '-', 'details' => '',
            'used' => trim(formatQuantity($entry->quantity_consumed).' '.$entry->unit),
            'wasted' => (float) $entry->wastage_quantity > 0 ? formatQuantity($entry->wastage_quantity) : null,
        ]]);
    $workOf = fn ($entry) => $entry->items->toBase()->map(fn ($item) => $item->activity?->activity_name ?? $item->activityDivision?->name)
        ->push($entry->activity?->activity_name)->filter()->unique()->implode(', ');
    $placeOf = fn ($entry) => collect([$entry->block, $entry->floor, $entry->getRelation('unit'), $entry->room, $entry->subspace])->filter()->pluck('name')->implode(' / ');
    $cards = [
        ['Entries today', $counts['today'], 'text-blue-700', ['consumed_date' => today()->toDateString()]],
        ['With wastage today', $counts['wastage'], 'text-red-700', ['consumed_date' => today()->toDateString()]],
        ['Draft', $counts['Draft'] ?? 0, 'text-yellow-700', ['status' => 'Draft']],
        ['Waiting for approval', $counts['Submitted'] ?? 0, 'text-orange-700', ['status' => 'Submitted']],
        ['Approved', $counts['Approved'] ?? 0, 'text-green-700', ['status' => 'Approved']],
    ];
    $filtered = collect(['consumed_date', 'project_id', 'status', 'search'])->contains(fn ($field) => request()->filled($field));
@endphp

<div class="mx-auto max-w-full">
    <div class="mb-5 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Material Consumed</h1>
            <p class="mt-1 text-gray-500">What each site used and wasted. Approved entries leave the stock.</p>
        </div>
        @if($canCreate)
            <a href="{{ route('material-consumed.create') }}" class="btn btn-primary max-sm:min-h-12">+ Add Material Consumed</a>
        @endif
    </div>

    @if(session('success'))
        <div class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-800">{{ session('error') }}</div>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        @foreach($cards as [$label, $count, $colour, $filter])
            <a href="{{ route('material-consumed.index', $filter) }}" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm hover:border-accent">
                <p class="text-sm text-gray-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-bold {{ $colour }}">{{ $count }}</p>
            </a>
        @endforeach
    </div>

    <div class="mb-5" x-data="{ open: {{ $filtered ? 'true' : 'false' }} }">
        <button type="button" @click="open = !open" :aria-expanded="open" class="btn btn-secondary mb-3 min-h-11 w-full lg:hidden">Filters</button>
        <form method="GET" action="{{ route('material-consumed.index') }}" :class="open ? '' : 'max-lg:hidden'"
              class="grid gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto] lg:items-end">
            <label><span class="mb-1 block text-sm font-semibold text-gray-700">Date</span>
                <input type="date" name="consumed_date" value="{{ request('consumed_date') }}" class="{{ $inputClass }}">
            </label>
            <label><span class="mb-1 block text-sm font-semibold text-gray-700">Project</span>
                <select name="project_id" class="{{ $inputClass }}">
                    <option value="">All Projects</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" @selected((string) request('project_id') === (string) $project->id)>{{ $project->project_name }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="mb-1 block text-sm font-semibold text-gray-700">Status</span>
                <select name="status" class="{{ $inputClass }}">
                    <option value="">All Statuses</option>
                    @foreach(['Draft', 'Submitted', 'Approved'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="mb-1 block text-sm font-semibold text-gray-700">Search</span>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Material, brand, contractor" class="{{ $inputClass }}">
            </label>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary min-h-10 flex-1">Filter</button>
                <a href="{{ route('material-consumed.index') }}" class="btn btn-secondary min-h-10 flex-1">Clear</a>
            </div>
        </form>
    </div>

    {{-- Phone --}}
    <div class="space-y-3 lg:hidden">
        @foreach($materialConsumeds as $entry)
            @php($rows = $materials($entry))
            <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <a href="{{ route('material-consumed.show', $entry) }}" class="block">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="break-words font-bold text-gray-900">{{ $entry->project?->project_name ?? '-' }}</h2>
                            <p class="text-sm text-gray-600">#{{ $entry->id }} · {{ $entry->consumed_date?->format('d M Y') }}@if($placeOf($entry)) · {{ $placeOf($entry) }}@endif</p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass($entry->status) }}">{{ $entry->status }}</span>
                    </div>
                    <ul class="mt-3 space-y-1.5 text-sm">
                        @foreach($rows->take(2) as $row)
                            <li class="flex justify-between gap-3">
                                <span class="min-w-0 break-words text-gray-800">{{ $row['name'] }}@if($row['details']) <span class="text-gray-500">{{ $row['details'] }}</span>@endif</span>
                                <span class="shrink-0 text-right font-semibold text-gray-900">{{ $row['used'] }}@if($row['wasted'])<span class="block text-xs text-red-700">{{ $row['wasted'] }} wasted</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                    @if($rows->count() > 2)<p class="mt-1.5 text-sm font-semibold text-accent">+{{ $rows->count() - 2 }} more</p>@endif
                    @if($workOf($entry))<p class="mt-2 break-words text-sm text-gray-600">{{ $workOf($entry) }}</p>@endif
                </a>
                @if($entry->status === 'Draft' && $entry->return_reason)
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Sent back: {{ $entry->return_reason }}</p>
                @endif
                <div class="mt-3 flex gap-2">
                    <a href="{{ route('material-consumed.show', $entry) }}" class="btn btn-secondary min-h-11 flex-1">{{ $entry->status === 'Submitted' && $canApprove ? 'Review' : 'View' }}</a>
                    @if($entry->status === 'Draft' && $canEdit)
                        <a href="{{ route('material-consumed.edit', $entry) }}" class="btn btn-secondary min-h-11 flex-1">Edit</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    {{-- PC --}}
    @if($materialConsumeds->isNotEmpty())
        <div class="hidden overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm lg:block">
            <table class="table-sticky-actions w-full min-w-[940px] text-[13px] text-gray-700">
                <thead class="bg-slate-100 text-left text-[11px] font-bold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-3 py-3">No.</th>
                        <th class="px-3 py-3">Date</th>
                        <th class="px-3 py-3">Project</th>
                        <th class="px-3 py-3">Materials used</th>
                        <th class="px-3 py-3">Work</th>
                        <th class="px-3 py-3">Entered by</th>
                        <th class="px-3 py-3">Status</th>
                        <th class="px-3 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach($materialConsumeds as $entry)
                        @php($rows = $materials($entry))
                        <tr class="align-top hover:bg-slate-50">
                            <td class="px-3 py-2.5 font-semibold text-gray-500">#{{ $entry->id }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5">{{ $entry->consumed_date?->format('d M Y') ?? '-' }}</td>
                            <td class="max-w-[190px] px-3 py-2.5">
                                <div class="font-semibold text-gray-900">{{ $entry->project?->project_name ?? '-' }}</div>
                                @if($placeOf($entry))<div class="text-xs text-gray-500">{{ $placeOf($entry) }}</div>@endif
                            </td>
                            <td class="min-w-[270px] px-3 py-2.5">
                                @foreach($rows->take(2) as $row)
                                    <div class="flex justify-between gap-3 {{ $loop->first ? '' : 'mt-1' }}">
                                        <span class="min-w-0"><span class="font-semibold text-gray-900">{{ $row['name'] }}</span>@if($row['details']) <span class="text-xs text-gray-500">{{ $row['details'] }}</span>@endif</span>
                                        <span class="shrink-0 text-right font-semibold tabular-nums">{{ $row['used'] }}@if($row['wasted'])<span class="block text-xs text-red-700">{{ $row['wasted'] }} wasted</span>@endif</span>
                                    </div>
                                @endforeach
                                @if($rows->count() > 2)
                                    <a href="{{ route('material-consumed.show', $entry) }}" class="mt-1 inline-block text-xs font-semibold text-accent hover:underline">+{{ $rows->count() - 2 }} more</a>
                                @endif
                            </td>
                            <td class="max-w-[190px] px-3 py-2.5">
                                <div class="line-clamp-2" title="{{ $workOf($entry) }}">{{ $workOf($entry) ?: '-' }}</div>
                                @if($entry->contractor)<div class="text-xs text-gray-500">{{ $entry->contractor->contractor_name }}</div>@endif
                            </td>
                            <td class="px-3 py-2.5">{{ $entry->engineer?->name ?? '-' }}</td>
                            <td class="px-3 py-2.5">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $statusClass($entry->status) }}">{{ $entry->status }}</span>
                                @if($entry->status === 'Draft' && $entry->return_reason)<div class="mt-1 text-xs font-semibold text-amber-800" title="{{ $entry->return_reason }}">Sent back</div>@endif
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-1.5">
                                    <a href="{{ route('material-consumed.show', $entry) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>
                                    @if($entry->status === 'Draft' && $canEdit)
                                        <a href="{{ route('material-consumed.edit', $entry) }}" class="action-icon" title="Edit" aria-label="Edit"><x-action-icon name="edit" /></a>
                                        <form method="POST" action="{{ route('material-consumed.destroy', $entry) }}" onsubmit="return confirm('Delete this draft?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="action-icon action-icon-danger" title="Delete" aria-label="Delete"><x-action-icon name="delete" /></button>
                                        </form>
                                    @endif
                                    @if($entry->status === 'Submitted' && $canApprove)
                                        <a href="{{ route('material-consumed.show', $entry) }}" class="btn btn-success px-2.5 py-1.5 text-xs">Review</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($materialConsumeds->hasPages())<div class="mt-4">{{ $materialConsumeds->links() }}</div>@endif
    @else
        <div class="rounded-xl border border-gray-200 bg-white px-5 py-12 text-center shadow-sm">
            <p class="font-semibold text-gray-700">{{ $filtered ? 'No entry matches the filters.' : 'No material consumed has been entered yet.' }}</p>
        </div>
    @endif
</div>
@endsection
