@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $rows = old('items') ? array_values(old('items')) : $job->items->map(fn ($item) => ['id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => (float) $item->quantity, 'rate' => (float) $item->rate])->all();
    $rows = collect($rows ?: [[]])->values()->map(fn ($row, $key) => ['key' => $key, 'id' => $row['id'] ?? '', 'name' => $row['name'] ?? '', 'unit' => $row['unit'] ?? '', 'quantity' => $row['quantity'] ?? '', 'rate' => $row['rate'] ?? ''])->all();
@endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>{{ $job->exists ? 'Edit '.$job->name : 'Add work' }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $job->contractor->contractor_name }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ $job->exists ? route('accounts.contractors.jobs.update', $job) : route('accounts.contractors.jobs.store') }}" class="panel space-y-5"
          x-data="{ kind: @js(old('kind', $job->kind)), rows: @js($rows), next: 1000, fixed() { return this.kind === 'Fixed contract' },
                    get total() { return this.rows.reduce((sum, row) => sum + Number(row.rate || 0) * (this.fixed() ? 1 : Number(row.quantity || 0)), 0) },
                    money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf
        @if($job->exists) @method('PUT') @else <input type="hidden" name="contractor_id" value="{{ $job->contractor_id }}"> @endif

        <fieldset>
            <legend class="{{ $label }}">How is it agreed?</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach([\App\Models\ContractorJob::FIXED => 'One amount, paid stage by stage', \App\Models\ContractorJob::MEASURED => 'A rate for each sq ft, cum or number of finished work'] as $kind => $hint)
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm" :class="kind === @js($kind) ? 'border-accent bg-brand-soft' : 'border-blue-200'">
                        <input type="radio" name="kind" value="{{ $kind }}" x-model="kind" class="mt-0.5 border-blue-300 text-accent">
                        <span><span class="block font-semibold text-brand">{{ $kind }}</span><span class="block text-xs text-gray-600">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}">Work<input type="text" name="name" required maxlength="255" placeholder="Plastering of Block A" value="{{ old('name', $job->name) }}" class="{{ $field }}"></label>
            <label class="{{ $label }}">Project
                <select name="project_id" required class="{{ $field }}"><option value="">Choose the project</option>@foreach($projects as $id => $name)<option value="{{ $id }}" @selected(old('project_id', $job->project_id) == $id)>{{ $name }}</option>@endforeach</select>
            </label>
            <label class="{{ $label }}">Hold back % <span class="font-normal text-gray-600">(until the work is approved)</span><input type="number" name="hold_percent" step="0.01" min="0" max="100" value="{{ old('hold_percent', (float) $job->hold_percent) }}" class="{{ $field }}"></label>
            @if($job->exists)
                <label class="{{ $label }}">Status<select name="status" class="{{ $field }}">@foreach(['Open', 'Closed'] as $status)<option @selected(old('status', $job->status) === $status)>{{ $status }}</option>@endforeach</select></label>
            @endif
            <label class="{{ $label }} sm:col-span-2">Terms <span class="font-normal text-gray-600">(if any)</span><textarea name="terms" rows="2" maxlength="5000" class="{{ $field }}">{{ old('terms', $job->terms) }}</textarea></label>
        </div>

        <fieldset>
            <legend class="{{ $label }}" x-text="fixed() ? 'Stages and their amounts' : 'Kinds of work and their rates'"></legend>
            <div class="mt-2 space-y-3">
                <template x-for="(row, index) in rows" :key="row.key">
                    <div class="grid grid-cols-2 items-end gap-2 max-sm:rounded-lg max-sm:border max-sm:border-blue-200 max-sm:p-3" :class="fixed() ? 'sm:grid-cols-[minmax(0,1fr)_10rem_2.5rem]' : 'sm:grid-cols-[minmax(0,1fr)_6rem_7rem_8rem_2.5rem]'">
                        <input type="hidden" :name="`items[${index}][id]`" :value="row.id">
                        <label class="text-xs font-semibold text-brand max-sm:col-span-2"><span x-text="fixed() ? 'Stage' : 'Work'"></span><input type="text" required maxlength="255" :name="`items[${index}][name]`" x-model="row.name" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand" x-show="! fixed()">Unit<input type="text" maxlength="30" list="units" :name="`items[${index}][unit]`" x-model="row.unit" :disabled="fixed()" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand" x-show="! fixed()">Quantity<input type="number" step="0.001" min="0" :name="`items[${index}][quantity]`" x-model="row.quantity" :disabled="fixed()" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand"><span x-text="fixed() ? 'Amount ₹' : 'Rate ₹'"></span><input type="number" step="0.01" min="0" required :name="`items[${index}][rate]`" x-model="row.rate" class="{{ $field }}"></label>
                        <button type="button" class="action-icon action-icon-danger max-sm:justify-self-end" title="Remove" aria-label="Remove" x-show="rows.length > 1" @click="rows.splice(index, 1)">&times;</button>
                    </div>
                </template>
            </div>
            <datalist id="units">@foreach(['sq ft', 'sq m', 'cum', 'rft', 'kg', 'nos'] as $unit)<option value="{{ $unit }}">@endforeach</datalist>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <button type="button" class="text-sm font-semibold text-accent hover:underline max-sm:min-h-11" @click="rows.push({ key: next++, id: '', name: '', unit: rows.at(-1)?.unit ?? '', quantity: '', rate: '' })">+ Add a line</button>
                <p class="font-bold text-brand">Total <span x-text="money(total)"></span></p>
            </div>
        </fieldset>

        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            <a href="{{ $job->exists ? route('accounts.contractors.jobs.show', $job) : route('accounts.contractors.show', $job->contractor_id) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
