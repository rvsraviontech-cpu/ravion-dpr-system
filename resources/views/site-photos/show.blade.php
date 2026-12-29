@extends('layouts.app')

@section('content')
@php
    $statusClasses = $sitePhoto->status === 'Submitted'
        ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
        : 'bg-amber-100 text-amber-800 border-amber-200';

    $photoCount = $sitePhoto->photos->count();

    $locationPath = $sitePhoto->location_path ?: 'General site / No specific location';
    $workPath = $sitePhoto->work_path ?: 'General site photography / No work activity selected';
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between mb-6">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-gray-900">
                    Site Photos #{{ $sitePhoto->id }}
                </h1>

                <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold {{ $statusClasses }}">
                    {{ $sitePhoto->status }}
                </span>
            </div>

            <p class="mt-2 text-sm text-slate-600">
                Daily visual site evidence recorded independently and available for DPR reporting.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if(is_null($sitePhoto->dpr_id))
                <a href="{{ route('site-photos.edit', $sitePhoto) }}"
                   class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold shadow-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Edit Entry
                </a>
            @endif

            <a href="{{ route('site-photos.index') }}"
               class="inline-flex items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold shadow-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                Back to Site Photos
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    {{-- Primary details --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-5">
        <section class="lg:col-span-2">
            <div class="sheet-title">
                <h2>Site Photo Entry</h2>
                <p>Project, date and reporting information.</p>
            </div>

            <dl class="sheet-details">
                <dt>Project</dt>
                <dd>{{ $sitePhoto->project?->project_name ?? '—' }}</dd>

                <dt>Photo Date</dt>
                <dd>{{ $sitePhoto->photo_date?->format('d M Y') ?? '—' }}</dd>

                <dt>Reported By</dt>
                <dd>{{ $sitePhoto->reporter?->name ?? '—' }}</dd>

                <dt>Category</dt>
                <dd>{{ $sitePhoto->category ?: '—' }}</dd>

                <dt>Contractor</dt>
                <dd>{{ $sitePhoto->contractor?->contractor_name ?? $sitePhoto->contractor?->name ?? 'Not Applicable' }}</dd>

                <dt>Submitted At</dt>
                <dd>{{ $sitePhoto->submitted_at?->format('d M Y, h:i A') ?? '—' }}</dd>
            </dl>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold text-slate-900">DPR Integration</h2>
            </div>

            <div class="p-5">
                @if($sitePhoto->dpr_id)
                    <div class="rounded-lg border border-blue-200 bg-blue-50 p-4">
                        <div class="text-sm font-semibold text-blue-900">Linked to DPR</div>
                        <div class="mt-1 text-sm text-blue-700">DPR #{{ $sitePhoto->dpr_id }}</div>
                        <p class="mt-3 text-xs leading-5 text-blue-700">
                            This entry is protected from normal editing or deletion because it is linked to a DPR.
                        </p>
                    </div>
                @else
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <div class="text-sm font-semibold text-slate-800">Not yet linked</div>
                        <p class="mt-2 text-xs leading-5 text-slate-600">
                            This entry remains independent site evidence and can be included in the DPR later.
                        </p>
                    </div>
                @endif
            </div>
        </section>
    </div>

    {{-- Location and work classification --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-5">
        <section>
            <div class="sheet-title">
                <h2>Photo Location</h2>
                <p>Most specific recorded project location.</p>
            </div>

            <div>
                <div class="rounded-lg bg-slate-50 px-4 py-3 text-sm font-medium text-slate-800">
                    {{ $locationPath }}
                </div>

                <dl class="sheet-details mt-3">
                    <dt>Block</dt>
                    <dd>{{ $sitePhoto->block?->name ?? '—' }}</dd>
                    <dt>Floor</dt>
                    <dd>{{ $sitePhoto->floor?->name ?? '—' }}</dd>
                    <dt>Unit / Flat</dt>
                    <dd>{{ $sitePhoto->unit?->name ?? '—' }}</dd>
                    <dt>Room / Space</dt>
                    <dd>{{ $sitePhoto->room?->name ?? '—' }}</dd>
                    <dt>Sub-space / Element</dt>
                    <dd class="sheet-wide">{{ $sitePhoto->subspace?->name ?? '—' }}</dd>
                </dl>
            </div>
        </section>

        <section>
            <div class="sheet-title">
                <h2>Work Classification</h2>
                <p>Canonical Work Execution Catalogue classification.</p>
            </div>

            <div>
                <div class="rounded-lg bg-slate-50 px-4 py-3 text-sm font-medium text-slate-800">
                    {{ $workPath }}
                </div>

                <dl class="sheet-details mt-3">
                    <dt>Work Package</dt>
                    <dd>{{ $sitePhoto->workPackage?->name ?? '—' }}</dd>
                    <dt>Work Section</dt>
                    <dd>{{ $sitePhoto->workSection?->name ?? '—' }}</dd>
                    <dt>Work Activity</dt>
                    <dd>{{ $sitePhoto->workActivity?->name ?? '—' }}</dd>
                </dl>
            </div>
        </section>
    </div>

    {{-- Description --}}
    @if($sitePhoto->title || $sitePhoto->remarks)
        <section class="mb-5">
            <div class="sheet-title">
                <h2>Description & Remarks</h2>
            </div>

            <dl class="sheet-details">
                @if($sitePhoto->title)
                    <dt>Title</dt>
                    <dd>{{ $sitePhoto->title }}</dd>
                @endif

                @if($sitePhoto->remarks)
                    <dt>Remarks</dt>
                    <dd class="whitespace-pre-line">{{ $sitePhoto->remarks }}</dd>
                @endif
            </dl>
        </section>
    @endif

    {{-- Photo gallery --}}
    <section>
        <div class="sheet-title flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2>Photographic Evidence</h2>
                <p>
                    Click any photograph to view it at full size.
                </p>
            </div>

            <span class="inline-flex w-fit items-center rounded-full bg-violet-100 px-3 py-1 text-xs font-semibold text-violet-800">
                {{ $photoCount }} {{ \Illuminate\Support\Str::plural('Photo', $photoCount) }}
            </span>
        </div>

        <div>
            @forelse($sitePhoto->photos as $photo)
                @if($loop->first)
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                @endif

                <article class="overflow-hidden">
                    <button type="button"
                            class="group relative block w-full bg-slate-100 text-left"
                            onclick="openSitePhotoModal(
                                @js(asset('storage/' . $photo->file_path)),
                                @js($photo->display_caption),
                                @js($photo->photo_type)
                            )">
                        <img src="{{ asset('storage/' . $photo->file_path) }}"
                             alt="{{ $photo->display_caption }}"
                             loading="lazy"
                             class="h-64 w-full object-cover transition duration-200 group-hover:scale-[1.01]">

                        <span class="absolute right-3 top-3 rounded-full bg-black/70 px-2.5 py-1 text-xs font-semibold text-white">
                            View Full Size
                        </span>
                    </button>

                    <div>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                {{ $photo->photo_type }}
                            </span>

                            <span class="text-xs text-slate-500">
                                Photo #{{ $photo->sort_order ?: $loop->iteration }}
                            </span>
                        </div>

                        @if($photo->caption)
                            <p class="mt-3 text-sm font-medium leading-6 text-slate-800">
                                {{ $photo->caption }}
                            </p>
                        @endif

                        <dl class="sheet-details mt-3">
                            <dt>Captured</dt>
                            <dd>{{ $photo->captured_at?->format('d M Y, h:i A') ?? 'Not recorded' }}</dd>

                            <dt>Uploaded By</dt>
                            <dd>{{ $photo->uploader?->name ?? '—' }}</dd>

                            @if($photo->file_size)
                                <dt>File Size</dt>
                                <dd>{{ number_format($photo->file_size / 1024 / 1024, 2) }} MB</dd>
                            @endif
                        </dl>
                    </div>
                </article>

                @if($loop->last)
                    </div>
                @endif
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
                    <div class="text-sm font-semibold text-slate-700">No photographs found</div>
                    <p class="mt-1 text-sm text-slate-500">This entry currently has no photographic evidence.</p>
                </div>
            @endforelse
        </div>
    </section>
</div>

{{-- Full-size photo modal --}}
<div id="sitePhotoModal"
     class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/90 p-3 sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="sitePhotoModalTitle"
     onclick="closeSitePhotoModal(event)">

    <div class="relative flex max-h-full w-full max-w-6xl flex-col overflow-hidden rounded-xl bg-slate-950 shadow-2xl"
         onclick="event.stopPropagation()">

        <div class="flex items-center justify-between gap-4 border-b border-white/10 px-4 py-3 text-white">
            <div class="min-w-0">
                <div id="sitePhotoModalType" class="text-xs font-semibold uppercase tracking-wide text-slate-300"></div>
                <div id="sitePhotoModalTitle" class="truncate text-sm font-semibold sm:text-base"></div>
            </div>

            <button type="button"
                    onclick="closeSitePhotoModal()"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-white/10 text-xl text-white hover:bg-white/20"
                    aria-label="Close full-size photograph">
                &times;
            </button>
        </div>

        <div class="flex min-h-0 flex-1 items-center justify-center overflow-auto p-2 sm:p-4">
            <img id="sitePhotoModalImage"
                 src=""
                 alt=""
                 class="max-h-[80vh] max-w-full object-contain">
        </div>
    </div>
</div>

<script>
    function openSitePhotoModal(src, caption, type) {
        const modal = document.getElementById('sitePhotoModal');
        const image = document.getElementById('sitePhotoModalImage');
        const title = document.getElementById('sitePhotoModalTitle');
        const typeLabel = document.getElementById('sitePhotoModalType');

        image.src = src;
        image.alt = caption || type || 'Site Photo';
        title.textContent = caption || type || 'Site Photo';
        typeLabel.textContent = type || '';

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    }

    function closeSitePhotoModal(event = null) {
        if (event && event.target !== event.currentTarget) {
            return;
        }

        const modal = document.getElementById('sitePhotoModal');
        const image = document.getElementById('sitePhotoModalImage');

        modal.classList.add('hidden');
        modal.classList.remove('flex');
        image.src = '';
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSitePhotoModal();
        }
    });
</script>
@endsection
