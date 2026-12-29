@extends('layouts.app')

@section('content')

@php
    $canManage = auth()->user()?->hasPermission('construction_work_packages.manage') ?? false;

    $isRoot = is_null($constructionWorkPackage->parent_id);

    $materialCount = $constructionWorkPackage->materialTypes->count();

    $activeMaterialCount = $constructionWorkPackage->activeMaterialTypes->count();
@endphp

<div class="space-y-4">

    {{-- ============================================================
         PAGE HEADER
    ============================================================ --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">

        <div class="flex items-start gap-2">

            <a
                href="{{ route('construction-work-packages.index') }}"
                class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 transition hover:bg-gray-50 hover:text-gray-900"
                title="Back to Work Packages"
            >
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                >
                    <path d="m15 18-6-6 6-6"/>
                </svg>
            </a>

            <div>

                <div class="flex flex-wrap items-center gap-2">

                    <h1 class="tracking-tight text-2xl font-bold text-gray-900">
                        {{ $constructionWorkPackage->name }}
                    </h1>

                    <span class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-1 font-mono text-xs font-bold text-[#10212F]">
                        {{ $constructionWorkPackage->code }}
                    </span>

                    @if($isRoot)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            Construction Group
                        </span>
                    @else
                        <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                            Work Package
                        </span>
                    @endif

                    @if($constructionWorkPackage->is_active)
                        <span class="rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                            Active
                        </span>
                    @else
                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                            Inactive
                        </span>
                    @endif

                </div>

                <p class="mt-1 text-sm text-gray-500">
                    Construction work classification and material mapping details.
                </p>

            </div>

        </div>


        @if($canManage)

            <div class="flex flex-wrap items-center gap-2">

                @if($isRoot)
                    <a
                        href="{{ route('construction-work-packages.create', ['parent_id' => $constructionWorkPackage->id]) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-blue-200 bg-white px-4 py-2.5 text-sm font-semibold text-blue-700 transition hover:bg-blue-50"
                    >
                        + Add Work Package
                    </a>
                @endif

                <a
                    href="{{ route('construction-work-packages.edit', $constructionWorkPackage) }}"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold shadow-sm transition border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                >
                    Edit
                </a>

            </div>

        @endif

    </div>


    {{-- ============================================================
         ALERTS
    ============================================================ --}}
    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif


    {{-- ============================================================
         COMPACT SUMMARY
    ============================================================ --}}
    <div>

        <dl class="sheet-details">

            <dt>Type</dt>
            <dd>{{ $isRoot ? 'Construction Group' : 'Work Package' }}</dd>


            <dt>Sort Order</dt>
            <dd>{{ $constructionWorkPackage->sort_order }}</dd>


            <dt>@if($isRoot) Child Packages @else Material Mappings @endif</dt>
            <dd>
                @if($isRoot)
                    {{ $constructionWorkPackage->children->count() }}
                @else
                    {{ $materialCount }}
                @endif
            </dd>


            <dt>Status</dt>
            <dd>
                <p class="mt-1 text-sm font-bold {{ $constructionWorkPackage->is_active ? 'text-green-700' : 'text-gray-500' }}">
                    {{ $constructionWorkPackage->is_active ? 'Active' : 'Inactive' }}
                </p>
            </dd>

        </dl>

    </div>


    {{-- ============================================================
         BASIC INFORMATION
    ============================================================ --}}
    <div>

        <div class="sheet-title">

            <h2>
                Classification Details
            </h2>

        </div>


        <div class="grid grid-cols-1 md:grid-cols-2">

            <dl class="sheet-details">

                <dt>Code</dt>
                <dd class="font-mono">{{ $constructionWorkPackage->code }}</dd>


                <dt>Name</dt>
                <dd>{{ $constructionWorkPackage->name }}</dd>


                <dt>Parent Construction Group</dt>
                <dd>
                    @if($constructionWorkPackage->parent)

                        <a
                            href="{{ route('construction-work-packages.show', $constructionWorkPackage->parent) }}"
                            class="inline-flex text-blue-700 hover:text-blue-900"
                        >
                            {{ $constructionWorkPackage->parent->code }}
                            —
                            {{ $constructionWorkPackage->parent->name }}
                        </a>

                    @else

                        <p class="text-gray-500">
                            Top-level Construction Group
                        </p>

                    @endif
                </dd>

            </dl>


            <dl class="sheet-details">

                <dt>Related Activity Division</dt>
                <dd>
                    @if($constructionWorkPackage->activityDivision)

                        <div>

                            <p>
                                {{ $constructionWorkPackage->activityDivision->name }}
                            </p>

                            @if($constructionWorkPackage->activityDivision->code)
                                <p class="font-mono text-xs text-gray-500">
                                    {{ $constructionWorkPackage->activityDivision->code }}
                                </p>
                            @endif

                        </div>

                    @else

                        <p class="text-gray-500">
                            No direct Activity Division mapping
                        </p>

                    @endif
                </dd>


                <dt>Sort Order</dt>
                <dd>{{ $constructionWorkPackage->sort_order }}</dd>


                <dt>Status</dt>
                <dd>
                    @if($constructionWorkPackage->is_active)
                        <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700">
                            Active
                        </span>
                    @else
                        <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                            Inactive
                        </span>
                    @endif
                </dd>

            </dl>

        </div>


        @if($constructionWorkPackage->remarks)

            <dl class="sheet-details mt-3">
                <dt>Remarks</dt>
                <dd class="whitespace-pre-line">{{ $constructionWorkPackage->remarks }}</dd>
            </dl>

        @endif

    </div>


    {{-- ============================================================
         ROOT: CHILD WORK PACKAGES
    ============================================================ --}}
    @if($isRoot)

        <div>

            <div class="sheet-title flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2>
                        Work Packages
                    </h2>

                    <p>
                        Selectable packages contained in this Construction Group.
                    </p>
                </div>

                <span class="text-xs font-semibold text-gray-500">
                    {{ $constructionWorkPackage->children->count() }} packages
                </span>

            </div>


            @if($constructionWorkPackage->children->isNotEmpty())

                <div class="overflow-x-auto">

                    <table class="sheet">

                        <thead>
                            <tr>
                                <th>
                                    Code
                                </th>

                                <th>
                                    Work Package
                                </th>

                                <th>
                                    Activity Division
                                </th>

                                <th class="sheet-mid">
                                    Materials
                                </th>

                                <th class="sheet-mid">
                                    Status
                                </th>

                                <th class="sheet-mid">
                                    Action
                                </th>
                            </tr>
                        </thead>


                        <tbody>

                            @foreach($constructionWorkPackage->children as $child)

                                <tr>

                                    <td class="font-mono">
                                        {{ $child->code }}
                                    </td>

                                    <td>
                                        {{ $child->name }}
                                    </td>

                                    <td>
                                        {{ $child->activityDivision?->name ?? $constructionWorkPackage->activityDivision?->name ?? '—' }}
                                    </td>

                                    <td class="sheet-mid">

                                        @if($child->active_material_types_count ?? 0)
                                            <span class="inline-flex min-w-8 justify-center rounded-full bg-blue-50 px-2 py-1 text-xs font-bold text-blue-700">
                                                {{ $child->active_material_types_count }}
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-700">
                                                Empty
                                            </span>
                                        @endif

                                    </td>

                                    <td class="sheet-mid">

                                        @if($child->is_active)
                                            <span class="inline-flex rounded-full bg-green-50 px-2 py-1 text-[11px] font-semibold text-green-700">
                                                Active
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-[11px] font-semibold text-gray-600">
                                                Inactive
                                            </span>
                                        @endif

                                    </td>

                                    <td class="sheet-mid">

                                        <a
                                            href="{{ route('construction-work-packages.show', $child) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>

                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

            @else

                <div class="px-5 py-10 text-center text-sm text-gray-500">
                    No Work Packages have been created under this group.
                </div>

            @endif

        </div>

    @else

        {{-- ========================================================
             CHILD: MATERIAL MAPPINGS
        ========================================================= --}}
        <div>

            <div class="sheet-title flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">

                <div>
                    <h2>
                        Mapped Material Types
                    </h2>

                    <p>
                        Materials currently associated with this Work Package.
                    </p>
                </div>

                <div class="flex items-center gap-3 text-xs text-gray-500">

                    <span>
                        {{ $activeMaterialCount }} active
                    </span>

                    <span>
                        {{ $materialCount }} total
                    </span>

                </div>

            </div>


            @if($constructionWorkPackage->materialTypes->isNotEmpty())

                <div class="overflow-x-auto">

                    <table class="sheet">

                        <thead>
                            <tr>
                                <th>
                                    Material Group
                                </th>

                                <th>
                                    Material Type
                                </th>

                                <th class="sheet-mid">
                                    Unit
                                </th>

                                <th class="sheet-mid">
                                    Preferred
                                </th>

                                <th class="sheet-mid">
                                    Status
                                </th>
                            </tr>
                        </thead>


                        <tbody>

                            @foreach($constructionWorkPackage->materialTypes as $materialType)

                                <tr>

                                    <td>
                                        {{ $materialType->material_group ?: '—' }}
                                    </td>

                                    <td>
                                        {{ $materialType->material_type_name }}
                                    </td>

                                    <td class="sheet-mid">
                                        {{ $materialType->unit?->unit_name ?? $materialType->unit?->name ?? '—' }}
                                    </td>

                                    <td class="sheet-mid">

                                        @if($materialType->pivot?->is_preferred)
                                            <span class="inline-flex rounded-full bg-blue-50 px-2 py-1 text-[11px] font-semibold text-blue-700">
                                                Preferred
                                            </span>
                                        @else
                                            <span class="text-xs text-gray-400">
                                                —
                                            </span>
                                        @endif

                                    </td>

                                    <td class="sheet-mid">

                                        @if($materialType->pivot?->is_active)
                                            <span class="inline-flex rounded-full bg-green-50 px-2 py-1 text-[11px] font-semibold text-green-700">
                                                Active
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-[11px] font-semibold text-gray-600">
                                                Inactive
                                            </span>
                                        @endif

                                    </td>

                                </tr>

                            @endforeach

                        </tbody>

                    </table>

                </div>

            @else

                <div class="px-5 py-10 text-center">

                    <div class="mx-auto max-w-md">

                        <p class="text-sm font-semibold text-gray-700">
                            No Material Types mapped
                        </p>

                        <p class="mt-1 text-xs leading-5 text-gray-500">
                            This is valid. Material mappings will be managed separately in the Material ↔ Work Package Mapping phase.
                        </p>

                    </div>

                </div>

            @endif

        </div>

    @endif


    {{-- ============================================================
         ADMINISTRATIVE ACTIONS
    ============================================================ --}}
    @if($canManage)

        <div class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white px-5 py-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">

            <div>
                <p class="text-sm font-bold text-gray-800">
                    Administrative Actions
                </p>

                <p class="mt-0.5 text-xs text-gray-500">
                    Delete only unused records. Established Work Packages should normally be deactivated instead.
                </p>
            </div>


            <form
                method="POST"
                action="{{ route('construction-work-packages.destroy', $constructionWorkPackage) }}"
                onsubmit="return confirm('Delete this Construction Work Package? This action cannot be undone.');"
            >
                @csrf
                @method('DELETE')

                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-50"
                >
                    Delete
                </button>

            </form>

        </div>

    @endif

</div>

@endsection