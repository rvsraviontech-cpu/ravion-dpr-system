@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $lefts = $stages->map(fn ($row) => ['id' => $row['stage']->id, 'left' => $row['left']]);
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>Money received</h1>
        <p class="mt-1 text-sm text-blue-100">{{ collect([$contract->project->project_name, $contract->project->client_name])->filter()->implode(' · ') }}</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ route('accounts.collections.store', $contract->project_id) }}" enctype="multipart/form-data" class="space-y-5"
          x-data="{ stages: @js($lefts), amount: @js(old('amount', '')), amounts: @js((object) collect(old('amounts', []))->all()), method: @js(old('method', 'Bank transfer')),
                    get rest() { return Math.round((Number(this.amount || 0) - Object.values(this.amounts).reduce((sum, amount) => sum + Number(amount || 0), 0)) * 100) / 100 },
                    share() {
                        let left = Math.round(Number(this.amount || 0) * 100);
                        for (const stage of this.stages) { const part = Math.min(left, Math.round(stage.left * 100)); this.amounts[stage.id] = part > 0 ? (part / 100).toFixed(2) : ''; left -= part }
                    },
                    money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
        @csrf
        <section class="panel">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="{{ $label }}">Amount received ₹<input type="number" step="0.01" min="0.01" inputmode="decimal" name="amount" required autofocus x-model="amount" @input="share()" class="{{ $field }}"></label>
                <label class="{{ $label }}">Date<input type="date" name="received_on" required max="{{ today()->format('Y-m-d') }}" value="{{ old('received_on', today()->format('Y-m-d')) }}" class="{{ $field }}"></label>
                <label class="{{ $label }}">How<select name="method" x-model="method" class="{{ $field }}">@foreach(\App\Models\AccountPayment::METHODS as $method)<option>{{ $method }}</option>@endforeach</select></label>
                <label class="{{ $label }}">Came into
                    <select name="money_account_id" required class="{{ $field }}"><option value="">Choose the account</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('money_account_id') == $account->id)>{{ $account->name }}</option>@endforeach</select></label>
                <label class="{{ $label }}"><span x-text="{ Cheque: 'Cheque number', Cash: 'Reference (if any)' }[method] ?? 'Reference number'">Reference number</span><input type="text" name="reference" maxlength="100" value="{{ old('reference') }}" :required="method !== 'Cash'" class="{{ $field }}"></label>
                <label class="{{ $label }}">Note (if any)<input type="text" name="note" maxlength="500" value="{{ old('note') }}" class="{{ $field }}"></label>
            </div>
            <div class="mt-4">@include('accounts._upload', ['label' => 'Add the bank message or screenshot, if you have it'])</div>
        </section>

        @if($stages->isNotEmpty())
            <section class="panel">
                <h2 class="panel-title">For which stages?<p>Filled in by itself, the oldest due stage first. Change it if the client paid for something else.</p></h2>
                <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                    @foreach($stages as $row)
                        <div class="grid grid-cols-[minmax(0,1fr)_8.5rem] items-center gap-3 p-3 text-sm">
                            <div><div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-brand">{{ $row['stage']->title }}</span> @include('accounts._state', ['state' => $row['state']])</div><div class="text-xs text-gray-600">{{ rupees($row['left']) }} left{{ $row['late'] ? ', '.$row['late'].($row['late'] === 1 ? ' day' : ' days').' late' : '' }}</div></div>
                            <input type="number" step="0.01" min="0" max="{{ $row['left'] }}" inputmode="decimal" name="amounts[{{ $row['stage']->id }}]" x-model="amounts[{{ $row['stage']->id }}]" aria-label="Amount for {{ $row['stage']->title }}" class="w-full rounded-lg border-blue-300 text-right text-sm">
                        </div>
                    @endforeach
                </div>
                <p x-cloak x-show="rest > 0" class="mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900"><span class="font-semibold" x-text="money(rest)"></span> is not against any stage. It is still counted as received.</p>
                <p x-cloak x-show="rest < 0" class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">The stages are <span class="font-semibold" x-text="money(-rest)"></span> more than the amount received.</p>
            </section>
        @endif

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <a href="{{ route('accounts.collections.show', $contract->project_id) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
            <button class="btn btn-primary max-sm:min-h-11" :disabled="rest < 0">Save</button>
        </div>
    </form>
</div>
@endsection
