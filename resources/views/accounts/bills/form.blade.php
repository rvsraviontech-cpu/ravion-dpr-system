@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    // Opened from Monthly Expenses: nothing to choose but the bill type.
    $monthly = ! $bill->exists && request('kind') === \App\Models\AccountBill::MONTHLY;
    $type = old('expense_type', $bill->kind === 'Monthly expense' ? $bill->category : '');
@endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>{{ $bill->exists ? 'Edit '.$bill->number : ($monthly ? 'Add a monthly bill' : 'Add a bill') }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $monthly ? 'It goes to the CEO for approval, whatever the amount. Only then can it be paid.' : 'Bills for delivered material come from the Material Receipt. Add here only what has no delivery in the ERP.' }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" enctype="multipart/form-data" class="panel space-y-5" x-data="{ type: @js($type), kind: @js(old('kind', $bill->kind)), hold: @js(old('hold_percent', $bill->exists ? (float) $bill->hold_percent : '')) }"
          action="{{ $bill->exists ? route('accounts.bills.update', $bill) : route('accounts.bills.store') }}">
        @csrf
        @if($bill->exists) @method('PUT') @endif

        @if($monthly)<input type="hidden" name="kind" value="Monthly expense">@else
        <fieldset>
            <legend class="{{ $label }}">What is it?</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach([
                    \App\Models\AccountBill::MONTHLY => 'Salaries, rent, groceries, phone, internet, electricity',
                    \App\Models\AccountBill::OTHER => 'Not a monthly bill, such as machinery hire or fuel',
                    \App\Models\AccountBill::CONTRACTOR => 'Only if it is not made under Contractor Bills',
                    \App\Models\AccountBill::ADVANCE => 'Money given before the work',
                    \App\Models\AccountBill::VENDOR => 'An old bill, or one with no delivery here',
                    \App\Models\AccountBill::EXPENSE => 'Someone paid with their own money',
                ] as $kind => $hint)
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm" :class="kind === @js($kind) ? 'border-accent bg-brand-soft' : 'border-blue-200'">
                        <input type="radio" name="kind" value="{{ $kind }}" x-model="kind" class="mt-0.5 border-blue-300 text-accent">
                        <span><span class="block font-semibold text-brand">{{ $kind }}</span><span class="block text-xs text-gray-600">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <label class="{{ $label }}" x-show="kind === 'Monthly expense'" @unless($monthly) x-cloak @endunless>Bill type
                <select name="expense_type" x-model="type" class="{{ $field }}" :required="kind === 'Monthly expense'" :disabled="kind !== 'Monthly expense'">
                    <option value="">Choose the bill type</option>
                    @foreach($types as $billType)<option value="{{ $billType }}">{{ $billType }}</option>@endforeach
                    <option value="new">+ Add a new bill type</option>
                </select>
            </label>
            <label class="{{ $label }}" x-show="kind === 'Monthly expense' && type === 'new'" x-cloak>New bill type
                <input type="text" name="new_type" maxlength="60" value="{{ old('new_type') }}" class="{{ $field }}" :required="kind === 'Monthly expense' && type === 'new'" :disabled="kind !== 'Monthly expense' || type !== 'new'">
                <span class="text-xs font-normal text-gray-600">It stays in the list for the next months.</span>
            </label>
            <label class="{{ $label }}" x-show="kind === 'Vendor bill'" x-cloak>Vendor
                <select name="vendor_id" class="{{ $field }}" :disabled="kind !== 'Vendor bill'">
                    <option value="">Choose the vendor</option>
                    @foreach($vendors as $vendor)<option value="{{ $vendor->id }}" @selected(old('vendor_id', $bill->vendor_id) == $vendor->id)>{{ $vendor->vendor_name }}{{ $vendor->credit_days ? ' ('.$vendor->credit_days.' days credit)' : '' }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}" x-show="kind.startsWith('Contractor')" x-cloak>Contractor
                <select name="contractor_id" class="{{ $field }}" :disabled="! kind.startsWith('Contractor')" @change="hold = $event.target.selectedOptions[0].dataset.hold ?? ''">
                    <option value="">Choose the contractor</option>
                    @foreach($contractors as $contractor)<option value="{{ $contractor->id }}" data-hold="{{ (float) $contractor->hold_percent }}" @selected(old('contractor_id', $bill->contractor_id) == $contractor->id)>{{ $contractor->contractor_name }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}" x-show="kind === 'Engineer expense'" x-cloak>Who spent the money
                <select name="user_id" class="{{ $field }}" :disabled="kind !== 'Engineer expense'">
                    <option value="">Choose the person</option>
                    @foreach($users as $person)<option value="{{ $person->id }}" @selected(old('user_id', $bill->user_id) == $person->id)>{{ $person->name }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}" x-show="['Monthly expense', 'Other'].includes(kind)" x-cloak>Pay to
                <input type="text" name="payee_name" maxlength="255" value="{{ old('payee_name', in_array($bill->kind, ['Monthly expense', 'Other'], true) ? $bill->payee_name : '') }}" class="{{ $field }}" :required="['Monthly expense', 'Other'].includes(kind)" :disabled="! ['Monthly expense', 'Other'].includes(kind)">
            </label>
            <label class="{{ $label }}">Project
                <select name="project_id" class="{{ $field }}">
                    <option value="">Head Office, no project</option>
                    @foreach($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id', $bill->project_id) == $project->id)>{{ $project->project_name }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}">Amount ₹, with GST
                <input type="number" name="amount" step="0.01" min="0.01" required inputmode="decimal" value="{{ old('amount', $bill->amount) }}" class="{{ $field }}">
            </label>
            @unless($bill->hold_released_at)
                <label class="{{ $label }}" x-show="kind === 'Contractor bill'" x-cloak>Hold back % <span class="font-normal text-gray-600">(until the work is approved)</span>
                    <input type="number" name="hold_percent" step="0.01" min="0" max="100" x-model="hold" class="{{ $field }}" :disabled="kind !== 'Contractor bill'">
                </label>
            @endunless
            <label class="{{ $label }}" x-show="kind !== 'Monthly expense'">What for
                <input type="text" name="category" maxlength="100" :required="['Other', 'Engineer expense'].includes(kind)" list="categories" value="{{ old('category', $bill->kind === 'Monthly expense' ? '' : $bill->category) }}" class="{{ $field }}" :disabled="kind === 'Monthly expense'">
                <datalist id="categories">@foreach($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
            </label>
            <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600" x-show="kind !== 'Vendor bill'">(if there is one)</span>
                <input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number', $bill->bill_number) }}" class="{{ $field }}" :required="kind === 'Vendor bill'">
            </label>
            <label class="{{ $label }}">Bill date
                <input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', $bill->bill_date?->format('Y-m-d')) }}" class="{{ $field }}">
                <span class="text-xs font-normal text-gray-600" x-show="kind === 'Monthly expense'" x-cloak>It counts in the month of this date.</span>
            </label>
            <label class="{{ $label }}">Pay by <span class="font-normal text-gray-600"><span x-text="kind === 'Vendor bill' ? '(empty: after the credit days)' : '(empty: in {{ config('accounts.days_to_pay') }} days)'"></span></span>
                <input type="date" name="due_date" value="{{ old('due_date', $bill->exists ? $bill->due_date->format('Y-m-d') : '') }}" class="{{ $field }}">
            </label>
            <label class="{{ $label }} sm:col-span-2">Details
                <textarea name="description" rows="2" maxlength="2000" class="{{ $field }}">{{ old('description', $bill->description) }}</textarea>
            </label>
        </div>

        @include('accounts._upload', ['label' => 'Add the bill photo or PDF'])

        <p class="text-sm text-gray-700"><span x-show="kind !== 'Vendor bill' && ! @js($monthly)">It goes to the CEO for approval. Only then can it be paid.</span><span x-show="kind === 'Vendor bill'" x-cloak>Above {{ rupees(config('accounts.approval_limit')) }} the CEO has to release it before it is paid.</span></p>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            <a href="{{ $bill->exists ? route('accounts.bills.show', $bill) : route($monthly ? 'accounts.monthly.index' : 'accounts.bills.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
