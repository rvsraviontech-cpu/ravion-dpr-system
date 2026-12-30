@php
    $chosen = collect(\App\Http\Controllers\WorkDoneController::labourIds($work))->unique()
        ->map(fn ($id) => ['id' => (int) $id, 'name' => $labourNames[$id] ?? 'Labour '.$id])->values();
    $counts = $labourCounts[$work['id'] ?? 0] ?? null;
@endphp
<div class="rounded-lg border border-slate-200 bg-white p-3 sm:p-4" data-labour-panel data-chosen="{{ $chosen->toJson() }}">
    <h3 class="font-bold text-slate-800">👷 Labour who did this work</h3>
    <p class="text-xs text-slate-500">Only labour marked present at this site on this date can be chosen.</p>
    @if($counts)
        <p class="mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Saved earlier without names: {{ $counts }}. Tick the names to replace this.</p>
    @endif
    {{-- One field for all names: PHP drops fields after the first 1000 of a form. --}}
    <input type="hidden" data-ids name="works[{{ $index }}][labour_ids]" value="{{ $chosen->pluck('id')->implode(',') }}">
    <button type="button" data-select hidden aria-expanded="false" class="{{ $inputClass }} [&[hidden]]:hidden mt-3 flex min-h-11 items-center justify-between gap-2 bg-white text-left">
        <span data-count>Select labour</span>
        <span class="flex shrink-0 items-center gap-2 text-sm text-slate-500"><span data-present></span><span data-chevron aria-hidden="true" class="transition-transform">▾</span></span>
    </button>
    <div data-box hidden class="[&[hidden]]:hidden mt-1 rounded-lg border border-slate-300 p-2 shadow-sm">
    <div data-tools hidden class="mb-2 grid grid-cols-2 gap-2 lg:grid-cols-3 [&[hidden]]:hidden">
        <input type="search" data-search placeholder="Search name, code or contractor" aria-label="Search present labour" class="{{ $inputClass }} col-span-2 lg:col-span-1">
        <select data-who aria-label="Who to show" class="{{ $inputClass }} truncate pr-9">
            <option value="">Everyone</option>
            <option value="free">Unassigned</option>
            <option value="chosen">Chosen here</option>
        </select>
        <select data-team aria-label="Trade or contractor" class="{{ $inputClass }} truncate pr-9"></select>
    </div>
    <button type="button" data-all-shown hidden class="[&[hidden]]:hidden btn btn-secondary mb-2 min-h-11 w-full sm:w-auto"></button>
    <p data-nobody hidden class="my-2 text-sm text-slate-600">Nobody fits this search.</p>
    <div data-list class="max-h-[32rem] space-y-2 overflow-y-auto overscroll-contain"></div>
    <button type="button" data-done class="btn btn-secondary mt-2 min-h-11 w-full">Done</button>
    </div>
    <p data-names class="mt-2 text-sm font-semibold text-emerald-800"></p>
    <div class="mt-2 flex flex-wrap items-center gap-x-3 text-sm text-slate-600">
        <p data-status role="status">Select a project to see who is present.</p>
        @if(auth()->user()->hasPermission('labour_attendances.create'))
            <a data-mark hidden href="{{ route('labour-attendances.index') }}" target="_blank" rel="noopener" class="[&[hidden]]:hidden inline-flex min-h-11 items-center font-semibold text-accent hover:underline">Open attendance</a>
        @endif
        <button type="button" data-again hidden class="[&[hidden]]:hidden min-h-11 font-semibold text-accent hover:underline">Check again</button>
    </div>
</div>
