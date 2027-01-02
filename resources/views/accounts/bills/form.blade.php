@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    // Opened from Monthly Expenses: nothing to choose but the bill type.
    $monthly = ! $bill->exists && request('kind') === \App\Models\AccountBill::MONTHLY;
    $site = \App\Models\AccountBill::SITE;
    $known = in_array($bill->category, \App\Models\AccountBill::SITE_TYPES, true);
    $siteType = old('site_type', $bill->kind === $site && $bill->exists ? ($known ? $bill->category : 'other') : '');
    $fromSite = old('from_site', $bill->isMove() ? ($bill->from_project_id ?? 'office') : '');
    $limit = \App\Models\AccountSetting::approvalLimit();
    $named = ['Monthly expense', 'Other', $site];
    $type = old('expense_type', $bill->kind === 'Monthly expense' ? $bill->category : '');
@endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>{{ $bill->exists ? 'Edit '.$bill->number : ($monthly ? 'Add a monthly bill' : 'Add a bill') }}</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $monthly ? 'It goes to the CEO for approval, whatever the amount. Only then can it be paid.' : 'Bills for delivered material come from the Material Receipt. Add here what has no delivery in the ERP.' }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" enctype="multipart/form-data" class="panel space-y-5" x-data="{ type: @js($type), site: @js($siteType), amount: @js(old('amount', $bill->amount ?? '')), payment: @js(old('payment', 'unpaid')), method: @js(old('method', 'UPI')), get isSite() { return this.kind === 'Site expense' }, get isMove() { return this.isSite && @js(\App\Models\AccountBill::MOVES).includes(this.site) }, get paid() { return this.isSite && this.payment === 'paid' }, kind: @js(old('kind', $bill->kind)), hold: @js(old('hold_percent', $bill->exists ? (float) $bill->hold_percent : '')) }"
          action="{{ $bill->exists ? route('accounts.bills.update', $bill) : route('accounts.bills.store') }}">
        @csrf
        @if($bill->exists) @method('PUT') @endif

        @if($monthly)<input type="hidden" name="kind" value="Monthly expense">@else
        <fieldset>
            <legend class="{{ $label }}">What is it?</legend>
            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach([
                    $site => 'Auto between sites, cleaning, food or anything else a site needs',
                    \App\Models\AccountBill::MONTHLY => 'Salaries, rent, groceries, phone, internet, electricity',
                    \App\Models\AccountBill::CONTRACTOR => 'Only if it is not made under Contractor Bills',
                    \App\Models\AccountBill::ADVANCE => 'Money given before the work',
                    \App\Models\AccountBill::VENDOR => 'An old bill, or one with no delivery here',
                    \App\Models\AccountBill::EXPENSE => 'Someone paid with their own money',
                    ...($bill->kind === 'Other' ? [\App\Models\AccountBill::OTHER => 'Entered before site expenses had their own type'] : []),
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
            <label class="{{ $label }}" x-show="isSite" x-cloak>What was it for?
                <select name="site_type" x-model="site" class="{{ $field }}" :required="isSite" :disabled="! isSite">
                    <option value="">Choose</option>
                    @foreach(\App\Models\AccountBill::SITE_TYPES as $siteName)<option value="{{ $siteName }}">{{ $siteName }}</option>@endforeach
                    <option value="other">Other</option>
                </select>
            </label>
            <label class="{{ $label }}" x-show="isSite && site === 'other'" x-cloak>Write what it was for
                <input type="text" name="site_other" maxlength="100" value="{{ old('site_other', $bill->kind === $site && ! $known ? $bill->category : '') }}" placeholder="Such as machinery hire or diesel" class="{{ $field }}" :required="isSite && site === 'other'" :disabled="! isSite || site !== 'other'">
            </label>
            <label class="{{ $label }}" x-show="isMove" x-cloak>From
                <select name="from_site" class="{{ $field }}" :required="isMove" :disabled="! isMove">
                    <option value="">Choose where it came from</option>
                    <option value="office" @selected($fromSite === 'office')>Head Office or its store</option>
                    @foreach($projects as $project)<option value="{{ $project->id }}" @selected($fromSite == $project->id)>{{ $project->project_name }}</option>@endforeach
                </select>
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
            <label class="{{ $label }}" x-show="@js($named).includes(kind)" x-cloak><span x-text="paid ? 'Paid to' : 'Pay to'">Pay to</span> <span class="font-normal text-gray-600" x-show="isSite">(driver, cleaner or shop, if known)</span>
                <input type="text" name="payee_name" maxlength="255" value="{{ old('payee_name', in_array($bill->kind, $named, true) && ! ($bill->kind === $site && $bill->payee_name === $bill->category) ? $bill->payee_name : '') }}" class="{{ $field }}" :required="['Monthly expense', 'Other'].includes(kind)" :disabled="! @js($named).includes(kind)">
            </label>
            <label class="{{ $label }}"><span x-text="isMove ? 'To site' : (isSite ? 'Site' : 'Project')">Project</span> <span class="font-normal text-gray-600" x-show="isMove" x-cloak>(the cost counts here)</span>
                <select name="project_id" class="{{ $field }}" :required="isSite">
                    <option value="" x-text="isSite ? 'Choose the site' : 'Head Office, no project'">Head Office, no project</option>
                    @foreach($projects as $project)<option value="{{ $project->id }}" @selected(old('project_id', $bill->project_id) == $project->id)>{{ $project->project_name }}</option>@endforeach
                </select>
            </label>
            <label class="{{ $label }}">Amount ₹, with GST
                <input type="number" name="amount" step="0.01" min="0.01" required inputmode="decimal" x-model="amount" class="{{ $field }}">
            </label>
            @unless($bill->hold_released_at)
                <label class="{{ $label }}" x-show="kind === 'Contractor bill'" x-cloak>Hold back % <span class="font-normal text-gray-600">(until the work is approved)</span>
                    <input type="number" name="hold_percent" step="0.01" min="0" max="100" x-model="hold" class="{{ $field }}" :disabled="kind !== 'Contractor bill'">
                </label>
            @endunless
            <label class="{{ $label }}" x-show="kind !== 'Monthly expense' && ! isSite">What for
                <input type="text" name="category" maxlength="100" :required="['Other', 'Engineer expense'].includes(kind)" list="categories" value="{{ old('category', in_array($bill->kind, ['Monthly expense', $site], true) ? '' : $bill->category) }}" class="{{ $field }}" :disabled="kind === 'Monthly expense' || isSite">
                <datalist id="categories">@foreach($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
            </label>
            <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600" x-show="kind !== 'Vendor bill'">(if there is one)</span>
                <input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number', $bill->bill_number) }}" class="{{ $field }}" :required="kind === 'Vendor bill'">
            </label>
            <label class="{{ $label }}">Bill date
                <input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', $bill->bill_date?->format('Y-m-d')) }}" class="{{ $field }}">
                <span class="text-xs font-normal text-gray-600" x-show="kind === 'Monthly expense'" x-cloak>It counts in the month of this date.</span>
            </label>
            <label class="{{ $label }}" x-show="! paid">Pay by <span class="font-normal text-gray-600"><span x-text="kind === 'Vendor bill' ? '(empty: after the credit days)' : '(empty: in {{ config('accounts.days_to_pay') }} days)'"></span></span>
                <input type="date" name="due_date" value="{{ old('due_date', $bill->exists ? $bill->due_date->format('Y-m-d') : '') }}" class="{{ $field }}">
            </label>
            <label class="{{ $label }} sm:col-span-2">Details
                <textarea name="description" rows="2" maxlength="2000" class="{{ $field }}">{{ old('description', $bill->description) }}</textarea>
            </label>
        </div>

        @include('accounts._upload', ['label' => 'Add the bill photo or PDF'])

        @unless($bill->exists)
            <fieldset x-show="isSite" x-cloak class="rounded-lg border border-blue-200 bg-brand-soft p-4">
                <legend class="sr-only">Is it paid?</legend>
                <p class="text-sm font-semibold text-brand">Is it paid?</p>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm text-brand">
                    <label class="flex items-center gap-2 max-sm:min-h-10"><input type="radio" name="payment" value="unpaid" x-model="payment" :disabled="! isSite" class="border-blue-300 text-accent"> Not paid yet</label>
                    <label class="flex items-center gap-2 max-sm:min-h-10"><input type="radio" name="payment" value="paid" x-model="payment" :disabled="! isSite" class="border-blue-300 text-accent"> Paid already</label>
                </div>
                <fieldset x-show="paid" :disabled="! paid" class="mt-4 space-y-4">
                    <label x-show="Number(amount) > {{ $limit }}" class="{{ $label }} rounded-lg border border-yellow-300 bg-yellow-50 p-3">Above {{ rupees($limit) }} the CEO has to approve it. Who approved it by phone, and when?
                        <input type="text" name="call_note" maxlength="500" value="{{ old('call_note') }}" class="{{ $field }}" :required="paid && Number(amount) > {{ $limit }}"><span class="text-xs font-normal text-gray-700">The CEO is asked to confirm it. Without a phone approval choose "Not paid yet".</span></label>
                    @include('accounts.payments._how')
                    @include('accounts._upload', ['label' => 'Add the payment proof, such as the UPI screenshot', 'name' => 'proof'])
                </fieldset>
            </fieldset>
        @endunless

        <p class="text-sm text-gray-700" x-show="isSite && ! paid" x-cloak x-text="Number(amount) > {{ $limit }} ? 'Above {{ rupees($limit) }} it goes to the CEO for approval. Only then can it be paid.' : 'Up to {{ rupees($limit) }} it can be paid without the CEO.'"></p>
        <p class="text-sm text-gray-700" x-show="! isSite"><span x-show="kind !== 'Vendor bill' && ! @js($monthly)">It goes to the CEO for approval. Only then can it be paid.</span><span x-show="kind === 'Vendor bill'" x-cloak>Above {{ rupees($limit) }} the CEO has to release it before it is paid.</span></p>
        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary max-sm:min-h-11">Save</button>
            <a href="{{ $bill->exists ? route('accounts.bills.show', $bill) : route($monthly ? 'accounts.monthly.index' : 'accounts.bills.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </form>
</div>
@endsection
