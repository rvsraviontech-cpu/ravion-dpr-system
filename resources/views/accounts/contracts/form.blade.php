@extends('layouts.app')

@section('content')
@php
    use App\Models\ContractorJob;
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $rows = old('items') ? array_values(old('items')) : $job->items->map(fn ($item) => ['id' => $item->id, 'name' => $item->name, 'unit' => $item->unit, 'quantity' => (float) $item->quantity, 'rate' => (float) $item->rate])->all();
    $rows = collect($rows ?: [[]])->values()->map(fn ($row, $key) => ['key' => $key, 'id' => $row['id'] ?? '', 'name' => $row['name'] ?? '', 'unit' => $row['unit'] ?? '', 'quantity' => $row['quantity'] ?? '', 'rate' => $row['rate'] ?? ''])->all();
@endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>{{ $job->exists ? 'Edit '.$job->number : 'Award a contract' }}</h1>
        <p class="mt-1 text-sm text-blue-100">The agreed quantity and rate are the most this contractor can bill.</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ $job->exists ? route('accounts.contracts.update', $job) : route('accounts.contracts.store') }}" class="panel space-y-5"
          x-data="{ basis: @js(old('basis', $job->basis)), project: @js((string) old('project_id', $job->project_id)), rows: @js($rows), next: 1000,
                    units: @js(array_map(fn ($basis) => $basis[1], ContractorJob::BASES)), floors: @js($floors), holds: @js($contractors->pluck('hold_percent', 'id')->map(fn ($hold) => (float) $hold)), hold: @js(old('hold_percent', (float) $job->hold_percent)),
                    fixed() { return this.basis === @js(ContractorJob::LUMP_SUM) },
                    add(name = '') { this.rows.push({ key: this.next++, id: '', name: name, unit: this.units[this.basis] ?? this.rows.at(-1)?.unit ?? '', quantity: '', rate: this.basis === @js(ContractorJob::SLAB) ? (this.rows.at(-1)?.rate ?? '') : '' }) },
                    init() { this.$watch('basis', () => this.fillUnits()); this.fillUnits() },
                    fillUnits() { const usual = Object.values(this.units); this.rows.forEach(row => { if (! row.unit || usual.includes(row.unit)) row.unit = this.units[this.basis] ?? row.unit }) },
                    get missingFloors() { return (this.floors[this.project] ?? []).filter(floor => ! this.rows.some(row => row.name === floor)) },
                    addFloors() { const names = this.missingFloors; const rate = this.rows.find(row => row.rate)?.rate ?? ''; this.rows = this.rows.filter(row => row.name || row.quantity); names.forEach(name => { this.add(name); this.rows.at(-1).rate = rate }) },
                    amount(row) { return Math.round(Number(row.rate || 0) * (this.fixed() ? 1 : Number(row.quantity || 0)) * 100) / 100 },
                    get total() { return this.rows.reduce((sum, row) => sum + this.amount(row), 0) },
                    money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf
        @if($job->exists) @method('PUT') @endif

        <div class="!mt-0 grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}">Contract type
                <select name="contract_type_id" required class="{{ $field }}"><option value="">Choose the type</option>@foreach($types as $id => $name)<option value="{{ $id }}" @selected(old('contract_type_id', $job->contract_type_id) == $id)>{{ $name }}</option>@endforeach</select>
                <a href="{{ route('accounts.contracts.types.index') }}" class="mt-1 inline-block text-xs font-semibold text-accent hover:underline">Add a type to the list</a>
            </label>
            <label class="{{ $label }}">Contractor
                <select name="contractor_id" required class="{{ $field }}" @change="hold = holds[$event.target.value] ?? 0"><option value="">Choose the contractor</option>@foreach($contractors as $contractor)<option value="{{ $contractor->id }}" @selected(old('contractor_id', $job->contractor_id) == $contractor->id)>{{ $contractor->contractor_name }}</option>@endforeach</select>
            </label>
            <label class="{{ $label }}">Project
                <select name="project_id" required class="{{ $field }}" x-model="project"><option value="">Choose the project</option>@foreach($projects as $id => $name)<option value="{{ $id }}" @selected(old('project_id', $job->project_id) == $id)>{{ $name }}</option>@endforeach</select>
            </label>
            <label class="{{ $label }}">Name <span class="font-normal text-gray-600">(if it needs one)</span><input type="text" name="name" maxlength="255" placeholder="Masonry of Block A" value="{{ old('name', $job->name) }}" class="{{ $field }}"></label>
        </div>

        <fieldset>
            <legend class="{{ $label }}">How is it agreed?</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach(ContractorJob::BASES as $basis => [$hint])
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm" :class="basis === @js($basis) ? 'border-accent bg-brand-soft' : 'border-blue-200'">
                        <input type="radio" name="basis" value="{{ $basis }}" x-model="basis" class="mt-0.5 border-blue-300 text-accent">
                        <span><span class="block font-semibold text-brand">{{ $basis }}</span><span class="block text-xs text-gray-600">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset>
            <legend class="{{ $label }}" x-text="fixed() ? 'The amount, or an amount for each stage' : 'Agreed quantity and rate'"></legend>
            <button type="button" class="btn btn-secondary mt-2 max-sm:w-full max-sm:min-h-11" x-cloak x-show="basis === @js(ContractorJob::SLAB) && missingFloors.length" @click="addFloors()">Add every floor of this project</button>
            <div class="mt-2 space-y-3">
                <template x-for="(row, index) in rows" :key="row.key">
                    <div class="grid grid-cols-2 items-end gap-2 max-sm:rounded-lg max-sm:border max-sm:border-blue-200 max-sm:p-3" :class="fixed() ? 'sm:grid-cols-[minmax(0,1fr)_10rem_2.5rem]' : 'sm:grid-cols-[minmax(0,1fr)_7rem_6rem_7rem_8rem_2.5rem]'">
                        <input type="hidden" :name="`items[${index}][id]`" :value="row.id">
                        <label class="text-xs font-semibold text-brand max-sm:col-span-2"><span x-text="fixed() ? 'Stage or work' : basis === @js(ContractorJob::SLAB) ? 'Floor' : 'Work'"></span><input type="text" required maxlength="255" :name="`items[${index}][name]`" x-model="row.name" :placeholder="fixed() ? 'Whole building' : ''" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand" x-show="! fixed()">Quantity<input type="number" step="0.001" min="0.001" :required="! fixed()" :name="`items[${index}][quantity]`" x-model="row.quantity" :disabled="fixed()" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand" x-show="! fixed()">Unit<input type="text" maxlength="30" list="units" :required="! fixed()" :name="`items[${index}][unit]`" x-model="row.unit" :disabled="fixed()" class="{{ $field }}"></label>
                        <label class="text-xs font-semibold text-brand"><span x-text="fixed() ? 'Amount ₹' : 'Rate ₹'"></span><input type="number" step="0.01" min="0.01" required :name="`items[${index}][rate]`" x-model="row.rate" class="{{ $field }}"></label>
                        <p class="pb-2 text-right text-sm font-semibold text-brand max-sm:col-start-1 max-sm:text-left" x-show="! fixed()" x-text="money(amount(row))"></p>
                        <button type="button" class="action-icon action-icon-danger max-sm:col-start-2 max-sm:justify-self-end" title="Remove" aria-label="Remove" x-show="rows.length > 1" @click="rows.splice(index, 1)">&times;</button>
                    </div>
                </template>
            </div>
            <datalist id="units">@foreach(['sq ft', 'sq m', 'points', 'ft', 'rft', 'm', 'cum', 'cft', 'kg', 'nos'] as $unit)<option value="{{ $unit }}">@endforeach</datalist>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                <button type="button" class="text-sm font-semibold text-accent hover:underline max-sm:min-h-11" @click="add()">+ Add a line</button>
                <p class="rounded-lg bg-brand-soft px-3 py-2 font-bold text-brand">Agreed amount <span x-text="money(total)"></span></p>
            </div>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}">Hold back % of each bill<input type="number" name="hold_percent" step="0.01" min="0" max="100" x-model="hold" class="{{ $field }}"></label>
            <label class="{{ $label }} sm:col-span-2">Terms <span class="font-normal text-gray-600">(if any)</span><textarea name="terms" rows="2" maxlength="5000" class="{{ $field }}">{{ old('terms', $job->terms) }}</textarea></label>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button name="award" value="1" class="btn btn-success max-sm:min-h-11">Save and award</button>
            <button class="btn btn-secondary max-sm:min-h-11">Save as a draft</button>
            <a href="{{ $job->exists ? route('accounts.contracts.show', $job) : route('accounts.contracts.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
            <p class="text-sm text-gray-600">After the award the agreed figures stay as they are.</p>
        </div>
    </form>
</div>
@endsection
