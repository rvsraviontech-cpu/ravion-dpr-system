@extends('layouts.app')

@section('content')
@php $manage = auth()->user()->hasPermission('accounts.manage'); @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Bills to Pay</h1>
            <p class="mt-1 text-sm text-blue-100">Unpaid and partly paid bills, the nearest "Pay by" date first.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($manage)<a href="{{ route('accounts.bills.create') }}" class="btn btn-primary max-sm:min-h-11">Add a bill</a>@endif
            <a href="{{ route('accounts.bills.paid') }}" class="btn btn-secondary max-sm:min-h-11">Bills Paid</a>
            <a href="{{ route('accounts.bills.export', request()->query()) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
        </div>
    </div>

    @include('accounts._messages')

    @include('accounts._instructions', ['showMonth' => true])

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach($totals as $label => [$amount, $target])
            <a href="{{ route('accounts.bills.index', ['tab' => $target]) }}" class="panel block hover:border-accent">
                <span class="block text-xs font-semibold text-gray-600">{{ $label }}</span>
                <span class="mt-1 block text-lg font-bold sm:text-xl {{ $label === 'Overdue' && $amount > 0 ? 'text-red-700' : 'text-brand' }}">{{ rupees($amount) }}</span>
            </a>
        @endforeach
    </div>

    <section class="panel">
        @include('accounts.bills._search', ['page' => 'accounts.bills.index'])

        @if($bills->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">Nothing here.</p>
        @else
            {{-- Phone --}}
            <div class="space-y-2 sm:hidden">
                @foreach($bills as $bill)
                    <a href="{{ route('accounts.bills.show', $bill) }}" class="block rounded-lg border border-blue-200 p-3">
                        <span class="flex items-start justify-between gap-3">
                            <span class="min-w-0 font-semibold text-brand">{{ $bill->payee_name }}</span>
                            <span class="whitespace-nowrap font-bold text-brand">{{ rupees($bill->due_now > 0 ? $bill->due_now : $bill->amount) }}</span>
                        </span>
                        <span class="mt-1 block text-xs text-gray-600">{{ collect([$bill->bill_number ?: $bill->category, $bill->moved_from, $bill->place])->filter()->implode(' · ') }}</span>
                        @if($bill->status === 'Open' && $bill->paid_amount > 0)<span class="mt-1 block text-xs text-green-800">{{ rupees($bill->paid_amount) }} of {{ rupees($bill->amount) }} paid</span>@endif
                        <span class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600">@include('accounts._state', ['state' => $bill->state]) <span>Pay by @include('accounts._pay_by')</span></span>
                    </a>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Number</th><th>To</th><th>For</th><th>Project</th><th>Bill date</th><th>Pay by</th><th class="sheet-num">Amount</th><th class="sheet-num">Left to pay</th><th>Status</th>@if($manage)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></td>
                                <td>{{ $bill->payee_name }}</td>
                                <td>{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->category, $bill->moved_from])->filter()->implode(' · ') ?: $bill->kind }}</td>
                                <td>{{ $bill->place }}</td>
                                <td class="whitespace-nowrap">{{ $bill->bill_date->format('d M Y') }}</td>
                                <td>@include('accounts._pay_by')</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}@if($bill->status === 'Open' && $bill->paid_amount > 0)<div class="text-xs text-green-800">{{ rupees($bill->paid_amount) }} paid</div>@endif</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($bill->status === 'Cancelled' ? 0 : $bill->balance) }}@if($bill->status === 'Open' && $bill->held_amount > 0)<div class="text-xs font-normal text-gray-600">{{ rupees($bill->held_amount) }} held back</div>@elseif($bill->payable_now > 0 && $bill->payable_now < $bill->balance)<div class="text-xs font-normal text-gray-600">{{ rupees($bill->payable_now) }} approved</div>@endif</td>
                                <td>@include('accounts._state', ['state' => $bill->state])@if($bill->urgent_at) <span class="text-xs font-semibold text-red-700">Urgent</span>@endif</td>
                                @if($manage)
                                    <td class="whitespace-nowrap">
                                        @if($bill->canBePaid() || ($bill->saidPaid() && $bill->to_release > 0))<a href="{{ route('accounts.payments.create', ['bill' => $bill->id] + ($bill->canBePaid() ? [] : ['paid' => 1])) }}" class="font-semibold text-accent hover:underline">{{ $bill->saidPaid() ? 'Enter payment' : 'Pay' }}</a>@endif
                                        @include('accounts._change')
                                    </td>
                                @endif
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
