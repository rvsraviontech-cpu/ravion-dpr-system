@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div><h1>My Expenses</h1><p class="mt-1 text-sm text-blue-100">{{ rupees($owed) }} still to be paid back to you.</p></div>
        <a href="{{ route('accounts.expenses.create') }}" class="btn btn-primary max-sm:min-h-11">Add an expense</a>
    </div>

    @include('accounts._messages')

    @forelse($expenses as $expense)
        @php $state = match(true) { $expense->status === 'To check' => 'To check', in_array($expense->state, ['Overdue', 'To pay'], true) => 'To be paid', default => $expense->state }; @endphp
        <section class="panel">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="font-bold text-brand">{{ $expense->category }}</h2>
                    <p class="text-sm text-gray-700">{{ $expense->description }}</p>
                    <p class="mt-1 text-xs text-gray-600">{{ $expense->bill_date->format('d M Y') }} · {{ $expense->place }} · {{ $expense->number }}</p>
                </div>
                <div class="shrink-0 text-right"><div class="whitespace-nowrap text-lg font-bold text-brand">{{ rupees($expense->amount) }}</div>@include('accounts._state', ['state' => $state])</div>
            </div>
            @if($expense->reason && in_array($expense->status, ['Sent back', 'Cancelled'], true))<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Accountant: {{ $expense->reason }}</p>@endif
            @foreach($expense->lines->filter(fn ($line) => $line->payment->status === 'Paid') as $line)
                <p class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ rupees($line->amount) }} paid on {{ $line->payment->paid_on->format('d M Y') }} by {{ $line->payment->method }}{{ $line->payment->reference ? ', reference '.$line->payment->reference : '' }}.
                    @foreach($line->payment->files as $file)<a href="{{ route('accounts.files.show', $file) }}" target="_blank" class="font-semibold underline">Proof</a>@endforeach</p>
            @endforeach
            @if($expense->files->isNotEmpty())<div class="mt-3">@include('accounts._files', ['files' => $expense->files])</div>@endif
            @if(in_array($expense->status, ['To check', 'Sent back'], true))<a href="{{ route('accounts.expenses.edit', $expense) }}" class="btn btn-secondary mt-3 max-sm:min-h-11 max-sm:w-full">{{ $expense->status === 'Sent back' ? 'Correct and send again' : 'Edit' }}</a>@endif
        </section>
    @empty
        <p class="panel py-10 text-center text-sm text-brand">No expenses yet. When you pay for something on site with your own money, add it here with a photo of the bill.</p>
    @endforelse

    {{ $expenses->links() }}
</div>
@endsection
