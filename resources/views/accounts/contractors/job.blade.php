@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $approve = $user->hasPermission('contractor_jobs.approve') && $job->status === 'Open';
    $accounts = $user->hasPermission('accounts.manage');
    $ready = $job->items->filter(fn ($item) => $item->to_bill > 0);
    $fixed = $job->isFixed();
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $job->name }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ $job->contractor->contractor_name }} · {{ $job->project?->project_name }} · {{ $job->kind }}{{ $job->status === 'Closed' ? ' · Closed' : '' }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex">
            @if($user->hasPermission('contractor_jobs.manage'))<a href="{{ route('accounts.contractors.jobs.edit', $job) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>@endif
            <a href="{{ route('accounts.contractors.show', $job->contractor_id) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <form method="POST" action="{{ route('accounts.contractors.jobs.approve', $job) }}" class="panel">
                @csrf @method('PATCH')
                <h2 class="panel-title">{{ $fixed ? 'Stages' : 'Work' }}@if($approve)<p>{{ $fixed ? 'Tick a stage once it is finished and good.' : 'Write how much is finished and good until today, in total.' }} Only approved work can be billed.</p>@endif</h2>
                <div class="overflow-x-auto">
                    <table class="sheet">
                        <thead><tr><th>{{ $fixed ? 'Stage' : 'Work' }}</th>@unless($fixed)<th class="sheet-num max-sm:hidden">Agreed</th><th class="sheet-num max-sm:hidden">Rate</th>@endunless<th class="sheet-num {{ $fixed ? '' : 'max-sm:hidden' }}">Amount</th><th>Approved</th><th class="sheet-num max-sm:hidden">Billed</th></tr></thead>
                        <tbody>
                            @foreach($job->items as $item)
                                <tr>
                                    <td>{{ $item->name }}@unless($fixed)<div class="text-xs text-gray-600 sm:hidden">{{ formatQuantity($item->quantity) }} {{ $item->unit }} at {{ rupees($item->rate) }}, {{ formatQuantity($item->billed_quantity) }} billed</div>@endunless @if($item->approver)<div class="text-xs text-gray-600">{{ $item->approver->name }}, {{ $item->approved_at?->format('d M Y') }}</div>@endif</td>
                                    @unless($fixed)
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ formatQuantity($item->quantity) }} {{ $item->unit }}</td>
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ rupees($item->rate) }}</td>
                                    @endunless
                                    <td class="sheet-num whitespace-nowrap {{ $fixed ? '' : 'max-sm:hidden' }}">{{ rupees($item->amount) }}</td>
                                    <td class="whitespace-nowrap">
                                        @if($approve && $fixed && $item->billed_quantity <= 0)
                                            <input type="hidden" name="approved[{{ $item->id }}]" value="0">
                                            <label class="flex items-center gap-2"><input type="checkbox" name="approved[{{ $item->id }}]" value="1" @checked($item->approved_quantity > 0) class="h-5 w-5 rounded border-blue-300 text-accent"> Finished</label>
                                        @elseif($approve && ! $fixed)
                                            <input type="number" step="0.001" min="{{ $item->billed_quantity }}" name="approved[{{ $item->id }}]" value="{{ old('approved.'.$item->id, (float) $item->approved_quantity) }}" aria-label="Approved quantity of {{ $item->name }}" class="w-28 rounded-lg border-blue-300 py-1 text-right text-sm"> {{ $item->unit }}
                                        @else
                                            {{ $fixed ? ($item->approved_quantity > 0 ? 'Finished' : 'Not yet') : formatQuantity($item->approved_quantity).' '.$item->unit }}
                                        @endif
                                        @if(! $fixed && $item->approved_quantity > $item->quantity)<div class="text-xs font-semibold text-amber-800">More than agreed</div>@endif
                                    </td>
                                    <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $fixed ? ($item->billed_quantity > 0 ? 'Yes' : '-') : formatQuantity($item->billed_quantity).' '.$item->unit }}</td>
                                </tr>
                            @endforeach
                            <tr class="{{ $fixed ? '' : 'max-sm:hidden' }}"><td colspan="{{ $fixed ? 1 : 3 }}" class="font-semibold">Total</td><td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($job->items->sum('amount')) }}</td><td></td><td class="max-sm:hidden"></td></tr>
                        </tbody>
                    </table>
                </div>
                @if($approve)<button class="btn btn-success mt-3 max-sm:w-full max-sm:min-h-11">Save approval</button>@endif
            </form>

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
                            <thead><tr><th>Number</th><th>Date</th><th class="sheet-num">Amount</th><th class="sheet-num">Held back</th><th class="sheet-num">Paid</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach($job->bills as $bill)
                                    <tr>
                                        <td>@if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a>@else{{ $bill->number }}@endif</td>
                                        <td class="whitespace-nowrap">{{ $bill->bill_date->format('d M Y') }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ $bill->status === 'Open' && $bill->held_amount > 0 ? rupees($bill->held_amount) : '-' }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($bill->paid_amount) }}</td>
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
                    <h2 class="panel-title">Labour days covered by this work</h2>
                    <p class="text-sm text-gray-700">{{ $covered->days }} attendance days, {{ date('d M Y', strtotime($covered->first_day)) }} to {{ date('d M Y', strtotime($covered->last_day)) }}. They are not billed by the day.</p>
                    @if($accounts)
                        <details class="mt-2 text-sm"><summary class="cursor-pointer font-semibold text-accent">Take days out again</summary>
                            <form method="POST" action="{{ route('accounts.contractors.jobs.uncover', $job) }}" class="mt-2 flex flex-wrap items-end gap-2">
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
            @if($accounts && $ready->isNotEmpty())
                <form method="POST" action="{{ route('accounts.contractors.jobs.bill', $job) }}" enctype="multipart/form-data" class="panel space-y-4"
                      x-data="{ rates: @js($ready->mapWithKeys(fn ($item) => [$item->id => (float) $item->rate])), quantities: @js($ready->mapWithKeys(fn ($item) => [$item->id => old('quantities.'.$item->id, $item->to_bill)])), adjustment: @js(old('adjustment', '')),
                                get total() { return Object.entries(this.quantities).reduce((sum, [id, quantity]) => sum + Math.round(Number(quantity || 0) * this.rates[id] * 100) / 100, 0) + Number(this.adjustment || 0) },
                                money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
                    @csrf
                    <h2 class="panel-title !mt-0">Make the bill<p>Approved and not billed yet.</p></h2>
                    @foreach($ready as $item)
                        <div class="text-sm">
                            @if($fixed)
                                <label class="flex items-start justify-between gap-2"><span class="flex items-start gap-2"><input type="checkbox" checked value="1" name="quantities[{{ $item->id }}]" class="mt-0.5 h-5 w-5 rounded border-blue-300 text-accent" @change="quantities[{{ $item->id }}] = $event.target.checked ? 1 : 0"> {{ $item->name }}</span><span class="whitespace-nowrap font-semibold text-brand">{{ rupees($item->rate) }}</span></label>
                            @else
                                <label class="{{ $label }}">{{ $item->name }}, {{ $item->unit }} at {{ rupees($item->rate) }}
                                    <input type="number" step="0.001" min="0" max="{{ $item->to_bill }}" name="quantities[{{ $item->id }}]" x-model="quantities[{{ $item->id }}]" class="{{ $field }}">
                                    <span class="block text-xs font-normal text-gray-600">Up to {{ formatQuantity($item->to_bill) }} {{ $item->unit }}</span></label>
                            @endif
                        </div>
                    @endforeach
                    <div class="grid grid-cols-2 gap-3">
                        <label class="{{ $label }}">Correction ₹<input type="number" name="adjustment" step="0.01" x-model="adjustment" placeholder="+ or -" class="{{ $field }}"></label>
                        <label class="{{ $label }}">Bill date<input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', today()->format('Y-m-d')) }}" class="{{ $field }}"></label>
                    </div>
                    <label class="{{ $label }}" x-show="Number(adjustment)">Why is it corrected?<input type="text" name="adjustment_reason" maxlength="200" value="{{ old('adjustment_reason') }}" class="{{ $field }}" :required="Number(adjustment) !== 0"></label>
                    <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600">(if there is one)</span><input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number') }}" class="{{ $field }}"></label>
                    @include('accounts._upload', ['label' => "Add the contractor's bill"])
                    <p class="flex items-baseline justify-between rounded-lg bg-brand-soft px-3 py-2 font-bold text-brand"><span>Total</span><span class="text-lg" x-text="money(total)"></span></p>
                    @if((float) $job->hold_percent)<p class="text-sm text-gray-700">{{ (float) $job->hold_percent }}% is held back until the PMO releases it.</p>@endif
                    <button class="btn btn-primary w-full min-h-11" :disabled="total <= 0">Save the bill</button>
                </form>
            @endif

            <section class="panel">
                <h2 class="panel-title">Terms</h2>
                <dl class="space-y-2 text-sm text-brand">
                    <div class="flex justify-between gap-2"><dt>Agreed amount</dt><dd class="font-semibold">{{ rupees($job->items->sum('amount')) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Held back</dt><dd class="font-semibold">{{ (float) $job->hold_percent }}%</dd></div>
                </dl>
                @if($job->terms)<p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $job->terms }}</p>@endif
            </section>
        </div>
    </div>
</div>
@endsection
