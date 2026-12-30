@extends('layouts.app')

@section('content')
@php
    $isWorkDoneReviewer = in_array(auth()->user()?->role?->name, ['PMO', 'Admin'], true);
    $workDoneStatus = $workDone->status ?? 'Draft';
    // Resolve canonical operation titles in one query, without changing the Work Done controller.
    // Column names are inspected because the Work Done Bible schema has evolved across phases.
    $operationLabels = collect();
    $operationIds = $workDone->items->pluck('bible_operation_id')->filter()->unique()->values();
    if ($operationIds->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('work_done_bible_operations')) {
        $operationColumns = \Illuminate\Support\Facades\Schema::getColumnListing('work_done_bible_operations');
        $titleColumn = collect(['micro_operation','operation_name','micro_operation_name','name','title','work_name','description','operation_title','display_name','label'])
            ->first(fn ($column) => in_array($column, $operationColumns, true));
        if ($titleColumn) {
            $operationLabels = \Illuminate\Support\Facades\DB::table('work_done_bible_operations')
                ->whereIn('id', $operationIds)->pluck($titleColumn, 'id');
        }
    }

@endphp
<style>
/* Scoped styles: do not modify the Create form or global ERP theme. */
.wd-view { --wd-navy:#10212f; --wd-border:#dfe7f0; color:#233446; }
.wd-view .wd-activity { border:1px solid #d9e3ee; box-shadow:0 3px 14px rgba(16,33,47,.055); }
.wd-view .wd-activity-head { background:#0F2A52; border-color:#0F2A52; }
.wd-view .wd-activity-head h2 { color:#fff; }
.wd-view .wd-activity-head p { color:#c7d5e1; }
.wd-view .wd-panel { border:1px solid var(--wd-border); overflow:hidden; background:#fff; }
.wd-view .wd-panel-head { padding:7px 12px; border-bottom:1px solid var(--wd-border); display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px; }
.wd-view .wd-panel-head h3 { margin:0; color:#10212f; font-weight:600; font-size:14px; }
.wd-view .wd-panel--remarks { border-left:4px solid #66788a; background:#f8fafc; padding:12px 15px; }
.wd-view .wd-panel .wd-table-wrap { padding:12px; }
.wd-view .wd-photo { transition:transform .15s ease, box-shadow .15s ease; }
.wd-view .wd-photo:hover { transform:translateY(-2px); box-shadow:0 5px 16px rgba(16,33,47,.13); }
/* Compact PMO review accordion */
.wd-view .wd-activity > summary { list-style:none; cursor:pointer; }
.wd-view .wd-activity > summary::-webkit-details-marker { display:none; }
.wd-view .wd-activity > summary:focus-visible { outline:3px solid #60a5fa; outline-offset:-3px; }
.wd-view .wd-activity .wd-chevron { transition:transform .18s ease; }
.wd-view .wd-activity[open] .wd-chevron { transform:rotate(180deg); }
.wd-view .wd-activity:not([open]) { box-shadow:none; }
</style>
<div class="wd-view mx-auto max-w-full space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Daily Work Execution</h1>
            <p class="mt-1 text-sm text-slate-500">Saved work activities and informational resource usage</p>
        </div>
        <div class="flex gap-2">
            @if(in_array($workDoneStatus, ['Draft', 'Returned'], true) && (int) $workDone->user_id === (int) auth()->id() && $workDone->items->contains(fn ($item) => $item->dpr_id === null))
                <a href="{{ route('work-done.edit', $workDone) }}" class="btn btn-secondary">Edit</a>
            @endif
            @if($isWorkDoneReviewer)
                <a href="{{ route('work-done.review.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Back to PMO Review Queue</a>
            @else
                <a href="{{ route('work-done.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Back to Work Done</a>
            @endif
        </div>
    </div>
    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif
    <div>
        <dl class="sheet-details">
            <dt>Project</dt>
            <dd>{{ $workDone->project?->project_name ?? '—' }}</dd>
            <dt>Work date</dt>
            <dd>{{ $workDone->work_date?->format('d M Y') ?? '—' }}</dd>
            <dt>Engineer</dt>
            <dd>{{ $workDone->engineer?->name ?? '—' }}</dd>
        </dl>
        @if($workDone->remarks)
            <div class="mt-4 border-t border-slate-100 pt-3 text-sm"><span class="font-semibold">Daily remarks:</span> {{ $workDone->remarks }}</div>
        @endif
    </div>
    {{-- Entry-level status and PMO decisions (not per-activity). --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-slate-900">Work Done Review Status</p>
                <p class="mt-1 text-xs text-slate-500">{{ $workDone->items->count() }} activities in this daily entry</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $workDoneStatus === 'Verified' ? 'bg-emerald-100 text-emerald-800' : ($workDoneStatus === 'Returned' ? 'bg-amber-100 text-amber-800' : ($workDoneStatus === 'Submitted' ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-700')) }}">
                {{ $workDoneStatus === 'Verified' ? 'Verified & Locked' : ($workDoneStatus === 'Returned' ? 'Returned for Correction' : ($workDoneStatus === 'Submitted' ? 'Pending PMO Approval' : 'Draft')) }}
            </span>
        </div>
        @if($isWorkDoneReviewer && $workDoneStatus === 'Submitted')
      <div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">Review each activity below. The daily entry is finalized automatically after every activity is verified.</div>
    @endif
    @if($workDone->status === 'Draft' && (int)$workDone->user_id === (int)auth()->id())
  @if($workDone->items->contains(fn ($item) => $item->labours->isEmpty()))
    <p class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Some activities have no labour yet. Tap Edit to choose who did them before you submit.</p>
  @endif
  <form method="POST" class="my-3" action="{{ route('work-done.review.submit',$workDone) }}" onsubmit="return confirm('Submit this Work Done entry for PMO review?')">
    @csrf
    <button class="rounded-lg px-4 py-2 bg-brand text-white hover:bg-brand-hover">Submit for PMO Review</button>
  </form>
@endif
@if($workDone->status === 'Returned')<div class="rounded border border-amber-200 bg-amber-50 p-3 text-amber-900">PMO corrections: {{ $workDone->review_remarks }}</div>@endif

    @forelse($workDone->items as $item)
        @php
            $materials = $reportedMaterials->get($item->id, collect());
            $machinery = $reportedMachinery->get($item->id, collect());
        @endphp

        
        <details class="wd-activity overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" {{ $loop->first ? 'open' : '' }}>
            <summary class="wd-activity-head flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    @php
                        $operationTitle = $operationLabels->get($item->bible_operation_id)
                            ?: ($item->workActivity?->name ?? null)
                            ?: ($item->workActivity?->activity_name ?? null)
                            ?: ($item->activity?->activity_name ?? null)
                            ?: ($item->activity_name ?? null)
                            ?: ($item->bible_operation_id ? 'Operation #'.$item->bible_operation_id : 'Activity name unavailable');
                    @endphp
                    <h2 class="font-bold text-slate-800">Work Activity {{ $loop->iteration }} — {{ $operationTitle }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $item->location_path ?: 'Location not specified' }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">{{ $item->execution_status }}</span>
                    @if($item->dpr_id)<span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">DPR linked</span>@endif
                    <span class="wd-chevron text-white" aria-hidden="true">⌄</span>
                </div>
            </summary>
            <div class="px-5 pt-3 text-sm">
                @php $itemReviewStatus = $item->review_status ?? 'Draft'; @endphp
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-semibold">PMO review: {{ $itemReviewStatus }}</span>
                    @if($itemReviewStatus === 'Returned' && $item->review_remarks)
                        <span class="rounded bg-amber-50 px-3 py-2 text-amber-900">Correction: {{ $item->review_remarks }}</span>
                    @endif
                </div>
                @if($isWorkDoneReviewer && $workDoneStatus === 'Submitted' && $itemReviewStatus === 'Submitted')
                    <div class="mt-3 flex flex-wrap gap-3">
                        <form method="POST" action="{{ route('work-done.review.item.verify', [$workDone, $item]) }}" onsubmit="return confirm('Verify this activity?')">@csrf
                            <button class="rounded-lg px-4 py-2 font-semibold bg-green-700 text-white hover:bg-green-800">Verify Activity</button>
                        </form>
                        <details class="rounded-lg border border-amber-300 bg-amber-50 p-2">
                            <summary class="cursor-pointer font-semibold text-amber-900">Return this Activity</summary>
                            <form method="POST" action="{{ route('work-done.review.item.return', [$workDone, $item]) }}" class="mt-2 space-y-2">@csrf
                                <textarea name="review_remarks" required minlength="5" maxlength="2000" rows="2" class="w-full rounded border border-amber-300 p-2" placeholder="Required correction reason"></textarea>
                                <button class="rounded px-3 py-2 bg-brand text-white hover:bg-brand-hover">Return for Correction</button>
                            </form>
                        </details>
                    </div>
                @endif
                @if((int)$workDone->user_id === (int)auth()->id() && $workDoneStatus === 'Returned' && $itemReviewStatus === 'Returned')
                    <form method="POST" action="{{ route('work-done.review.item.resubmit', [$workDone, $item]) }}" class="mt-3" onsubmit="return confirm('Have you saved the corrected activity?')">@csrf
                        <button class="rounded-lg px-4 py-2 bg-brand text-white hover:bg-brand-hover">Resubmit Corrected Activity</button>
                    </form>
                @endif
            </div>
            <div class="space-y-5 p-5">
                <dl class="sheet-details">
                    <dt>Completed quantity</dt>
                    <dd>{{ $item->display_quantity }}</dd>
                    <dt>Contractor</dt>
                    <dd>{{ $item->contractor?->contractor_name ?? '—' }}</dd>
                    <dt>Progress</dt>
                    <dd>{{ $item->progress_percentage === null ? '—' : rtrim(rtrim(number_format((float)$item->progress_percentage, 2), '0'), '.') . '%' }}</dd>
                    <dt>DPR reference</dt>
                    <dd>{{ $item->dpr_id ?: 'Not linked' }}</dd>
                </dl>
                <div class="wd-panel wd-panel--materials">
                    <div class="wd-panel-head"><h3>Materials Used</h3><span class="text-xs text-blue-700">Reported only · no stock deduction</span></div>
                    <div class="wd-table-wrap overflow-x-auto"><table class="sheet"><thead><tr><th class="sheet-mid">S.No</th><th>Material / Variant</th><th class="sheet-num" style="width:155px">Reported Used</th><th  style="width:110px">Unit</th></tr></thead><tbody>
                        @forelse($materials as $m)
                            <tr><td class="sheet-mid">{{ $loop->iteration }}</td><td>{{ collect([$m->material_name, $m->brand_name, $m->specification_name, $m->grade_name])->filter()->implode(' / ') ?: $m->stock_key }}</td><td class="sheet-num">{{ rtrim(rtrim(number_format((float)$m->quantity_reported, 3, '.', ''), '0'), '.') }}</td><td>{{ $m->unit_name ?? '—' }}</td></tr>
                        @empty<tr><td colspan="4" class="text-slate-500">No materials reported.</td></tr>@endforelse
                    </tbody></table></div>
                </div>
                <div class="wd-panel wd-panel--labour">
                    <div class="wd-panel-head"><h3>Labour who did this work</h3><span class="text-xs text-emerald-700">{{ $item->labour_count }} labour</span></div>
                    <div class="wd-table-wrap overflow-x-auto"><table class="sheet"><thead><tr><th class="sheet-mid">S.No</th><th>Labour</th><th>Work type</th><th>Contractor</th></tr></thead><tbody>
                        @forelse($item->labours as $row)
                            <tr>
                                <td class="sheet-mid">{{ $loop->iteration }}</td>
                                <td>
                                    {{ $row->labour ? $row->labour->full_name.' ('.$row->labour->labour_code.')' : $row->quantity.' labour, entered without names' }}
                                    @if($row->labour && $presentIds !== null && ! in_array($row->labour_id, $presentIds))
                                        <span class="font-semibold text-red-700">Not marked present on this date</span>
                                    @endif
                                </td>
                                <td>{{ $row->work_type ?? '—' }}</td>
                                <td>{{ $row->contractor?->contractor_name ?? '—' }}</td>
                            </tr>
                        @empty<tr><td colspan="4" class="text-slate-500">No labour chosen.</td></tr>@endforelse
                    </tbody></table></div>
                </div>
                <div class="wd-panel wd-panel--machinery">
                    <div class="wd-panel-head"><h3>Machinery &amp; Equipment Used</h3><span class="text-xs text-amber-800">Quantity and operating hours</span></div>
                    <div class="wd-table-wrap overflow-x-auto"><table class="sheet"><thead><tr><th class="sheet-mid">S.No</th><th>Equipment</th><th class="sheet-num" style="width:135px">Quantity</th><th class="sheet-num" style="width:175px">Operating Hours</th></tr></thead><tbody>
                        @forelse($machinery as $machine)
                            <tr><td class="sheet-mid">{{ $loop->iteration }}</td><td>{{ $machine->equipment_name }}</td><td class="sheet-num">{{ $machine->quantity }}</td><td class="sheet-num">{{ $machine->operating_hours ?? '—' }}</td></tr>
                        @empty<tr><td colspan="4" class="text-slate-500">No equipment reported.</td></tr>@endforelse
                    </tbody></table></div>
                </div>
                @if($item->remarks)
                    <div class="wd-panel wd-panel--remarks text-sm"><span class="font-semibold">Work remarks:</span> {{ $item->remarks }}</div>
                @endif
                <div class="wd-panel wd-panel--photos">
                    <div class="wd-panel-head"><h3>Work Done Photos</h3><span class="text-xs text-violet-700">Site evidence</span></div>
                    <div class="grid grid-cols-2 gap-3 p-3 md:grid-cols-4">
                        @forelse($item->photos as $photo)
                            <a href="{{ $photo->file_url }}" target="_blank" rel="noopener" class="wd-photo overflow-hidden rounded-lg border border-slate-200">
                                <img src="{{ $photo->file_url }}" alt="{{ $photo->display_caption }}" loading="lazy" class="h-36 w-full object-cover">
                                <p class="p-2 text-xs text-slate-600">{{ $photo->display_caption }}</p>
                            </a>
                        @empty<p class="text-sm text-slate-500">No photos attached.</p>@endforelse
                    </div>
                </div>
            </div>
        </details>
    @empty
        <div class="rounded-xl border border-slate-200 bg-white p-6 text-slate-500">No work activities found for this record.</div>
    @endforelse
</div>
@endsection
