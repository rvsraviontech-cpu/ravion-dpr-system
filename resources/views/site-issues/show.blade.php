@extends('layouts.app')

@section('content')

@php
    $priorityClass = match($siteIssue->priority) {
        'Low' => 'bg-gray-100 text-gray-700',
        'Medium' => 'bg-blue-100 text-blue-800',
        'High' => 'bg-orange-100 text-orange-800',
        'Critical' => 'bg-red-100 text-red-800',
        default => 'bg-gray-100 text-gray-700',
    };

    $statusClass = match($siteIssue->status) {
        'Open' => 'bg-red-100 text-red-800',
        'Assigned' => 'bg-blue-100 text-blue-800',
        'In Progress' => 'bg-orange-100 text-orange-800',
        'Resolved' => 'bg-green-100 text-green-800',
        'Verified' => 'bg-emerald-100 text-emerald-800',
        'Closed' => 'bg-slate-200 text-slate-800',
        default => 'bg-gray-100 text-gray-700',
    };
@endphp

<div class="mx-auto max-w-full">

    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">
                Site Issue Details
            </h1>

            <p class="mt-1 text-gray-500">
                Complete issue information, location, escalation, resolution and photographic evidence.
            </p>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            <a href="{{ route('site-issues.index') }}"
               class="rounded-lg px-5 py-3 text-center font-semibold sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Back
            </a>

            <a href="{{ route('site-issues.edit', $siteIssue) }}"
               class="rounded-lg px-5 py-3 text-center font-semibold sm:py-2.5 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Edit Issue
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

    {{-- Summary --}}
    <div>

        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">

            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-xl font-bold text-gray-800 sm:text-2xl">
                        {{ $siteIssue->title }}
                    </h2>

                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $priorityClass }}">
                        {{ $siteIssue->priority }}
                    </span>

                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $statusClass }}">
                        {{ $siteIssue->status }}
                    </span>
                </div>

                <div class="mt-2 text-sm text-gray-500">
                    {{ $siteIssue->issue_type }}
                </div>
            </div>

            <div class="text-sm text-gray-500">
                Issue #{{ $siteIssue->id }}
            </div>

        </div>

        <dl class="sheet-details mt-3">

            <dt>Project</dt>
            <dd>{{ $siteIssue->project?->project_name ?? '-' }}</dd>

            <dt>Issue Date</dt>
            <dd>{{ $siteIssue->issue_date?->format('d M Y') ?? '-' }}</dd>

            <dt>Reported By</dt>
            <dd>{{ $siteIssue->creator?->name ?? '-' }}</dd>

            <dt>DPR Link</dt>
            <dd>
                @if($siteIssue->is_dpr_linked)
                    <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800">
                        Linked to DPR #{{ $siteIssue->dpr_id }}
                    </span>
                @else
                    <span class="inline-flex rounded-full bg-yellow-100 px-3 py-1 text-xs font-semibold text-yellow-800">
                        Not Linked
                    </span>
                @endif
            </dd>

        </dl>
    </div>

    {{-- Location --}}
    <div class="mt-6">

        <x-rds.section-title compact title="Issue Location" />

        <dl class="sheet-details">

            <dt>Block</dt>
            <dd>{{ $siteIssue->block?->name ?? '-' }}</dd>

            <dt>Floor</dt>
            <dd>{{ $siteIssue->floor?->name ?? '-' }}</dd>

            <dt>Unit / Flat</dt>
            <dd>{{ $siteIssue->unit?->name ?? '-' }}</dd>

            <dt>Room / Space</dt>
            <dd>{{ $siteIssue->room?->name ?? '-' }}</dd>

            <dt>Sub-space / Element</dt>
            <dd>{{ $siteIssue->subspace?->name ?? '-' }}</dd>

        </dl>

        @if($siteIssue->location_path)
            <div class="mt-5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                {{ $siteIssue->location_path }}
            </div>
        @endif
    </div>

    {{-- Activity + Responsibility --}}
    <div class="mt-5">
        <x-rds.section-title compact title="Activity & Responsibility" />

        <dl class="sheet-details">
            <dt>Related Activity</dt>
            <dd class="sheet-wide">
                {{ $siteIssue->activity?->activity_name ?? '-' }}
                @if($siteIssue->related_activity)
                    <div class="text-gray-600">{{ $siteIssue->related_activity }}</div>
                @endif
            </dd>
            <dt>Responsible</dt>
            <dd>{{ $siteIssue->responsible_person ?: '-' }}</dd>
            <dt>Target Closure</dt>
            <dd>{{ $siteIssue->target_closure_date?->format('d M Y') ?? '-' }}</dd>
            <dt>Actual Closure</dt>
            <dd>{{ $siteIssue->actual_closure_date?->format('d M Y') ?? '-' }}</dd>
            <dt>Escalation</dt>
            <dd class="sheet-wide">
                @if($siteIssue->escalated_to_management)
                    <span class="font-semibold text-red-700">Escalated to Management</span>
                @endif
                @if($siteIssue->escalated_to_management && $siteIssue->escalated_to_pmo), @endif
                @if($siteIssue->escalated_to_pmo)
                    <span class="font-semibold text-orange-700">Escalated to PMO</span>
                @endif
                @if(! $siteIssue->escalated_to_pmo && ! $siteIssue->escalated_to_management)
                    No escalation.
                @endif
            </dd>
        </dl>
    </div>

    {{-- Description, cause and resolution --}}
    <div class="mt-5">
        <x-rds.section-title compact title="Issue Notes" />

        <dl class="sheet-details">
            <dt>Description</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $siteIssue->description ?: '-' }}</dd>
            <dt>Root Cause</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $siteIssue->root_cause ?: '-' }}</dd>
            <dt>Resolution</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $siteIssue->resolution ?: '-' }}</dd>
            <dt>Remarks</dt>
            <dd class="sheet-wide whitespace-pre-line">{{ $siteIssue->remarks ?: '-' }}</dd>
        </dl>
    </div>

    {{-- Photos --}}
    <div class="mt-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">

        <x-rds.section-title compact title="Site Issue Photos">
            <x-slot:actions>
                <span class="rounded-full bg-purple-100 px-3 py-1 text-xs font-semibold text-purple-800">
                    {{ $siteIssue->photos->count() }} Photo{{ $siteIssue->photos->count() === 1 ? '' : 's' }}
                </span>
            </x-slot:actions>
        </x-rds.section-title>

        @if($siteIssue->photos->isNotEmpty())

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">

                @foreach($siteIssue->photos as $photo)

                    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

                        <a href="{{ $photo->file_url }}"
                           target="_blank"
                           rel="noopener">
                            <img src="{{ $photo->file_url }}"
                                 alt="{{ $photo->display_caption }}"
                                 class="h-56 w-full bg-gray-100 object-cover">
                        </a>

                        <div class="p-4">

                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700">
                                    {{ $photo->photo_type }}
                                </span>

                                @if($photo->file_size)
                                    <span class="text-xs text-gray-500">
                                        {{ $photo->formatted_file_size }}
                                    </span>
                                @endif
                            </div>

                            <div class="mt-3 text-sm font-medium text-gray-800">
                                {{ $photo->display_caption }}
                            </div>

                            @if($photo->uploader)
                                <div class="mt-2 text-xs text-gray-500">
                                    Uploaded by {{ $photo->uploader->name }}
                                </div>
                            @endif

                        </div>

                    </div>

                @endforeach

            </div>

        @else

            <div class="rounded-lg border border-dashed border-gray-300 px-5 py-10 text-center text-sm text-gray-500">
                No photographs were uploaded for this Site Issue.
            </div>

        @endif
    </div>

    {{-- Record Information --}}
    <div class="mt-6">

        <x-rds.section-title compact title="Record Information" />

        <dl class="sheet-details">

            <dt>Created</dt>
            <dd>{{ $siteIssue->created_at?->format('d M Y, h:i A') ?? '-' }}</dd>

            <dt>Last Updated</dt>
            <dd>{{ $siteIssue->updated_at?->format('d M Y, h:i A') ?? '-' }}</dd>

            <dt>Record ID</dt>
            <dd>#{{ $siteIssue->id }}</dd>

        </dl>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-3 sm:flex sm:flex-wrap">

        <a href="{{ route('site-issues.edit', $siteIssue) }}"
           class="rounded-xl px-6 py-3 text-center font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
            Edit Issue
        </a>

        <a href="{{ route('site-issues.index') }}"
           class="rounded-xl px-6 py-3 text-center font-semibold border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
            Back to Register
        </a>

    </div>

</div>

@endsection
