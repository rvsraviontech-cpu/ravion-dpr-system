@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero">
        <h1>Who We Owe</h1>
        <p class="mt-1 text-sm text-blue-100">{{ rupees($payees->sum('owed')) }} to {{ $payees->count() }} {{ $payees->count() === 1 ? 'person or company' : 'people and companies' }}.</p>
    </div>

    <section class="panel">
        @if($payees->isEmpty())
            <p class="py-6 text-center text-sm text-brand">Nothing is owed.</p>
        @else
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Name</th><th class="max-sm:hidden">Type</th><th class="sheet-num">Bills</th><th class="max-sm:hidden">Oldest due</th><th class="sheet-num">Overdue</th><th class="sheet-num">Held back</th><th class="sheet-num">Owed</th></tr></thead>
                    <tbody>
                        @foreach($payees as $payee)
                            <tr>
                                <td><a href="{{ route('accounts.bills.index', ['tab' => 'pay', 'search' => $payee['name']]) }}" class="font-semibold text-accent hover:underline">{{ $payee['name'] }}</a></td>
                                <td class="max-sm:hidden">{{ $payee['kind'] }}</td>
                                <td class="sheet-num">{{ $payee['bills'] }}</td>
                                <td class="whitespace-nowrap max-sm:hidden">{{ $payee['oldest']->format('d M Y') }}</td>
                                <td class="sheet-num whitespace-nowrap {{ $payee['overdue'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $payee['overdue'] > 0 ? rupees($payee['overdue']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ $payee['held'] > 0 ? rupees($payee['held']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($payee['owed']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if($advances->isNotEmpty())
        <section class="panel">
            <h2 class="panel-title">Advances with contractors<p>Paid before the work, not yet taken off a bill.</p></h2>
            <table class="sheet max-w-xl">
                <thead><tr><th>Contractor</th><th class="sheet-num">Advance left</th></tr></thead>
                <tbody>@foreach($advances as $advance)<tr><td>{{ $advance['name'] }}</td><td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($advance['left']) }}</td></tr>@endforeach</tbody>
            </table>
        </section>
    @endif
</div>
@endsection
