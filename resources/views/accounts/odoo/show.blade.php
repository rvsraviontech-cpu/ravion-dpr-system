@extends('layouts.app')

@section('content')
@php
    $manage = auth()->user()->hasPermission('accounts.manage');
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $cost = old('cost', $cost ?? ($payee && str_starts_with($payee, 'vendor') ? 'materials' : ($payee ? 'contractor' : '')));
    $parts = old('parts', [['project_id' => $project?->id, 'amount' => (float) $entry->amount]]);
    $repeat = $entry->state === 'To sort' && $entry->isPossibleRepeat();
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <h1 class="break-words">{{ $entry->title }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ collect([$entry->party, rupees($entry->amount), 'from Odoo'])->filter()->implode(' · ') }}</p>
        </div>
        <div class="flex gap-2">
            @if($next)<a href="{{ route('accounts.odoo.show', $next) }}" class="btn btn-primary max-sm:min-h-11">Next to sort</a>@endif
            <a href="{{ route('accounts.odoo.index', ['kind' => $entry->kind]) }}" class="btn btn-secondary max-sm:min-h-11">Back to the list</a>
        </div>
    </div>

    @include('accounts._messages')

    @if($repeat)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
            <p><span class="font-semibold">This may be a repeat</span> of <a href="{{ route('accounts.odoo.show', $entry->looksLike) }}" class="font-semibold underline">{{ $entry->looksLike->title }}</a>, {{ rupees($entry->looksLike->amount) }} on {{ $entry->looksLike->entry_date->format('d M Y') }}{{ $entry->looksLike->reference ? ': '.$entry->looksLike->reference : '' }}.</p>
            @if($manage)
                <form method="POST" action="{{ route('accounts.odoo.sort') }}" class="mt-2 flex flex-wrap gap-2">
                    @csrf @method('PATCH')
                    <input type="hidden" name="entries[]" value="{{ $entry->id }}"><input type="hidden" name="note" value="Repeat of {{ $entry->looksLike->title }}">
                    <button name="action" value="not_needed" class="btn btn-danger max-sm:min-h-11">It is a repeat, leave it out</button>
                    <button name="action" value="not_a_repeat" class="btn btn-secondary max-sm:min-h-11">It is a different one</button>
                </form>
            @endif
        </div>
    @endif
    @if($already)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">This cost may already be in the ERP.</span> Check before you move it, so that it is not counted twice:
            <ul class="mt-1 list-disc pl-5">@foreach($already as $row)<li>@if($row['url'])<a href="{{ $row['url'] }}" class="font-semibold underline">{{ $row['text'] }}</a>@else{{ $row['text'] }}@endif</li>@endforeach</ul></div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div class="min-w-0 space-y-5">
            <section class="panel">
                <h2 class="panel-title">In Odoo</h2>
                <dl class="sheet-details">
                    <dt>Name</dt><dd>{{ $entry->party ?: '-' }}</dd>
                    <dt>Amount</dt><dd class="font-semibold">{{ rupees($entry->amount) }}{{ (float) $entry->tax ? ', GST '.rupees($entry->tax).' included' : '' }}</dd>
                    <dt>Date</dt><dd>{{ $entry->entry_date->format('d M Y') }}</dd>
                    <dt>Bill date</dt><dd>{{ $entry->bill_date?->format('d M Y') ?? '-' }}</dd>
                    <dt>Journal</dt><dd>{{ $entry->journal ?: '-' }}</dd>
                    <dt>Status</dt><dd>{{ collect([$entry->odoo_status, $entry->journal_status && $entry->journal_status !== $entry->odoo_status ? $entry->journal_status.' in the journal' : null])->filter()->implode(', ') ?: '-' }}</dd>
                    <dt>Text</dt><dd class="sheet-wide">{{ $entry->reference ?: '-' }}</dd>
                </dl>
                <details class="mt-3 text-sm"><summary class="cursor-pointer font-semibold text-accent">Every column from the sheets</summary>
                    @foreach($entry->sheets as $sheet => $columns)
                        <h3 class="mb-1 mt-3 font-semibold text-brand">{{ \App\Services\OdooSheetReader::SHEETS[$sheet] ?? $sheet }}</h3>
                        <table class="sheet"><tbody>@foreach($columns as $heading => $value)<tr><td class="w-2/5 font-semibold">{{ $heading }}</td><td>{{ $value ?? '-' }}</td></tr>@endforeach</tbody></table>
                    @endforeach
                </details>
            </section>

            @if($entry->kind === 'bill')
                <section class="panel">
                    <h2 class="panel-title">Payments for this bill <p>Found by the bill number, or by the name and amount.</p></h2>
                    @forelse($entry->payments as $payment)
                        <a href="{{ route('accounts.odoo.show', $payment) }}" class="flex justify-between gap-3 py-1 text-sm hover:underline"><span class="text-accent">{{ $payment->title }}, {{ $payment->entry_date->format('d M Y') }}, {{ $payment->journal }}</span><span class="whitespace-nowrap font-semibold">{{ rupees($payment->amount) }}</span></a>
                    @empty
                        <p class="text-sm text-gray-600">None found.</p>
                    @endforelse
                </section>
            @endif
        </div>

        <div class="min-w-0 space-y-5">
            @if(! $sorting)
                <section class="panel space-y-3">
                    <h2 class="panel-title">{{ $entry->isMovable() || $entry->state !== 'To sort' ? $entry->state : 'Kept to look up' }}</h2>
                    @if($entry->bills->isNotEmpty())
                        <table class="sheet"><tbody>@foreach($entry->bills as $bill)<tr><td><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></td><td>{{ $bill->kind }}{{ $bill->category && $bill->category !== $bill->kind ? ', '.$bill->category : '' }}</td><td>{{ $bill->place }}</td><td class="sheet-num">{{ rupees($bill->amount) }}</td></tr>@endforeach</tbody></table>
                    @endif
                    @if($entry->paidEntry)<p class="text-sm text-gray-700">It paid <a href="{{ route('accounts.odoo.show', $entry->paidEntry) }}" class="font-semibold text-accent hover:underline">{{ $entry->paidEntry->title }}</a>, so it is not a cost of its own.</p>@endif
                    @if($entry->note)<p class="text-sm text-gray-700">{{ $entry->note }}.</p>@endif
                    @if($entry->sorter)<p class="text-xs text-gray-600">{{ $entry->sorter->name }}, {{ $entry->sorted_at->format('d M Y, h:i A') }}</p>@endif
                    @if($manage && $entry->state !== 'To sort')
                        <form method="POST" action="{{ route('accounts.odoo.sort') }}">@csrf @method('PATCH')<input type="hidden" name="entries[]" value="{{ $entry->id }}"><button name="action" value="undo" class="btn btn-secondary w-full max-sm:min-h-11">{{ $entry->state === 'Moved' ? 'Undo the move' : 'Put it back in the list' }}</button></form>
                    @endif
                </section>
            @elseif($manage)
                @unless($repeat)
                    <form method="POST" action="{{ route('accounts.odoo.move', $entry) }}" class="panel space-y-4" x-data="{ cost: @js($cost), parts: @js(array_values($parts)) }">
                        @csrf
                        <h2 class="panel-title">Move into the ERP</h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="block text-sm font-semibold text-brand">What kind of cost<select name="cost" required x-model="cost" class="{{ $field }}"><option value="">Choose</option>@foreach($costs as $key => $label)<option value="{{ $key }}" @selected($cost === $key)>{{ $label }}</option>@endforeach</select></label>
                            <label class="block text-sm font-semibold text-brand">Who was paid<select name="payee" class="{{ $field }}">@include('accounts.odoo._payee', ['several' => false, 'chosen' => old('payee', $payee)])</select></label>
                            <label class="block text-sm font-semibold text-brand" x-show="cost === 'other' || cost === 'contractor'" x-cloak>What for<input name="category" list="categories" maxlength="100" value="{{ old('category', $category) }}" class="{{ $field }}"></label>
                            <label class="block text-sm font-semibold text-brand">Date of the cost<input type="date" name="date" required value="{{ old('date', $entry->cost_date->format('Y-m-d')) }}" class="{{ $field }}"></label>
                            <label class="block text-sm font-semibold text-brand">Still to be paid ₹<input type="number" name="left" required step="0.01" min="0" max="{{ max(0, (float) $entry->amount) }}" value="{{ old('left', $entry->left) }}" class="{{ $field }}"></label>
                        </div>
                        @if($entry->left === null)<p class="text-sm text-amber-900">Odoo says this was paid in part. The sheets do not say how much is left, so enter it.</p>@endif
                        <fieldset>
                            <legend class="text-sm font-semibold text-brand">Project</legend>
                            <template x-for="(part, index) in parts" :key="index">
                                <div class="mt-1 flex items-center gap-2">
                                    <select :name="`parts[${index}][project_id]`" x-model="part.project_id" required aria-label="Project" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm"><option value="">Choose</option><option value="0">Head Office</option>@foreach($projects as $id => $name)<option value="{{ $id }}" :selected="part.project_id == {{ $id }}">{{ $name }}</option>@endforeach</select>
                                    <input type="number" :name="`parts[${index}][amount]`" x-model="part.amount" step="0.01" required aria-label="Amount" class="w-32 rounded-lg border-blue-300 text-sm">
                                    <button type="button" x-show="parts.length > 1" @click="parts.splice(index, 1)" class="btn btn-secondary" aria-label="Take this project off">×</button>
                                </div>
                            </template>
                            <button type="button" x-show="parts.length < 10" @click="parts.push({ project_id: '', amount: Math.round(({{ (float) $entry->amount }} - parts.reduce((sum, part) => sum + Number(part.amount), 0)) * 100) / 100 })" class="mt-2 text-sm font-semibold text-accent hover:underline">Split over another project</button>
                        </fieldset>
                        <button class="btn btn-primary w-full min-h-11">Move into the ERP</button>
                        <p class="text-xs text-gray-600">What was paid in Odoo stays paid. Only what is still to be paid comes into Bills to Pay and goes to the CEO as usual.</p>
                    </form>
                @endunless
                <form method="POST" action="{{ route('accounts.odoo.sort') }}" class="panel space-y-3">
                    @csrf @method('PATCH')
                    <input type="hidden" name="entries[]" value="{{ $entry->id }}">
                    <h2 class="panel-title">Or leave it out</h2>
                    <label class="block text-sm font-semibold text-brand">Note<input name="note" maxlength="500" class="{{ $field }}"></label>
                    <div class="flex flex-wrap gap-2">
                        @if($entry->kind !== 'bill')<button name="action" value="paid_a_bill" class="btn btn-secondary max-sm:min-h-11">It paid a bill in the list</button>@endif
                        <button name="action" value="not_needed" class="btn btn-secondary max-sm:min-h-11">Not needed</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
<datalist id="categories">@foreach($categories as $category)<option value="{{ $category }}">@endforeach</datalist>
@endsection
