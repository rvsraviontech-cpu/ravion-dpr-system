@extends('layouts.app')

@section('content')
@php
    $field = 'w-full rounded-lg border-blue-300 text-right text-sm text-gray-900';
    $days = \App\Http\Controllers\Accounts\VendorReleaseController::DAYS;
    $rows = $vendors->map(fn ($vendor) => ['amount' => '', 'left' => $vendor['left'], 'bills' => $vendor['bills']->map(fn ($bill, $order) => [
        'id' => $bill->id, 'left' => $bill->to_release, 'sort' => ($bill->urgent_at ? '0' : '1').$bill->due_date->format('Y-m-d').str_pad((string) $bill->id, 12, '0', STR_PAD_LEFT), 'amount' => old('amounts.'.$bill->id, ''),
    ])->values()])->values();
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>Release to Vendors</h1>
        <p class="mt-1 text-sm text-blue-100">Decide how much each vendor gets now. Accounts can pay that much and no more, the rest stays owed.</p>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach($totals as $name => $amount)
            <div class="panel !p-4 max-sm:flex max-sm:items-center max-sm:justify-between"><p class="text-xs font-semibold text-gray-600">{{ $name }}</p><p class="font-bold text-brand sm:mt-1 sm:text-lg">{{ rupees($amount) }}</p></div>
        @endforeach
    </div>

    @if($vendors->isEmpty())
        <p class="panel py-10 text-center text-sm text-brand">No vendor bill is waiting for you.</p>
    @else
        <form method="POST" action="{{ route('accounts.releases.store') }}" class="space-y-4"
              x-data="{ vendors: @js($rows), whole: '',
                        round(value) { return Math.round((Number(value) || 0) * 100) / 100 },
                        share(amount, bills) { let rest = this.round(amount); [...bills].sort((a, b) => a.sort < b.sort ? -1 : 1).forEach(bill => { const part = Math.min(rest, bill.left); bill.amount = part > 0 ? part : ''; rest = this.round(rest - part) }) },
                        sum(vendor) { return this.round(vendor.bills.reduce((sum, bill) => sum + this.round(bill.amount), 0)) },
                        count(vendor) { vendor.amount = this.sum(vendor) || '' },
                        shareAll() { this.share(this.whole, this.vendors.flatMap(vendor => vendor.bills)); this.vendors.forEach(vendor => this.count(vendor)) },
                        get total() { return this.round(this.vendors.reduce((sum, vendor) => sum + this.sum(vendor), 0)) },
                        get left() { return this.round(this.vendors.reduce((sum, vendor) => sum + vendor.left, 0)) },
                        get chosen() { return this.vendors.filter(vendor => this.sum(vendor) > 0).length },
                        init() { this.vendors.forEach(vendor => this.count(vendor)) },
                        money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
            @csrf
            <section class="panel">
                <h2 class="panel-title">One amount for all vendors<p>Shared over urgent bills first, then the nearest "Pay by" date. You can change every amount below before you release it.</p></h2>
                <div class="flex flex-wrap items-end gap-2">
                    <label class="min-w-0 flex-1 text-sm font-semibold text-brand sm:max-w-xs">Amount ₹<input type="number" step="0.01" min="0" inputmode="decimal" x-model="whole" @keydown.enter.prevent="shareAll()" class="mt-1 {{ $field }} font-normal"></label>
                    <button type="button" class="btn btn-secondary min-h-11" @click="shareAll()" :disabled="! Number(whole)">Share it out</button>
                </div>
                <p class="mt-2 text-sm font-semibold text-amber-800" x-cloak x-show="Number(whole) > left" x-text="'Only ' + money(left) + ' is waiting.'"></p>
            </section>

            @foreach($vendors as $index => $vendor)
                <section class="panel !p-4">
                    <div class="grid grid-cols-1 items-center gap-3 sm:grid-cols-[minmax(0,1fr)_15rem]">
                        <div>
                            <h3 class="font-bold text-brand">{{ $vendor['name'] }}@if($vendor['urgent']) <span class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-800">Urgent</span>@endif</h3>
                            <p class="text-sm text-gray-700">{{ rupees($vendor['left']) }} waiting{{ $vendor['ready'] > 0 ? ', '.rupees($vendor['ready']).' can be paid already' : '' }}@if($vendor['overdue'] > 0)<span class="font-semibold text-red-700">, {{ rupees($vendor['overdue']) }} overdue</span>@endif</p>
                            <p class="text-sm text-gray-700">{{ $vendor['bills']->count() > 1 ? 'First bill to pay by' : 'Pay by' }} @include('accounts._pay_by', ['bill' => $vendor['bills']->sortBy('due_date')->first()])</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="number" step="0.01" min="0" max="{{ $vendor['left'] }}" inputmode="decimal" placeholder="Release ₹" aria-label="Release for {{ $vendor['name'] }}" x-model="vendors[{{ $index }}].amount" @input="share(vendors[{{ $index }}].amount, vendors[{{ $index }}].bills)" class="{{ $field }} min-h-11">
                            <button type="button" class="btn btn-secondary min-h-11" @click="vendors[{{ $index }}].amount = {{ $vendor['left'] }}; share({{ $vendor['left'] }}, vendors[{{ $index }}].bills)">All</button>
                        </div>
                    </div>
                    <details class="mt-2 text-sm" @if($vendor['urgent']) open @endif>
                        <summary class="cursor-pointer font-semibold text-accent max-sm:py-2">{{ $vendor['bills']->count() === 1 ? '1 bill' : $vendor['bills']->count().' bills, choose the amount for each' }}</summary>
                        <div class="mt-2 divide-y divide-blue-200 rounded-lg border border-blue-200">
                            @foreach($vendor['bills'] as $row => $bill)
                                @php $items = $bill->receipts->flatMap->items; @endphp
                                <div class="grid grid-cols-1 gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
                                    <div class="min-w-0">
                                        <p><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a> {{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->place])->filter()->implode(' · ') }}</p>
                                        <p class="text-gray-700">{{ rupees($bill->to_release) }} waiting{{ $bill->to_release < (float) $bill->amount ? ' of '.rupees($bill->amount) : '' }}, pay by @include('accounts._pay_by')</p>
                                        @if($items->isNotEmpty())<p class="text-xs text-gray-600">{{ $items->take(3)->map(fn ($item) => $item->display_name.' '.formatQuantity($item->accepted_quantity).' '.$item->unit?->unit_code)->implode(', ') }}{{ $items->count() > 3 ? ' and '.($items->count() - 3).' more' : '' }}</p>@endif
                                        @if($bill->urgent_at)<p class="mt-1 font-semibold text-red-800">Urgent: {{ $bill->urgent_reason }}</p>@endif
                                        <div class="mt-1">@include('accounts._files', ['files' => $bill->files, 'photos' => $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice')])</div>
                                    </div>
                                    <div>
                                        <input type="hidden" name="left[{{ $bill->id }}]" value="{{ $bill->to_release }}">
                                        <input type="number" step="0.01" min="0" max="{{ $bill->to_release }}" inputmode="decimal" placeholder="₹" name="amounts[{{ $bill->id }}]" aria-label="Release on {{ $bill->number }}" x-model="vendors[{{ $index }}].bills[{{ $row }}].amount" @input="count(vendors[{{ $index }}])" class="{{ $field }}">
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </details>
                </section>
            @endforeach

            <div class="panel sticky bottom-20 z-10 flex flex-wrap items-center gap-3 !p-4 shadow-lg sm:bottom-4">
                <input type="text" name="note" maxlength="500" value="{{ old('note') }}" placeholder="Note for Accounts, if any" aria-label="Note for Accounts" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm max-sm:basis-full">
                <button class="btn btn-success min-h-11 max-sm:w-full" :disabled="total <= 0" x-text="total > 0 ? 'Release ' + money(total) + (chosen > 1 ? ' to ' + chosen + ' vendors' : '') : 'Release'">Release</button>
            </div>
        </form>
    @endif

    @if($ready->isNotEmpty())
        <section class="panel">
            <h2 class="panel-title">Can be paid now<p>Released by you, or too small to need it.</p></h2>
            <table class="sheet">
                <thead><tr><th>Vendor</th><th class="sheet-num">Amount</th><th></th></tr></thead>
                <tbody>
                    @foreach($ready as $vendor)
                        <tr><td>{{ $vendor['name'] }}</td><td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($vendor['ready']) }}</td>
                            <td>@if($vendor['back']->isNotEmpty())<form method="POST" action="{{ route('accounts.releases.take-back') }}" onsubmit="return confirm('Take back the unpaid money of {{ e(addslashes($vendor['name'])) }}? Accounts can then not pay it.')">@csrf @method('PATCH') @foreach($vendor['back'] as $id)<input type="hidden" name="bills[]" value="{{ $id }}">@endforeach<button class="font-semibold text-red-700 hover:underline max-sm:min-h-11">Take back</button></form>@endif</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <div class="grid grid-cols-1 gap-5 md:grid-cols-[minmax(0,1fr)_18rem]">
        <section class="panel min-w-0">
            <h2 class="panel-title">Last releases</h2>
            @forelse($history as $release)
                <details class="border-b border-blue-100 py-2 text-sm last:border-0">
                    <summary class="flex cursor-pointer justify-between gap-3"><span>{{ $release->created_at->format('d M Y, h:i A') }}, {{ $release->by_call ? 'by phone, noted by '.$release->creator?->name : $release->creator?->name }}{{ $release->amount < 0 ? ', taken back' : '' }}</span><span class="whitespace-nowrap font-semibold text-brand">{{ rupees($release->amount) }}</span></summary>
                    <ul class="mt-2 space-y-1 text-gray-700">@foreach($release->lines as $line)<li class="flex justify-between gap-3"><span>{{ $line->bill->payee_name }}, {{ $line->bill->number }}</span><span class="whitespace-nowrap">{{ rupees($line->amount) }}</span></li>@endforeach</ul>
                    @if($release->note)<p class="mt-1 text-gray-600">{{ $release->note }}</p>@endif
                </details>
            @empty
                <p class="text-sm text-gray-600">None yet.</p>
            @endforelse
        </section>
        <section class="panel self-start">
            <h2 class="panel-title">Usual payment day<p>A reminder only. Vendors can be paid on any day.</p></h2>
            <form method="POST" action="{{ route('accounts.releases.day') }}" class="flex gap-2">
                @csrf @method('PATCH')
                <select name="day" aria-label="Usual payment day" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm"><option value="">No fixed day</option>@foreach($days as $number => $name)<option value="{{ $number }}" @selected($day === $number)>{{ $name }}</option>@endforeach</select>
                <button class="btn btn-secondary">Save</button>
            </form>
            @if($next)<p class="mt-2 text-sm text-gray-700">Next: {{ $next->format('d M Y') }}</p>@endif
        </section>
    </div>
</div>
@endsection
