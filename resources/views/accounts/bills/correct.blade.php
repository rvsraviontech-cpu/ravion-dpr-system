@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
@endphp
<div class="bright mx-auto max-w-3xl space-y-5">
    <div class="page-hero">
        <h1>Edit {{ $bill->number }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ collect([$bill->payee_name, $bill->category ?: $bill->kind, $bill->place])->implode(' · ') }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ route('accounts.bills.update', $bill) }}" class="panel space-y-4">
        @csrf @method('PUT')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}">Amount ₹<input type="number" name="amount" required step="0.01" min="0.01" inputmode="decimal" value="{{ old('amount', $bill->amount) }}" class="{{ $field }}"></label>
            <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600">(if there is one)</span><input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number', $bill->bill_number) }}" class="{{ $field }}"></label>
            <label class="{{ $label }}">Bill date<input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', $bill->bill_date->format('Y-m-d')) }}" class="{{ $field }}"></label>
            <label class="{{ $label }}">Pay by<input type="date" name="due_date" required value="{{ old('due_date', $bill->due_date->format('Y-m-d')) }}" class="{{ $field }}"></label>
            <label class="{{ $label }} sm:col-span-2">Details<textarea name="description" rows="2" maxlength="2000" class="{{ $field }}">{{ old('description', $bill->description) }}</textarea></label>
        </div>
        <p class="text-sm text-gray-700">@if($bill->parts->isNotEmpty())The ERP worked out this amount. If you change it, the difference is shown on its own line. @endif A higher amount goes to the CEO again. If more is paid than the new amount, the payment is lowered too.</p>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            <a href="{{ route('accounts.bills.show', $bill) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
