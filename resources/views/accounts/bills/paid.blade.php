@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1>Bills Paid</h1>
            <p class="mt-1 text-sm text-blue-100">{{ $tab === 'paid' ? rupees($total).' in this list, all paid in full. The last paid is first.' : 'Entries that were cancelled, with the reason on each.' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('accounts.bills.index') }}" class="btn btn-primary max-sm:min-h-11">Bills to Pay</a>
            <a href="{{ route('accounts.bills.export', ['tab' => $tab] + request()->query()) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
        </div>
    </div>

    @include('accounts._messages')

    <section class="panel">
        @include('accounts.bills._search', ['page' => 'accounts.bills.paid'])

        @if($bills->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">Nothing here.</p>
        @else
            @php
                $change = \App\Support\TestingMode::on() && auth()->user()->hasPermission('accounts.manage');
                $payments = $bills->mapWithKeys(fn ($bill) => [$bill->id => $bill->lines->pluck('payment')->where('status', 'Paid')->sortBy(['paid_on', 'id'])->values()]);
                $how = fn ($bill) => $payments[$bill->id]->map(fn ($payment) => collect([$payment->method, $payment->reference])->filter()->implode(' '))->unique()->implode(', ') ?: ($bill->odoo_entry_id ? 'Paid in Odoo' : '-');
                $on = fn ($bill) => $payments[$bill->id]->last()?->paid_on->format('d M Y') ?? '-';
            @endphp
            <div class="space-y-2 sm:hidden">
                @foreach($bills as $bill)
                    <a href="{{ route('accounts.bills.show', $bill) }}" class="block rounded-lg border border-blue-200 p-3">
                        <span class="flex items-start justify-between gap-3"><span class="min-w-0 font-semibold text-brand">{{ $bill->payee_name }}</span> <span class="whitespace-nowrap font-bold text-brand">{{ rupees($bill->amount) }}</span></span>
                        <span class="mt-1 block text-xs text-gray-600">{{ collect([$bill->bill_number ?: $bill->category, $bill->moved_from, $bill->place])->filter()->implode(' · ') }}</span>
                        <span class="mt-2 block text-xs text-gray-600">@if($tab === 'paid')Paid {{ $on($bill) }}, {{ $how($bill) }}@else{{ $bill->reason }}@endif</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Number</th><th>To</th><th>For</th><th>Project</th><th>Bill date</th>@if($tab === 'paid')<th>Paid on</th><th>How</th><th>Proof</th>@else<th>Why cancelled</th>@endif<th class="sheet-num">Amount</th>@if($change)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></td>
                                <td>{{ $bill->payee_name }}</td>
                                <td>{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->category, $bill->moved_from])->filter()->implode(' · ') ?: $bill->kind }}</td>
                                <td>{{ $bill->place }}</td>
                                <td class="whitespace-nowrap">{{ $bill->bill_date->format('d M Y') }}</td>
                                @if($tab === 'paid')
                                    <td class="whitespace-nowrap">{{ $on($bill) }}@if($payments[$bill->id]->count() > 1)<div class="text-xs text-gray-600">in {{ $payments[$bill->id]->count() }} parts</div>@endif</td>
                                    <td>{{ $how($bill) }}</td>
                                    <td>{{ $payments[$bill->id]->contains(fn ($payment) => $payment->files->isNotEmpty()) ? 'Yes' : '-' }}</td>
                                @else
                                    <td>{{ $bill->reason }}</td>
                                @endif
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($bill->amount) }}</td>
                                @if($change)<td class="whitespace-nowrap">@include('accounts._change')</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bills->links() }}</div>
        @endif
    </section>
</div>
@endsection
