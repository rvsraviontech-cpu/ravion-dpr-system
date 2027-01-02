@extends('layouts.app')

@section('content')
@php $change = \App\Support\TestingMode::on() && auth()->user()->hasPermission('accounts.manage'); @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div><h1>Payments</h1><p class="mt-1 text-sm text-blue-100">{{ rupees($total) }} paid in this list. To record a payment, open the bill.</p></div>
        <a href="{{ route('accounts.payments.export', request()->query()) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <form method="GET" class="mb-4 grid grid-cols-2 gap-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_minmax(0,1.1fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, reference or bill number" aria-label="Search" class="rounded-lg border-blue-300 text-sm max-lg:col-span-2">
            <select name="account" aria-label="Paid from" class="rounded-lg border-blue-300 text-sm">
                <option value="">All accounts</option>
                @foreach($accounts as $account)<option value="{{ $account->id }}" @selected(request('account') == $account->id)>{{ $account->name }}</option>@endforeach
            </select>
            <select name="proof" aria-label="Proof" class="rounded-lg border-blue-300 text-sm"><option value="">Any proof</option><option value="missing" @selected(request('proof') === 'missing')>Proof missing</option></select>
            <input type="date" name="from" value="{{ request('from') }}" aria-label="From date" class="rounded-lg border-blue-300 text-sm">
            <input type="date" name="to" value="{{ request('to') }}" aria-label="To date" class="rounded-lg border-blue-300 text-sm">
            <button class="btn btn-secondary max-lg:col-span-2">Search</button>
        </form>

        @if($payments->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No payments here.</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($payments as $payment)
                    <a href="{{ route('accounts.payments.show', $payment) }}" class="block rounded-lg border border-blue-200 p-3 text-xs text-gray-600">
                        <span class="flex items-start justify-between gap-3 text-sm"><span class="min-w-0 font-semibold text-brand">{{ $payment->payee_name }}</span> <span class="whitespace-nowrap font-bold text-brand {{ $payment->status === 'Cancelled' ? 'line-through' : '' }}">{{ rupees($payment->amount) }}</span></span>
                        <span class="mt-1 block">{{ $payment->paid_on->format('d M Y') }} · {{ collect([$payment->method, $payment->account?->name])->filter()->implode(', ') }}</span>
                        <span class="mt-1 block">{{ $payment->status === 'Cancelled' ? 'Cancelled' : ($payment->files->isEmpty() && in_array($payment->method, ['UPI', 'Bank transfer']) ? 'Proof missing' : $payment->reference) }}</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Number</th><th>Date</th><th>To</th><th>Bills</th><th>Paid from</th><th>How</th><th>Reference</th><th>Proof</th><th class="sheet-num">Amount</th>@if($change)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($payments as $payment)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('accounts.payments.show', $payment) }}" class="font-semibold text-accent hover:underline">{{ $payment->number }}</a></td>
                                <td class="whitespace-nowrap">{{ $payment->paid_on->format('d M Y') }}</td>
                                <td>{{ $payment->payee_name }}</td>
                                <td>{{ $payment->lines->map(fn ($line) => $line->bill->bill_number ?: $line->bill->number)->implode(', ') }}</td>
                                <td>{{ $payment->account?->name ?? '-' }}</td>
                                <td>{{ $payment->method }}</td>
                                <td>{{ $payment->reference ?: '-' }}</td>
                                <td>@if($payment->files->isNotEmpty()) Yes @elseif($payment->status === 'Paid' && in_array($payment->method, ['UPI', 'Bank transfer'])) <span class="font-semibold text-red-700">Missing</span> @else - @endif</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">@if($payment->status === 'Cancelled') @include('accounts._state', ['state' => 'Cancelled']) @endif <span @class(['line-through text-gray-500' => $payment->status === 'Cancelled'])>{{ rupees($payment->amount) }}</span></td>
                                @if($change)<td class="whitespace-nowrap"><span class="inline-flex items-center gap-1">@if($payment->status === 'Paid')<a href="{{ route('accounts.payments.edit', $payment) }}" class="action-icon" title="Edit" aria-label="Edit {{ $payment->number }}"><x-action-icon name="edit" /></a>@endif <x-testing-delete :url="route('accounts.payments.destroy', $payment)" :ask="'Delete '.$payment->number.', '.rupees($payment->amount).' to '.$payment->payee_name.'? '.($payment->status === 'Paid' ? 'Its bills are open again.' : '')" /></span></td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payments->links() }}</div>
        @endif
    </section>
</div>
@endsection
