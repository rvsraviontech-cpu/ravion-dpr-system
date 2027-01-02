@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $amounts = $bills->mapWithKeys(fn ($row) => [$row->id => old('amounts.'.$row->id, old('amounts') === null && ($all || $row->is($bill)) ? ($already ? $row->due_now : $row->payable_now) : '')]);
    $most = fn ($row) => $already ? $row->due_now : $row->payable_now;
    $vendor = $bill->vendor;
    $methods = [...\App\Models\AccountPayment::METHODS, ...($advanceLeft > 0 ? [\App\Models\AccountPayment::FROM_ADVANCE] : [])];
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>Payment to {{ $bill->payee_name }}</h1>
        <p class="mt-1 text-sm text-blue-100">Pay in your bank or UPI app first, then record it here with the proof.</p>
    </div>

    @include('accounts._messages')

    @if($bill->saidPaid())
        <p class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">The delivery says Accounts already paid this by UPI. Do not pay it again: enter that payment's date and reference here.</p>
    @endif

    <form method="POST" action="{{ route('accounts.payments.store') }}" enctype="multipart/form-data" class="space-y-5"
          x-data="{ amounts: @js((object) $amounts->all()), method: @js(old('method', 'UPI')),
                    get total() { return Object.values(this.amounts).reduce((sum, amount) => sum + Number(amount || 0), 0) },
                    money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf

        <section class="panel">
            <h2 class="panel-title">{{ $bills->count() > 1 ? 'Which bills does it cover?' : 'Bill' }}@if($bills->count() > 1)<p>Write an amount only beside the bills you paid. A part of a bill is fine.</p>@endif</h2>
            <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                @foreach($bills as $row)
                    <div class="grid grid-cols-[minmax(0,1fr)_8.5rem] items-center gap-3 p-3 text-sm">
                        <div>
                            <a href="{{ route('accounts.bills.show', $row) }}" target="_blank" class="font-semibold text-accent hover:underline">{{ $row->number }}</a>
                            <span class="text-gray-800">{{ collect([$row->bill_number ? 'Bill '.$row->bill_number : $row->category, $row->place])->filter()->implode(' · ') }}</span>
                            <div class="text-xs text-gray-600">{{ rupees($most($row)) }} {{ $row->to_release > 0 && ! $already ? 'released' : 'left' }}, due {{ $row->due_date->format('d M Y') }}{{ $row->held_amount > 0 ? '. '.rupees($row->held_amount).' is held back' : '' }}{{ $row->to_release > 0 && ! $already ? '. '.rupees($row->to_release).' waits for the CEO' : '' }}
                                <button type="button" class="ml-1 font-semibold text-accent hover:underline" @click="amounts[{{ $row->id }}] = {{ $most($row) }}">Full amount</button></div>
                        </div>
                        <input type="number" step="0.01" min="0" max="{{ $most($row) }}" inputmode="decimal" name="amounts[{{ $row->id }}]" x-model="amounts[{{ $row->id }}]" aria-label="Amount for {{ $row->number }}" class="w-full rounded-lg border-blue-300 text-right text-sm">
                    </div>
                @endforeach
            </div>
            <p class="mt-3 flex items-baseline justify-between rounded-lg bg-brand-soft px-3 py-2 font-bold text-brand"><span>Total paid</span> <span class="text-lg" x-text="money(total)"></span></p>
        </section>

        @if($vendor && ($vendor->account_number || $vendor->upi_id))
            <section class="panel">
                <h2 class="panel-title">Pay to</h2>
                <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                    @foreach(['Account name' => $vendor->account_holder, 'Bank' => $vendor->bank_name, 'Account number' => $vendor->account_number, 'IFSC' => $vendor->ifsc_code, 'UPI ID' => $vendor->upi_id] as $name => $value)
                        @if($value)<div class="min-w-0"><dt class="text-xs text-gray-600">{{ $name }}</dt><dd class="break-words font-semibold text-brand">{{ $value }}</dd></div>@endif
                    @endforeach
                </dl>
            </section>
        @elseif($vendor && auth()->user()->hasPermission('vendors.view'))
            <p class="text-sm text-gray-700">The bank and UPI details of this vendor are missing. <a href="{{ route('vendors.edit', $vendor) }}" class="font-semibold text-accent hover:underline">Add them</a></p>
        @endif

        <section class="panel">
            <h2 class="panel-title">How was it paid?</h2>
            @if($already)
                <label class="{{ $label }} mb-4 rounded-lg border border-yellow-300 bg-yellow-50 p-3">The CEO did not release this in the ERP. Who approved it by phone, and when?
                    <input type="text" name="call_note" required maxlength="500" value="{{ old('call_note') }}" class="{{ $field }}"><span class="text-xs font-normal text-gray-700">The CEO is asked to confirm it.</span></label>
            @endif
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="{{ $label }}">How
                    <select name="method" x-model="method" class="{{ $field }}">@foreach($methods as $method)<option>{{ $method }}</option>@endforeach</select>
                </label>
                <label class="{{ $label }}" x-show="method !== 'Advance adjusted'">Paid from
                    <select name="money_account_id" class="{{ $field }}" :required="method !== 'Advance adjusted'" :disabled="method === 'Advance adjusted'">
                        @foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('money_account_id') == $account->id)>{{ $account->name }}</option>@endforeach
                    </select>
                </label>
                <label class="{{ $label }}" x-show="method !== 'Advance adjusted'"><span x-text="{ Cheque: 'Cheque number', Cash: 'Reference (if any)' }[method] ?? 'Reference number'"></span>
                    <input type="text" name="reference" maxlength="100" value="{{ old('reference') }}" class="{{ $field }}" :required="! ['Cash', 'Advance adjusted'].includes(method)" :disabled="method === 'Advance adjusted'">
                </label>
                <label class="{{ $label }}">Date
                    <input type="date" name="paid_on" required max="{{ today()->format('Y-m-d') }}" value="{{ old('paid_on', today()->format('Y-m-d')) }}" class="{{ $field }}">
                </label>
                <label class="{{ $label }} sm:col-span-2 lg:col-span-4">Note
                    <input type="text" name="note" maxlength="500" value="{{ old('note') }}" class="{{ $field }}">
                </label>
            </div>
            @if($advanceLeft > 0)<p class="mt-3 text-sm text-gray-700">{{ rupees($advanceLeft) }} of advance is left with {{ $bill->payee_name }}. Choose "Advance adjusted" to take it off this bill.</p>@endif
            <div class="mt-4" x-show="method !== 'Advance adjusted'">@include('accounts._upload', ['label' => 'Add the payment proof, such as the UPI screenshot'])</div>
        </section>

        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11" :disabled="total <= 0">Save payment</button>
            <a href="{{ route('accounts.bills.show', $bill) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
