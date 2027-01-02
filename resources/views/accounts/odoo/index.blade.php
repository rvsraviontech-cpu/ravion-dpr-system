@extends('layouts.app')

@section('content')
@php
    $manage = auth()->user()->hasPermission('accounts.manage');
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $all = $counts->get($kind, collect());
    $sorted = $all->where('state', '!=', 'To sort')->sum('entries');
    $pick = $manage && $movable && in_array($state, ['To sort', 'repeats'], true);
    $back = $manage && $state === 'Moved';
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Odoo History</h1>
            <p class="mt-1 text-sm text-blue-100">Every entry as it was in Odoo. Nothing here counts in the ERP until it is moved.</p>
        </div>
        <a href="{{ route('accounts.odoo.export', request()->except('page')) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
    </div>

    @include('accounts._messages')

    @if($manage)
        <details class="panel" @if($counts->isEmpty() || $errors->has('files') || $errors->has('files.*')) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-brand">Add sheets from Odoo</summary>
            <form method="POST" action="{{ route('accounts.odoo.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <label class="block flex-1 text-sm font-semibold text-brand">Excel sheets of bills, payments, client invoices or journal entries
                    <input type="file" name="files[]" multiple required accept=".xlsx,.xls" class="{{ $field }} border p-2"></label>
                <button class="btn btn-primary max-sm:min-h-11">Add</button>
            </form>
            <p class="mt-2 text-xs text-gray-600">Adding a sheet again is safe. Entries that are already here are not added twice, and entries you have sorted are not changed.</p>
            @if($imports->isNotEmpty())
                <div class="mt-3 overflow-x-auto"><table class="sheet">
                    <thead><tr><th>Sheet</th><th>Added</th><th class="sheet-num">Rows</th><th class="sheet-num">New</th><th class="sheet-num">Completed</th><th class="sheet-num">Exact repeats</th></tr></thead>
                    <tbody>@foreach($imports as $import)<tr><td>{{ $import->file_name }}</td><td class="whitespace-nowrap">{{ $import->created_at->format('d M Y') }}, {{ $import->creator?->name }}</td><td class="sheet-num">{{ $import->rows }}</td><td class="sheet-num">{{ $import->added }}</td><td class="sheet-num">{{ $import->updated }}</td><td class="sheet-num">{{ $import->repeated }}</td></tr>@endforeach</tbody>
                </table></div>
            @endif
        </details>
    @endif

    <section class="panel">
        <nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto pb-1" aria-label="Kinds of entries">
            @foreach(\App\Models\OdooEntry::KINDS as $key => $label)
                <a href="{{ route('accounts.odoo.index', ['kind' => $key]) }}" @if($kind === $key) aria-current="page" @endif class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold {{ $kind === $key ? 'bg-brand text-white' : 'text-brand hover:bg-brand-soft' }}">{{ $label }} <span class="font-normal">{{ number_format($counts->get($key, collect())->sum('entries')) }}</span></a>
            @endforeach
        </nav>

        @if($movable && $all->isNotEmpty())
            <div class="mb-4">
                <div class="flex items-baseline justify-between gap-3 text-sm"><span class="font-semibold text-brand">{{ number_format($sorted) }} of {{ number_format($all->sum('entries')) }} sorted</span>
                    @if($repeats->get($kind))<a href="{{ route('accounts.odoo.index', ['kind' => $kind, 'state' => 'repeats']) }}" class="font-semibold text-red-700 hover:underline">{{ $repeats[$kind] }} may be repeats</a>@endif</div>
                <span class="mt-1.5 block h-2 rounded bg-blue-50" aria-hidden="true"><span class="block h-2 rounded bg-accent" style="width: {{ round($sorted * 100 / max(1, $all->sum('entries')), 1) }}%"></span></span>
            </div>
        @elseif(! $movable)
            <p class="mb-4 text-sm text-gray-700">Kept to look up. Money from clients is not counted again in the ERP.</p>
        @endif

        <form method="GET" class="mb-4 grid grid-cols-2 gap-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
            <input type="hidden" name="kind" value="{{ $kind }}">
            @if(request('party'))<input type="hidden" name="party" value="{{ request('party') }}">@endif
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, number, site, text or amount" aria-label="Search" class="rounded-lg border-blue-300 text-sm max-lg:col-span-2">
            <select name="state" aria-label="Status" class="rounded-lg border-blue-300 text-sm max-lg:col-span-2">@foreach($states as $key => $label)<option value="{{ $key }}" @selected($state === $key)>{{ $label }}</option>@endforeach</select>
            <input type="date" name="from" value="{{ request('from') }}" aria-label="From date" class="rounded-lg border-blue-300 text-sm">
            <input type="date" name="to" value="{{ request('to') }}" aria-label="To date" class="rounded-lg border-blue-300 text-sm">
            <button class="btn btn-secondary max-lg:col-span-2">Search</button>
        </form>
        <p class="mb-3 text-sm text-gray-700">{{ number_format($found['count']) }} entries, {{ rupees($found['amount']) }}@if(request('party')) of {{ request('party') }}. <a href="{{ route('accounts.odoo.index', request()->except('party', 'page')) }}" class="font-semibold text-accent hover:underline">Show all names</a>@endif</p>

        @if($entries->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">Nothing here.</p>
        @else
            <form method="POST" id="chosen" action="{{ route('accounts.odoo.move-several') }}">@csrf</form>
            <div class="space-y-2 sm:hidden">
                @foreach($entries as $entry)
                    <a href="{{ route('accounts.odoo.show', $entry) }}" class="block rounded-lg border border-blue-200 p-3 text-xs text-gray-600">
                        <span class="flex items-start justify-between gap-3 text-sm"><span class="min-w-0 font-semibold text-brand">{{ $entry->party ?: $entry->title }}</span><span class="whitespace-nowrap font-bold text-brand">{{ rupees($entry->amount) }}</span></span>
                        <span class="mt-1 block">{{ $entry->entry_date->format('d M Y') }} · {{ $entry->title }}</span>
                        @if($entry->reference)<span class="mt-1 block">{{ \Illuminate\Support\Str::limit($entry->reference, 90) }}</span>@endif
                        <span class="mt-2 flex flex-wrap items-center gap-2">@include('accounts.odoo._state')</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr>
                        @if($pick || $back)<th class="w-8"><input type="checkbox" aria-label="Tick all on this page" class="rounded border-blue-300" onclick="document.querySelectorAll('[name=\'entries[]\']').forEach(box => box.checked = this.checked)"></th>@endif
                        <th>Date</th><th>Number</th><th>Name</th><th>Text in Odoo</th>@if($movable)<th>{{ $state === 'Moved' ? 'In the ERP' : 'Site named' }}</th>@endif<th>Odoo status</th><th class="sheet-num">Amount</th><th>Sorted as</th>
                    </tr></thead>
                    <tbody>
                        @foreach($entries as $entry)
                            <tr>
                                @if($pick || $back)<td><input type="checkbox" form="chosen" name="entries[]" value="{{ $entry->id }}" aria-label="Tick {{ $entry->title }}" class="rounded border-blue-300"></td>@endif
                                <td class="whitespace-nowrap">{{ $entry->entry_date->format('d M Y') }}</td>
                                <td class="whitespace-nowrap"><a href="{{ route('accounts.odoo.show', $entry) }}" class="font-semibold text-accent hover:underline">{{ \Illuminate\Support\Str::limit($entry->title, 26) }}</a></td>
                                <td>@if($entry->party)<a href="{{ route('accounts.odoo.index', ['kind' => $kind, 'state' => $state, 'party' => $entry->party]) }}" class="hover:underline">{{ $entry->party }}</a>@else - @endif</td>
                                <td>{{ \Illuminate\Support\Str::limit($entry->reference, 90) ?: '-' }}</td>
                                @if($movable)<td>@if($entry->bills->isNotEmpty())@foreach($entry->bills as $bill)<a href="{{ route('accounts.bills.show', $bill) }}" class="block whitespace-nowrap text-accent hover:underline">{{ $bill->number }}, {{ $bill->place }}</a>@endforeach @elseif($entry->paidEntry)<a href="{{ route('accounts.odoo.show', $entry->paidEntry) }}" class="text-accent hover:underline">{{ $entry->paidEntry->title }}</a>@else{{ $sites[$entry->id] ?? '-' }}@endif</td>@endif
                                <td class="whitespace-nowrap">{{ $entry->odoo_status ?? $entry->journal_status ?? '-' }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($entry->amount) }}</td>
                                <td>@include('accounts.odoo._state')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($pick)
                <div class="mt-4 hidden rounded-lg border border-blue-200 bg-brand-soft p-4 sm:block" x-data="{ cost: '' }">
                    <h2 class="text-sm font-bold text-brand">Move the ticked entries together</h2>
                    <div class="mt-2 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="block text-sm font-semibold text-brand">What kind of cost<select form="chosen" name="cost" x-model="cost" class="{{ $field }}"><option value="">Choose</option>@foreach($costs as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                        <label class="block text-sm font-semibold text-brand" x-show="cost === 'other' || cost === 'contractor'" x-cloak>What for<input form="chosen" name="category" list="categories" maxlength="100" class="{{ $field }}"></label>
                        <label class="block text-sm font-semibold text-brand">Project<select form="chosen" name="project" class="{{ $field }}"><option value="">Choose</option><option value="named">The site named in each entry</option><option value="0">Head Office</option>@foreach($projects as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                        <label class="block text-sm font-semibold text-brand">Who was paid<select form="chosen" name="payee" class="{{ $field }}">@include('accounts.odoo._payee', ['several' => true, 'chosen' => null])</select></label>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button form="chosen" class="btn btn-primary">Move into the ERP</button>
                        <button form="chosen" formaction="{{ route('accounts.odoo.sort') }}" name="action" value="not_needed" class="btn btn-secondary" onclick="addPatch(this)">Not needed</button>
                        @if($kind !== 'bill')<button form="chosen" formaction="{{ route('accounts.odoo.sort') }}" name="action" value="paid_a_bill" class="btn btn-secondary" onclick="addPatch(this)">They paid bills in the list</button>@endif
                        @if($state === 'repeats')<button form="chosen" formaction="{{ route('accounts.odoo.sort') }}" name="action" value="not_a_repeat" class="btn btn-secondary" onclick="addPatch(this)">Not repeats</button>@endif
                    </div>
                    <p class="mt-2 text-xs text-gray-600">What was paid in Odoo stays paid. Entries that need a closer look are left in the list. A move can be undone.</p>
                </div>
            @elseif($back)
                <button form="chosen" formaction="{{ route('accounts.odoo.sort') }}" name="action" value="undo" class="btn btn-secondary mt-4 max-sm:hidden" onclick="addPatch(this)">Undo the ticked ones</button>
            @endif
            <div class="mt-4">{{ $entries->links() }}</div>
        @endif
    </section>
</div>
<datalist id="categories">@foreach($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
<script>
    // The same ticked boxes serve the move and the other buttons, which change entries that exist.
    function addPatch(button) {
        const method = document.createElement('input');
        Object.assign(method, { type: 'hidden', name: '_method', value: 'PATCH' });
        button.form.append(method);
    }
</script>
@endsection
