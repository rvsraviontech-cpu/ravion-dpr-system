@php
    $chosen = collect($work['labour_ids'] ?? [])->filter()->unique()
        ->map(fn ($id) => ['id' => (int) $id, 'name' => $labourNames[$id] ?? 'Labour '.$id])->values();
    $counts = $labourCounts[$work['id'] ?? 0] ?? null;
@endphp
<div class="rounded-lg border border-slate-200 bg-white p-3 sm:p-4" data-labour-panel data-chosen="{{ $chosen->toJson() }}">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="font-bold text-slate-800">👷 Labour who did this work</h3>
            <p class="text-xs text-slate-500">Tick the names. The list shows only labour marked present at this site on this date.</p>
        </div>
        <span data-count class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">0 chosen</span>
    </div>
    @if($counts)
        <p class="mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Saved earlier without names: {{ $counts }}. Tick the names to replace this.</p>
    @endif
    <input type="search" data-search hidden placeholder="Search name, code or contractor" aria-label="Search present labour" class="{{ $inputClass }} mt-3 [&[hidden]]:hidden">
    <p data-names class="mt-2 text-sm font-semibold text-emerald-800"></p>
    <div data-list class="mt-3 max-h-[28rem] space-y-3 overflow-y-auto overscroll-contain"></div>
    <div class="mt-2 flex flex-wrap items-center gap-x-3 text-sm text-slate-600">
        <p data-status role="status">Select a project to see who is present.</p>
        @if(auth()->user()->hasPermission('labour_attendances.create'))
            <a data-mark hidden href="{{ route('labour-attendances.index') }}" target="_blank" rel="noopener" class="[&[hidden]]:hidden inline-flex min-h-11 items-center font-semibold text-accent hover:underline">Open attendance</a>
        @endif
        <button type="button" data-again hidden class="[&[hidden]]:hidden min-h-11 font-semibold text-accent hover:underline">Check again</button>
    </div>
</div>
