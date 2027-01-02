@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1>Who We Owe</h1>
            <p class="mt-1 text-sm text-blue-100">{{ rupees($payees->sum('owed')) }} to {{ $payees->count() }} {{ $payees->count() === 1 ? 'person or company' : 'people and companies' }}.{{ $next ? ' Next vendor payment day: '.$next->format('l, d M').'.' : '' }}</p>
        </div>
        @if(auth()->user()->hasPermission('accounts.approve'))<a href="{{ route('accounts.releases.index') }}" class="btn btn-primary max-sm:min-h-11">Release to vendors</a>@endif
    </div>

    @include('accounts._messages')

    <section class="panel">
        @if($payees->isEmpty())
            <p class="py-6 text-center text-sm text-brand">Nothing is owed.</p>
        @else
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Name</th><th class="max-sm:hidden">Type</th><th class="sheet-num max-sm:hidden">Bills</th><th class="max-sm:hidden">Oldest due</th><th class="sheet-num max-sm:hidden">Overdue</th><th class="sheet-num max-sm:hidden">Held back</th><th class="sheet-num">Owed</th><th class="sheet-num">Can be paid now</th></tr></thead>
                    <tbody>
                        @foreach($payees as $payee)
                            <tr>
                                <td><a href="{{ route('accounts.bills.index', ['tab' => 'pay', 'search' => $payee['name']]) }}" class="font-semibold text-accent hover:underline">{{ $payee['name'] }}</a></td>
                                <td class="max-sm:hidden">{{ $payee['kind'] }}</td>
                                <td class="sheet-num max-sm:hidden">{{ $payee['bills'] }}</td>
                                <td class="whitespace-nowrap max-sm:hidden">{{ $payee['oldest']->format('d M Y') }}</td>
                                <td class="sheet-num whitespace-nowrap max-sm:hidden {{ $payee['overdue'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $payee['overdue'] > 0 ? rupees($payee['overdue']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $payee['held'] > 0 ? rupees($payee['held']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($payee['owed']) }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ $payee['ready'] > 0 ? rupees($payee['ready']) : '-' }}@if($payee['pay'] && auth()->user()->hasPermission('accounts.manage'))<a href="{{ route('accounts.payments.create', ['bill' => $payee['pay'], 'all' => 1]) }}" class="ml-2 font-semibold text-accent hover:underline max-sm:ml-0 max-sm:block">Pay</a>@endif</td>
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
