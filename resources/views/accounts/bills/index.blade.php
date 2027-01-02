@extends('layouts.app')

@section('content')
@php $manage = auth()->user()->hasPermission('accounts.manage'); @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Bills to Pay</h1>
            <p class="mt-1 text-sm text-blue-100">Vendor bills come here by themselves when a delivery's bill is verified.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($manage)<a href="{{ route('accounts.bills.create') }}" class="btn btn-primary max-sm:min-h-11">Add a bill</a>@endif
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
        <nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto pb-1" aria-label="Bills">
            @foreach($tabs as $key => $label)
                <a href="{{ route('accounts.bills.index', ['tab' => $key] + request()->except('tab', 'page')) }}" @if($tab === $key) aria-current="page" @endif
                   class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-brand text-white' : 'text-brand hover:bg-brand-soft' }}">
                    {{ $label }}@if($key === 'check' && $toCheck) <span class="ml-1 rounded-full bg-gold px-1.5 text-xs text-brand">{{ $toCheck }}</span>@endif
                </a>
            @endforeach
        </nav>

        <form method="GET" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto]">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, bill number or what it was for" aria-label="Search" class="rounded-lg border-blue-300 text-sm">
            <select name="kind" aria-label="Type" class="rounded-lg border-blue-300 text-sm">
                <option value="">All types</option>
                @foreach(\App\Models\AccountBill::KINDS as $kind)<option @selected(request('kind') === $kind)>{{ $kind }}</option>@endforeach
            </select>
            <select name="project_id" aria-label="Project" class="rounded-lg border-blue-300 text-sm">
                <option value="">All projects</option>
                <option value="none" @selected(request('project_id') === 'none')>Head Office</option>
                @foreach($projects as $project)<option value="{{ $project->id }}" @selected(request('project_id') == $project->id)>{{ $project->project_name }}</option>@endforeach
            </select>
            <button class="btn btn-secondary">Search</button>
        </form>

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
                        <span class="mt-1 block text-xs text-gray-600">{{ collect([$bill->bill_number ?: $bill->category, $bill->place])->filter()->implode(' · ') }}</span>
                        <span class="mt-2 flex items-center justify-between gap-2 text-xs text-gray-600">@include('accounts._state', ['state' => $bill->state]) <span>Due {{ $bill->due_date->format('d M Y') }}</span></span>
                    </a>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Number</th><th>To</th><th>For</th><th>Project</th><th>Bill date</th><th>Due</th><th class="sheet-num">Amount</th><th class="sheet-num">Left to pay</th><th>Status</th>@if($manage)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            <tr>
                                <td class="whitespace-nowrap"><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></td>
                                <td>{{ $bill->payee_name }}</td>
                                <td>{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->category])->filter()->implode(' · ') ?: $bill->kind }}</td>
                                <td>{{ $bill->place }}</td>
                                <td class="whitespace-nowrap">{{ $bill->bill_date->format('d M Y') }}</td>
                                <td class="whitespace-nowrap">{{ $bill->due_date->format('d M Y') }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($bill->status === 'Cancelled' ? 0 : $bill->balance) }}@if($bill->status === 'Open' && $bill->held_amount > 0)<div class="text-xs font-normal text-gray-600">{{ rupees($bill->held_amount) }} held back</div>@elseif($bill->payable_now > 0 && $bill->payable_now < $bill->balance)<div class="text-xs font-normal text-gray-600">{{ rupees($bill->payable_now) }} approved</div>@endif</td>
                                <td>@include('accounts._state', ['state' => $bill->state])@if($bill->urgent_at) <span class="text-xs font-semibold text-red-700">Urgent</span>@endif</td>
                                @if($manage)
                                    <td class="whitespace-nowrap">
                                        @if($bill->canBePaid() || ($bill->saidPaid() && $bill->to_release > 0))<a href="{{ route('accounts.payments.create', ['bill' => $bill->id] + ($bill->canBePaid() ? [] : ['paid' => 1])) }}" class="font-semibold text-accent hover:underline">{{ $bill->saidPaid() ? 'Enter payment' : 'Pay' }}</a>@endif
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
