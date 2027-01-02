@extends('layouts.app')

@section('content')
@php
    $key = $month->format('Y-m');
    $last = $month->subMonth()->format('M Y');
    $url = fn (array $row) => route('accounts.monthly.index', ['month' => $key, 'topic' => $row['topic']]).'#bills';
    $numbers = fn (array $row) => collect(['paid' => rupees($row['paid']).' paid', 'waiting' => $row['waiting'] > 0 ? rupees($row['waiting']).' waiting for approval' : null, 'before' => $last.' '.rupees($row['before'])])->filter()->implode(' · ');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Monthly Expenses</h1>
            <p class="mt-1 text-sm text-blue-100">{{ rupees($total['amount']) }} of bills dated in {{ $month->format('F Y') }}, paid or not.</p>
        </div>
        <form method="GET" class="flex items-center gap-2">
            <a href="{{ route('accounts.monthly.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month before">&lsaquo;</a>
            <input type="month" name="month" value="{{ $key }}" aria-label="Month" onchange="this.form.submit()" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm text-gray-900 max-sm:min-h-11">
            <a href="{{ route('accounts.monthly.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month after">&rsaquo;</a>
        </form>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach(['All expenses' => $total['amount'], 'Paid' => $total['paid'], 'Waiting for approval' => $total['waiting'], $last => $total['before']] as $label => $amount)
            <div class="panel"><span class="block text-xs font-semibold text-gray-600">{{ $label }}</span><span class="mt-1 block text-lg font-bold text-brand sm:text-xl">{{ rupees($amount) }}</span></div>
        @endforeach
    </div>

    @include('accounts._instructions')

    <section class="panel">
        @if($rows->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No expenses in {{ $month->format('F Y') }}.</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($rows as $row)
                    <a href="{{ $url($row) }}" class="block rounded-lg border p-3 text-sm {{ $open === $row ? 'border-accent bg-brand-soft' : 'border-blue-200' }}">
                        <span class="flex items-start justify-between gap-3 font-semibold text-brand"><span class="min-w-0">{{ $row['topic'] }} ({{ $row['count'] }})</span><span class="whitespace-nowrap">{{ rupees($row['amount']) }}</span></span>
                        <span class="mt-1 block text-xs text-gray-600">{{ $numbers($row) }}</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Expense</th><th class="sheet-num">Bills</th><th class="sheet-num">Amount</th><th class="sheet-num">Paid</th><th class="sheet-num">Waiting for approval</th><th class="sheet-num">{{ $last }}</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr @class(['font-semibold' => $open === $row])>
                                <td><a href="{{ $url($row) }}" class="font-semibold text-accent hover:underline">{{ $row['topic'] }}</a></td>
                                <td class="sheet-num">{{ $row['count'] ?: '-' }}</td>
                                @foreach(['amount', 'paid', 'waiting', 'before'] as $column)<td class="sheet-num whitespace-nowrap">{{ $row[$column] > 0 ? rupees($row[$column]) : '-' }}</td>@endforeach
                            </tr>
                        @endforeach
                        <tr class="font-semibold"><td>Total</td><td class="sheet-num">{{ $total['count'] }}</td>@foreach(['amount', 'paid', 'waiting', 'before'] as $column)<td class="sheet-num whitespace-nowrap">{{ rupees($total[$column]) }}</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
        @endif
        @if($advances->isNotEmpty())<p class="mt-3 text-sm text-gray-700">Advances to contractors, not counted above: {{ rupees($advances->sum('amount')) }}. They are taken off the contractors' bills.</p>@endif
    </section>

    @if($open && $open['bills']->isNotEmpty())
        <section id="bills" class="panel scroll-mt-20">
            <h2 class="panel-title">{{ $open['topic'] }}, {{ $month->format('F Y') }}</h2>
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Date</th><th>To</th><th class="max-sm:hidden">Details</th><th class="max-sm:hidden">Project</th><th class="sheet-num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($open['bills'] as $bill)
                            <tr>
                                <td class="sm:whitespace-nowrap">{{ $bill->bill_date->format('d M Y') }}</td>
                                <td><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->payee_name }}</a></td>
                                <td class="max-sm:hidden">{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->description])->filter()->implode(' · ') ?: '-' }}</td>
                                <td class="max-sm:hidden">{{ $bill->place }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}</td>
                                <td>@include('accounts._state', ['state' => $bill->state])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if(auth()->user()->hasPermission('accounts.approve'))
        <form method="POST" action="{{ route('accounts.monthly.store') }}" class="panel space-y-3">
            @csrf
            <input type="hidden" name="month" value="{{ $key }}">
            <h2 class="panel-title !mt-0">Write an instruction for Accounts</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-[14rem_minmax(0,1fr)_auto] sm:items-end">
                <label class="block text-sm font-semibold text-brand">About
                    <select name="topic" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900">
                        <option value="">All expenses</option>
                        @foreach($rows as $row)<option @selected(old('topic', $open['topic'] ?? '') === $row['topic'])>{{ $row['topic'] }}</option>@endforeach
                    </select></label>
                <label class="block text-sm font-semibold text-brand">Instruction
                    <input type="text" name="text" required maxlength="1000" value="{{ old('text') }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
                <button class="btn btn-primary max-sm:min-h-11">Send</button>
            </div>
        </form>
    @endif
</div>
@endsection
