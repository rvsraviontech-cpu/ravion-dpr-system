@extends('layouts.app')

@section('content')
@php
    $inputClass = 'h-11 w-full min-w-0 rounded-lg border-gray-300 text-sm shadow-sm';
    $labelClass = 'mb-1 block text-sm font-semibold text-gray-700';
    $cardClass = 'mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
    $value = fn (string $field) => old($field, $entry?->{$field});
    $projectId = old('project_id', $entry?->project_id ?? $chosenProjectId);
    $workOutput = (float) $value('related_work_output_quantity');
    $formData = [
        'items' => $formItems,
        'divisions' => $activityDivisions->map(fn ($row) => [$row->id, $row->name]),
        'activities' => $activities->map(fn ($row) => [$row->id, $row->activity_name, $row->activity_division_id]),
    ];
@endphp

<div class="mx-auto max-w-5xl">
    <div class="mb-4 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-900">{{ $entry ? 'Edit Consumption #'.$entry->id : 'Material Consumed' }}</h1>
            <p class="mt-1 text-sm text-gray-600">Enter what was used today. The list shows only what is in stock at the site.</p>
        </div>
        <a href="{{ $entry ? route('material-consumed.show', $entry) : route('material-consumed.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if($entry?->return_reason)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
            <span class="font-semibold">Sent back by {{ $entry->returner?->name ?? 'PMO' }}:</span> {{ $entry->return_reason }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700" role="alert">
            <p class="mb-1 font-semibold">Please correct the following:</p>
            <ul class="ml-5 list-disc">
                @foreach(collect($errors->all())->unique() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Behaviour is in resources/js/material-consumed-form.js --}}
    <form method="POST" id="material-consumed-form"
          action="{{ $entry ? route('material-consumed.update', $entry) : route('material-consumed.store') }}"
          data-stock-url="{{ route('material-consumed.project-inventory', ['project' => '__PROJECT__']) }}"
          data-entry="{{ $entry?->id }}">
        @csrf
        @if($entry) @method('PUT') @endif

        <section class="{{ $cardClass }}">
            <div class="grid grid-cols-2 gap-3">
                <label class="max-sm:col-span-2"><span class="{{ $labelClass }}">Project <span class="text-red-600">*</span></span>
                    <select name="project_id" class="{{ $inputClass }}" required>
                        <option value="">Select project</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) $projectId === (string) $project->id)>{{ $project->project_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="max-sm:col-span-2"><span class="{{ $labelClass }}">Used on <span class="text-red-600">*</span></span>
                    <input type="date" name="consumed_date" required max="{{ now()->format('Y-m-d') }}"
                           value="{{ old('consumed_date', $entry?->consumed_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" class="{{ $inputClass }}">
                </label>
            </div>
            <div data-already hidden class="mt-3 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-900">
                <span class="font-semibold">Already entered for this day:</span>
                <ul data-already-list></ul>
            </div>
        </section>

        <section class="mb-4 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="lines-title">
            <div class="border-b border-gray-200 px-4 py-3 sm:px-5">
                <h2 id="lines-title" class="text-lg font-bold text-gray-900">What was used <span data-line-count class="ml-1 text-sm font-semibold text-gray-500"></span></h2>
                <div data-tools hidden class="[&[hidden]]:hidden mt-2 grid gap-2 sm:grid-cols-2">
                    <input type="search" data-search placeholder="Search stock, e.g. cement" aria-label="Search stock" class="{{ $inputClass }}">
                    <select data-group aria-label="Category" class="{{ $inputClass }}"></select>
                </div>
            </div>

            <div data-work-done hidden class="[&[hidden]]:hidden flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-blue-50 px-4 py-3 sm:px-5">
                <p data-work-done-text class="min-w-0 flex-1 basis-56 text-sm text-blue-900"></p>
                <button type="button" data-use-work-done class="btn btn-secondary min-h-11">Fill from Work Done</button>
            </div>

            <div data-lines class="divide-y divide-gray-200"></div>
            <p data-status role="status" class="px-5 py-6 text-center text-sm text-gray-600"></p>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 sm:px-5">
                <button type="button" data-show-all hidden class="[&[hidden]]:hidden btn btn-secondary min-h-11"></button>
                <p class="min-w-0 flex-1 basis-56">Something you used is not here? It has to be received first.
                    @if(auth()->user()->hasPermission('material_received.create'))<a href="{{ route('material-received.create') }}" class="font-semibold text-accent hover:underline">Receive material</a>@endif
                </p>
            </div>
            <div data-inputs></div>
        </section>

        <template data-line-template>
            <div data-line class="px-4 py-3 data-[entered]:bg-emerald-50/60 sm:px-5">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <div class="min-w-0 flex-1 basis-56">
                        <p data-name class="break-words font-semibold text-gray-900"></p>
                        <p data-details class="break-words text-sm text-gray-600"></p>
                        <p class="text-sm text-gray-600">In stock <span data-stock class="font-semibold text-gray-900"></span><span data-waiting class="text-amber-800"></span></p>
                        <p data-own-work hidden class="text-sm font-semibold text-accent"></p>
                    </div>
                    <label class="flex w-full items-center gap-2 sm:w-auto"><span class="text-sm font-semibold text-gray-700">Used</span>
                        <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-field="quantity_consumed"
                               class="h-11 w-full min-w-0 rounded-lg border-gray-300 text-right text-base font-semibold shadow-sm sm:w-32">
                        <span data-unit class="w-12 shrink-0 text-sm font-semibold text-gray-700"></span>
                    </label>
                </div>

                <details class="mt-1">
                    <summary class="inline-block cursor-pointer py-1.5 text-sm font-semibold text-accent">Wastage, other work or remarks</summary>
                    <div class="mt-1 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <label><span class="{{ $labelClass }}">Wasted</span>
                            <input type="number" inputmode="decimal" min="0" step="0.001" placeholder="0" data-field="wastage_quantity" class="{{ $inputClass }} text-right">
                        </label>
                        <label><span class="{{ $labelClass }}">Why wasted</span>
                            <input type="text" maxlength="1000" list="wastage-reasons" placeholder="If wasted" data-field="wastage_reason" class="{{ $inputClass }}">
                        </label>
                        <label class="col-span-2"><span class="{{ $labelClass }}">Remarks</span>
                            <input type="text" maxlength="1000" placeholder="Optional" data-field="remarks" class="{{ $inputClass }}">
                        </label>
                        <label class="col-span-2"><span class="{{ $labelClass }}">Work division, if different</span>
                            <select data-field="activity_division_id" class="{{ $inputClass }}"></select>
                        </label>
                        <label class="col-span-2"><span class="{{ $labelClass }}">Activity, if different</span>
                            <select data-field="activity_id" class="{{ $inputClass }}"></select>
                        </label>
                    </div>
                    <p class="mt-1 text-xs text-gray-600">Wasted is on top of used. Both leave the stock.</p>
                    <button type="button" data-split class="py-2 text-sm font-semibold text-accent hover:underline">+ Also used for another work</button>
                </details>
                <p data-result role="status" hidden></p>
            </div>
        </template>
        <datalist id="wastage-reasons">
            @foreach(['Cutting waste', 'Breakage', 'Spillage', 'Left-over mix', 'Damaged by rain', 'Expired', 'Rework'] as $reason)<option value="{{ $reason }}"></option>@endforeach
        </datalist>

        <section class="{{ $cardClass }}" aria-labelledby="where-title">
            <h2 id="where-title" class="mb-3 text-lg font-bold text-gray-900">Where and for which work</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <label class="col-span-2"><span class="{{ $labelClass }}">Work division</span>
                    <select data-work="division" class="{{ $inputClass }}"></select>
                </label>
                <label class="col-span-2"><span class="{{ $labelClass }}">Activity</span>
                    <select data-work="activity" class="{{ $inputClass }}"></select>
                </label>
                @foreach(['block' => 'Block', 'floor' => 'Floor', 'unit' => 'Unit', 'room' => 'Room', 'subspace' => 'Sub-space'] as $kind => $label)
                    <label><span class="{{ $labelClass }}">{{ $label }}</span>
                        <select name="project_{{ $kind }}_id" data-site-field="{{ $kind }}" class="{{ $inputClass }}">
                            <option value="">Select {{ strtolower($label) }}</option>
                            @foreach($places[$kind] as $place)
                                <option value="{{ $place->id }}" data-project="{{ $place->project_id }}"
                                        @foreach(['block', 'floor', 'unit', 'room'] as $parent)
                                            @break($parent === $kind)
                                            data-{{ $parent }}="{{ $place->{"project_{$parent}_id"} }}"
                                        @endforeach
                                        @selected((string) $value("project_{$kind}_id") === (string) $place->id)>{{ $place->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                <label class="col-span-2"><span class="{{ $labelClass }}">Contractor</span>
                    <select name="contractor_id" class="{{ $inputClass }}">
                        <option value="">Select contractor (optional)</option>
                        @foreach($contractors as $contractor)
                            <option value="{{ $contractor->id }}" @selected((string) $value('contractor_id') === (string) $contractor->id)>{{ $contractor->contractor_name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="col-span-2"><span class="{{ $labelClass }}">Quantity of work done</span>
                    <input type="number" inputmode="decimal" min="0" step="0.001" name="related_work_output_quantity" value="{{ $workOutput ?: '' }}" placeholder="Optional" class="{{ $inputClass }}">
                </label>
            </div>
            <label class="mt-3 block"><span class="{{ $labelClass }}">Remarks</span>
                <textarea name="remarks" rows="2" maxlength="3000" placeholder="Optional" class="w-full rounded-lg border-gray-300 text-sm shadow-sm">{{ $value('remarks') }}</textarea>
            </label>
        </section>

        <p data-form-problem role="alert" hidden class="mb-3 text-right text-sm font-semibold text-red-700"></p>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" class="btn btn-secondary min-h-11 flex-1 sm:flex-none">Save draft</button>
            @if(auth()->user()->hasPermission('material_consumed.create'))
                <button type="submit" name="submit_now" value="1" class="btn btn-primary min-h-11 flex-1 sm:flex-none">Save &amp; submit</button>
            @endif
        </div>
        <script type="application/json" data-form-data>@json($formData)</script>
    </form>
</div>
@endsection
