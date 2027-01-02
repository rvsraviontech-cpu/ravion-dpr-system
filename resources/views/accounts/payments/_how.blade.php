{{-- How it was paid. The form around it keeps the chosen way in "method". $paidBy: the payment that is being corrected. --}}
@php $paidBy ??= null; @endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <label class="{{ $label }}">How
        <select name="method" x-model="method" class="{{ $field }}">@foreach($methods as $method)<option>{{ $method }}</option>@endforeach</select>
    </label>
    <label class="{{ $label }}" x-show="method !== 'Advance adjusted'">Paid from
        <select name="money_account_id" class="{{ $field }}" :required="method !== 'Advance adjusted'" :disabled="method === 'Advance adjusted'">
            @foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('money_account_id', $paidBy?->money_account_id) == $account->id)>{{ $account->name }}</option>@endforeach
        </select>
    </label>
    <label class="{{ $label }}" x-show="method !== 'Advance adjusted'"><span x-text="{ Cheque: 'Cheque number', Cash: 'Reference (if any)' }[method] ?? 'Reference number'"></span>
        <input type="text" name="reference" maxlength="100" value="{{ old('reference', $paidBy?->reference) }}" class="{{ $field }}" :required="! ['Cash', 'Advance adjusted'].includes(method)" :disabled="method === 'Advance adjusted'">
    </label>
    <label class="{{ $label }}">Date
        <input type="date" name="paid_on" required max="{{ today()->format('Y-m-d') }}" value="{{ old('paid_on', ($paidBy?->paid_on ?? today())->format('Y-m-d')) }}" class="{{ $field }}">
    </label>
</div>
