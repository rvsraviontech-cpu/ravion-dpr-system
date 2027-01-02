@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $open = $job->status === 'Open';
    $approve = $user->hasPermission('contractor_jobs.approve') && $open;
    $manage = $user->hasPermission('contractor_jobs.manage');
    $accounts = $user->hasPermission('accounts.manage');
    $decide = $user->hasPermission('contract_extras.approve') && $open;
    $agreed = $job->items->whereNull('extra_status');
    $extra = $job->items->where('extra_status', 'Approved');
    $asked = $job->items->whereIn('extra_status', ['Waiting', 'Rejected']);
    $ready = $open ? $job->items->filter(fn ($item) => $item->to_bill > 0) : collect();
    $left = round($job->limit - $job->billed_amount, 2);
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $job->number }}, {{ $job->name }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ $job->contractor->contractor_name }} · {{ $job->project?->project_name }} · {{ $job->basis }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex">
            @if($manage && $job->status === 'Draft')
                <form method="POST" action="{{ route('accounts.contracts.award', $job) }}" class="contents" onsubmit="return confirm('Award this contract? The agreed figures cannot be changed after that.')">@csrf @method('PATCH')<button class="btn btn-success max-sm:min-h-11">Award</button></form>
                <a href="{{ route('accounts.contracts.edit', $job) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>
            @endif
            @if($accounts)<x-testing-delete label="Delete" :url="route('accounts.contracts.destroy', $job)" :ask="'Delete the contract '.$job->number.', '.$job->name.'? Its extra work, its bills and what was paid on them are deleted too.'" />@endif
            <a href="{{ route('accounts.contractors.show', $job->contractor_id) }}" class="btn btn-secondary max-sm:min-h-11">Contractor</a>
            <a href="{{ route('accounts.contracts.index') }}" class="btn btn-secondary max-sm:min-h-11">All contracts</a>
        </div>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach(['Agreed amount' => $job->agreed_amount, 'Approved extra' => $job->extra_amount, 'Billed so far' => $job->billed_amount, 'Left to bill' => $left] as $name => $amount)
            <div class="panel !p-4"><p class="text-xs font-semibold text-gray-600">{{ $name }}</p><p class="mt-1 font-bold text-brand sm:text-lg">{{ rupees($amount) }}</p></div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <section class="panel">
                <h2 class="panel-title">Agreed work @if($approve)<p>Write how much is finished and good until today, in total. Only that can be billed.</p>@endif</h2>
                @include('accounts.contracts._lines', ['items' => $agreed])
                @if($extra->isNotEmpty())
                    <h3 class="mb-2 mt-5 text-sm font-bold text-brand">Extra work, approved on top of the agreed amount</h3>
                    @include('accounts.contracts._lines', ['items' => $extra])
                @endif
                @if($approve)<form method="POST" id="approve" action="{{ route('accounts.contracts.approve', $job) }}">@csrf @method('PATCH')<button class="btn btn-success mt-3 max-sm:w-full max-sm:min-h-11">Approve finished work</button></form>@endif
            </section>

            @if($open || $asked->isNotEmpty())
                <section class="panel">
                    <h2 class="panel-title">Extra work<p>Work or money beyond the agreement. The CEO approves it, and the agreed amount stays the same.</p></h2>
                    @foreach($asked as $item)
                        <div class="mb-3 rounded-lg border {{ $item->extra_status === 'Waiting' ? 'border-yellow-300 bg-yellow-50' : 'border-gray-300 bg-gray-50' }} p-3 text-sm">
                            <div class="flex items-start justify-between gap-3"><p class="font-semibold text-brand">{{ $item->name }}@if(! $item->isLumpSum()), {{ $item->show($item->quantity) }} at {{ rupees($item->rate) }}@endif</p><p class="whitespace-nowrap font-bold text-brand">{{ rupees($item->amount) }}</p></div>
                            <p class="mt-1 text-gray-700">{{ $item->extra_reason }}</p>
                            <p class="mt-1 text-xs text-gray-600">Asked by {{ $item->asker?->name ?? 'unknown' }}, {{ $item->created_at?->format('d M Y') }}@if($item->extra_status === 'Rejected'). Rejected by {{ $item->decider?->name ?? 'unknown' }}: {{ $item->extra_note }}@endif</p>
                            @if($item->extra_status === 'Waiting' && $decide)
                                <form method="POST" action="{{ route('accounts.contracts.extra.decide', [$job, $item]) }}" class="mt-3 flex flex-wrap items-end gap-2">
                                    @csrf @method('PATCH')
                                    <input type="text" name="note" maxlength="500" placeholder="Note, needed to reject" aria-label="Note" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm max-sm:basis-full">
                                    <button name="decision" value="approve" class="btn btn-success max-sm:min-h-11 max-sm:flex-1">Approve</button>
                                    <button name="decision" value="reject" class="btn btn-danger max-sm:min-h-11 max-sm:flex-1">Reject</button>
                                </form>
                            @elseif($item->extra_status === 'Waiting')
                                <p class="mt-1 text-xs font-semibold text-yellow-800">Waiting for the CEO</p>
                            @endif
                        </div>
                    @endforeach
                    @if($manage && $open)
                        <details class="text-sm" @if($errors->hasAny(['name', 'rate', 'reason', 'unit', 'quantity'])) open @endif>
                            <summary class="cursor-pointer font-semibold text-accent max-sm:min-h-11">+ Add extra work</summary>
                            <form method="POST" action="{{ route('accounts.contracts.extra', $job) }}" class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
                                @csrf
                                <label class="{{ $label }} col-span-2 sm:col-span-4">What is extra?<input type="text" name="name" required maxlength="255" value="{{ old('name') }}" placeholder="200 sq ft more on the terrace" class="{{ $field }}"></label>
                                <label class="{{ $label }}">Quantity<input type="number" name="quantity" step="0.001" min="0.001" value="{{ old('quantity') }}" class="{{ $field }}"></label>
                                <label class="{{ $label }}">Unit<input type="text" name="unit" maxlength="30" value="{{ old('unit') }}" placeholder="{{ $agreed->first()?->unit ?? 'sq ft' }}" class="{{ $field }}"></label>
                                <label class="{{ $label }} col-span-2">Rate or amount ₹<input type="number" name="rate" required step="0.01" min="0.01" value="{{ old('rate') }}" class="{{ $field }}"><span class="text-xs font-normal text-gray-600">For one amount, leave quantity and unit empty.</span></label>
                                <label class="{{ $label }} col-span-2 sm:col-span-4">Why is it needed?<input type="text" name="reason" required maxlength="500" value="{{ old('reason') }}" class="{{ $field }}"></label>
                                <button class="btn btn-primary col-span-2 min-h-11 sm:justify-self-start">Send to the CEO</button>
                            </form>
                        </details>
                    @elseif($asked->isEmpty())
                        <p class="text-sm text-gray-600">None waiting.</p>
                    @endif
                </section>
            @endif

            @if($done->isNotEmpty())
                <section class="panel">
                    <h2 class="panel-title">Work Done entries of this contractor here<p>What the engineers entered on this project, to compare with.</p></h2>
                    <table class="sheet max-w-2xl">
                        <thead><tr><th>Work</th><th class="sheet-num">Quantity so far</th></tr></thead>
                        <tbody>@foreach($done as $row)<tr><td>{{ $row['name'] }}</td><td class="sheet-num whitespace-nowrap">{{ formatQuantity($row['quantity']) }} {{ $row['unit'] }}</td></tr>@endforeach</tbody>
                    </table>
                </section>
            @endif

            @if($job->bills->isNotEmpty())
                <section class="panel">
                    <h2 class="panel-title">Bills</h2>
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Number</th><th class="max-sm:hidden">Date</th><th class="sheet-num">Amount</th><th class="sheet-num max-sm:hidden">Held back</th><th class="sheet-num max-sm:hidden">Paid</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach($job->bills as $bill)
                                    <tr>
                                        <td>@if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a>@else{{ $bill->number }}@endif</td>
                                        <td class="whitespace-nowrap max-sm:hidden">{{ $bill->bill_date->format('d M Y') }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}</td>
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $bill->status === 'Open' && $bill->held_amount > 0 ? rupees($bill->held_amount) : '-' }}</td>
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ rupees($bill->paid_amount) }}</td>
                                        <td>@include('accounts._state', ['state' => $bill->state])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if($covered->days > 0)
                <section class="panel">
                    <h2 class="panel-title">Labour days covered by this contract</h2>
                    <p class="text-sm text-gray-700">{{ $covered->days }} attendance days, {{ date('d M Y', strtotime($covered->first_day)) }} to {{ date('d M Y', strtotime($covered->last_day)) }}. They are not billed by the day.</p>
                    @if($accounts)
                        <details class="mt-2 text-sm"><summary class="cursor-pointer font-semibold text-accent">Take days out again</summary>
                            <form method="POST" action="{{ route('accounts.contracts.uncover', $job) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf @method('PATCH')
                                <label class="{{ $label }}">From<input type="date" name="from" required value="{{ date('Y-m-d', strtotime($covered->first_day)) }}" class="{{ $field }}"></label>
                                <label class="{{ $label }}">To<input type="date" name="to" required value="{{ date('Y-m-d', strtotime($covered->last_day)) }}" class="{{ $field }}"></label>
                                <button class="btn btn-danger">Take out</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif
        </div>

        <div class="space-y-5">
            @if($job->status === 'Draft')
                <p class="rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-yellow-900">This is a draft. Award it before work is approved or billed.</p>
            @endif

            @if($accounts && $ready->isNotEmpty())
                <form method="POST" action="{{ route('accounts.contracts.bill', $job) }}" enctype="multipart/form-data" class="panel space-y-4"
                      x-data="{ items: @js($ready->mapWithKeys(fn ($item) => [$item->id => ['rate' => (float) $item->rate / ($item->isLumpSum() ? 100 : 1), 'most' => $item->amountFor($item->to_bill), 'all' => round($item->to_bill * ($item->isLumpSum() ? 100 : 1), 3)]])), quantities: @js($ready->mapWithKeys(fn ($item) => [$item->id => old('quantities.'.$item->id, round($item->to_bill * ($item->isLumpSum() ? 100 : 1), 3))])), deduction: @js(old('deduction', '')),
                                amount(id) { return Number(this.quantities[id]) === this.items[id].all ? this.items[id].most : Math.min(Math.round(Number(this.quantities[id] || 0) * this.items[id].rate * 100) / 100, this.items[id].most) },
                                get total() { return Object.keys(this.quantities).reduce((sum, id) => sum + this.amount(id), 0) - Number(this.deduction || 0) },
                                money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
                    @csrf
                    <h2 class="panel-title !mt-0">Make the bill<p>Finished, approved and not billed yet.</p></h2>
                    @foreach($ready as $item)
                        @php $most = round($item->to_bill * ($item->isLumpSum() ? 100 : 1), 3); @endphp
                        <label class="{{ $label }}"><span class="flex justify-between gap-2"><span>{{ $item->name }}</span><span class="whitespace-nowrap" x-text="money(amount({{ $item->id }}))"></span></span>
                            <input type="number" step="{{ $item->isLumpSum() ? '0.1' : '0.001' }}" min="0" max="{{ $most }}" name="quantities[{{ $item->id }}]" x-model="quantities[{{ $item->id }}]" class="{{ $field }}">
                            <span class="block text-xs font-normal text-gray-600">{{ $item->isLumpSum() ? 'Percent, up to '.formatQuantity($most).'%' : 'Up to '.$item->show($item->to_bill).' at '.rupees($item->rate) }}</span></label>
                    @endforeach
                    <div class="grid grid-cols-2 gap-3">
                        <label class="{{ $label }}">Deduct ₹<input type="number" name="deduction" step="0.01" min="0" x-model="deduction" class="{{ $field }}"></label>
                        <label class="{{ $label }}">Bill date<input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', today()->format('Y-m-d')) }}" class="{{ $field }}"></label>
                    </div>
                    <label class="{{ $label }}" x-cloak x-show="Number(deduction)">Why is it deducted?<input type="text" name="deduction_reason" maxlength="200" value="{{ old('deduction_reason') }}" class="{{ $field }}" :required="Number(deduction) > 0"></label>
                    <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600">(if there is one)</span><input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number') }}" class="{{ $field }}"></label>
                    @include('accounts._upload', ['label' => "Add the contractor's bill"])
                    <p class="flex items-baseline justify-between rounded-lg bg-brand-soft px-3 py-2 font-bold text-brand"><span>Total</span><span class="text-lg" x-text="money(total)"></span></p>
                    @if((float) $job->hold_percent)<p class="text-sm text-gray-700">{{ (float) $job->hold_percent }}% is held back until the PMO releases it.</p>@endif
                    <button class="btn btn-primary w-full min-h-11" :disabled="total <= 0">Save the bill</button>
                </form>
            @elseif($accounts && $open)
                <p class="panel text-sm text-gray-700">{{ $left > 0 ? 'There is nothing to bill until the PMO approves finished work.' : 'The agreed amount is fully billed. Only approved extra work can be billed now.' }}</p>
            @endif

            <section class="panel">
                <h2 class="panel-title">Agreement</h2>
                <dl class="space-y-2 text-sm text-brand">
                    <div class="flex justify-between gap-2"><dt>Status</dt><dd>@include('accounts.contracts._status')</dd></div>
                    <div class="flex justify-between gap-2"><dt>Type</dt><dd class="text-right font-semibold">{{ $job->type?->name ?? '-' }}</dd></div>
                    @if($job->awarded_at)<div class="flex justify-between gap-2"><dt>Awarded</dt><dd class="text-right font-semibold">{{ $job->awarded_at->format('d M Y') }}@if($job->awarder)<span class="block text-xs font-normal text-gray-600">{{ $job->awarder->name }}</span>@endif</dd></div>@endif
                    <div class="flex justify-between gap-2"><dt>Held back from each bill</dt><dd class="font-semibold">{{ (float) $job->hold_percent }}%</dd></div>
                </dl>
                @if($job->terms)<p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $job->terms }}</p>@endif
                @if($user->hasPermission('contractor_jobs.approve') && $job->status !== 'Draft')
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if($job->canBeReopened())<form method="POST" action="{{ route('accounts.contracts.reopen', $job) }}">@csrf @method('PATCH')<button class="btn btn-secondary">Correct the figures</button></form>@endif
                        <form method="POST" action="{{ route('accounts.contracts.close', $job) }}" @if($open) onsubmit="return confirm('Close this contract? Nothing more can be billed on it.')" @endif>@csrf @method('PATCH')<input type="hidden" name="open" value="{{ $open ? 0 : 1 }}"><button class="btn btn-secondary">{{ $open ? 'Close the contract' : 'Open it again' }}</button></form>
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
