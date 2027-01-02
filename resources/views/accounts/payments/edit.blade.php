@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>Edit {{ $payment->number }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ rupees($payment->amount) }} to {{ $payment->payee_name }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ route('accounts.payments.update', $payment) }}" class="panel space-y-5" x-data="{ method: @js(old('method', $payment->method)) }">
        @csrf @method('PUT')
        <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
            @foreach($payment->lines as $line)
                <label class="grid grid-cols-[minmax(0,1fr)_8.5rem] items-center gap-3 p-3 text-sm">
                    <span><span class="font-semibold text-brand">{{ $line->bill->number }}</span> <span class="text-gray-800">{{ collect([$line->bill->bill_number ? 'Bill '.$line->bill->bill_number : $line->bill->category, $line->bill->place])->filter()->implode(' · ') }}</span></span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" name="amounts[{{ $line->account_bill_id }}]" value="{{ old('amounts.'.$line->account_bill_id, $line->amount) }}" aria-label="Amount for {{ $line->bill->number }}" class="w-full rounded-lg border-blue-300 text-right text-sm">
                </label>
            @endforeach
        </div>
        @if($payment->lines->count() > 1)<p class="text-sm text-gray-700">Leave a bill empty to take it off this payment.</p>@endif
        @include('accounts.payments._how', ['paidBy' => $payment])
        <label class="{{ $label }}">Note<input type="text" name="note" maxlength="500" value="{{ old('note', $payment->note) }}" class="{{ $field }}"></label>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            <a href="{{ route('accounts.payments.show', $payment) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
