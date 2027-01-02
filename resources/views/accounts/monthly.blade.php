@extends('layouts.app')

@section('content')
@php
    $key = $month->format('Y-m');
    $last = $month->subMonth()->format('M Y');
    $opened = old('rows') !== null || old('employees') !== null ? old('topic') : $open;
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Monthly Expenses</h1>
            <p class="mt-1 text-sm text-blue-100">{{ rupees($total['amount']) }} of bills dated in {{ $month->format('F Y') }}, paid or not.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2 max-sm:w-full">
            <a href="{{ route('accounts.monthly.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month before">&lsaquo;</a>
            <input type="month" name="month" value="{{ $key }}" aria-label="Month" onchange="this.form.submit()" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm text-gray-900 max-sm:min-h-11">
            <a href="{{ route('accounts.monthly.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month after">&rsaquo;</a>
        </form>
        </div>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach(['All monthly bills' => $total['amount'], 'Paid' => $total['paid'], 'Waiting for approval' => $total['waiting'], $last => $total['before']] as $label => $amount)
            <div class="panel"><span class="block text-xs font-semibold text-gray-600">{{ $label }}</span><span class="mt-1 block text-lg font-bold text-brand sm:text-xl">{{ rupees($amount) }}</span></div>
        @endforeach
    </div>

    @include('accounts._instructions')

    <section class="panel">
        <h2 class="panel-title">Bills by type<p>{{ $canAdd ? 'Open a type to see its bills and add more.' : 'Open a type to see its bills.' }}</p></h2>
        <div class="overflow-hidden rounded-lg border border-blue-200">
            <div class="hidden grid-cols-[minmax(0,1.6fr)_4rem_repeat(4,minmax(0,1fr))] gap-3 bg-brand px-3 py-2 text-xs font-semibold text-white sm:grid">
                <span class="pl-6">Bill type</span><span class="text-right">Bills</span><span class="text-right">Amount</span><span class="text-right">Paid</span><span class="text-right">Waiting for CEO</span><span class="text-right">{{ $last }}</span>
            </div>
            @foreach($rows as $row)
                @include('accounts.monthly._type', ['startOpen' => $opened === $row['topic']])
            @endforeach
            <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 bg-brand-soft px-3 py-2.5 text-sm font-bold text-brand sm:grid-cols-[minmax(0,1.6fr)_4rem_repeat(4,minmax(0,1fr))]">
                <span class="pl-6">Total</span><span class="text-right max-sm:hidden">{{ $total['count'] }}</span>
                @foreach(['amount', 'paid', 'waiting', 'before'] as $column)<span class="whitespace-nowrap text-right {{ $column === 'amount' ? '' : 'max-sm:hidden' }}">{{ rupees($total[$column]) }}</span>@endforeach
            </div>
        </div>

        @if(auth()->user()->hasPermission('accounts.manage'))
            <form method="POST" action="{{ route('accounts.monthly.add-type') }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="month" value="{{ $key }}">
                <input type="text" name="new_type" required maxlength="60" value="{{ old('new_type') }}" placeholder="New expense type, such as Water Bill" aria-label="New expense type" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm sm:max-w-xs">
                <button class="btn btn-secondary max-sm:min-h-11">+ Add type</button>
            </form>
        @endif
    </section>

    @if(auth()->user()->hasPermission('accounts.approve'))
        <form method="POST" action="{{ route('accounts.monthly.store') }}" class="panel space-y-3">
            @csrf
            <input type="hidden" name="month" value="{{ $key }}">
            <h2 class="panel-title !mt-0">Write an instruction for Accounts</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-[14rem_minmax(0,1fr)_auto] sm:items-end">
                <label class="block text-sm font-semibold text-brand">About
                    <select name="topic" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900">
                        <option value="">All monthly bills</option>
                        @foreach($rows as $row)<option @selected(old('topic', $open) === $row['topic'])>{{ $row['topic'] }}</option>@endforeach
                    </select></label>
                <label class="block text-sm font-semibold text-brand">Instruction
                    <input type="text" name="text" required maxlength="1000" value="{{ old('text') }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
                <button class="btn btn-primary max-sm:min-h-11">Send</button>
            </div>
        </form>
    @endif
</div>
@endsection
