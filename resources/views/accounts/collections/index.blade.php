@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $due = $all->sum('due');
    $late = $all->sum('late_amount');
    $own = $all->where('own', '>', 0)->sum('own');
    $unsure = $seesCost && $all->contains(fn ($row) => $row['contract']->paid_out_before === null);
    $setUp = $user->hasPermission('client_control.payments.manage') && $user->hasPermission('client_control.payments.view');
    $days = fn ($count) => $count.($count === 1 ? ' day' : ' days');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div><h1>Client Collections</h1><p class="mt-1 text-sm text-blue-100">What each client has to pay, for the stages that are complete.</p></div>
        <a href="{{ route('accounts.collections.export') }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-2 gap-3 {{ $seesCost ? 'lg:grid-cols-4' : 'lg:grid-cols-3' }}">
        @foreach(['Due from clients now' => $due, 'Of it late' => $late, 'Received so far' => $all->sum('received')] + ($seesCost ? ['Our money in projects'.($unsure ? ' *' : '') => $own] : []) as $name => $amount)
            <div class="panel !p-4"><p class="text-xs font-semibold text-gray-600">{{ $name }}</p><p class="mt-1 font-bold sm:text-lg {{ $name === 'Of it late' && $amount > 0 ? 'text-red-700' : 'text-brand' }}">{{ rupees($amount) }}</p></div>
        @endforeach
    </div>

    <section class="panel">
        <div class="mb-4 flex flex-wrap gap-2 text-sm">
            @foreach(['' => 'All projects', 'due' => 'Payment due', 'late' => 'Late'] as $value => $label)
                @php $chosen = (string) request('show') === $value; @endphp
                <a href="{{ route('accounts.collections.index', array_filter(['show' => $value])) }}" @if($chosen) aria-current="true" @endif class="rounded-full border px-3 py-1.5 font-medium {{ $chosen ? 'border-brand bg-brand text-white' : 'border-blue-300 bg-white text-brand hover:bg-brand-soft' }}">{{ $label }}</a>
            @endforeach
        </div>

        @if($rows->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">{{ request('show') ? 'No client has to pay here.' : 'No client agreement is entered yet.' }}</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($rows as $row)
                    <a href="{{ route('accounts.collections.show', $row['project']) }}" class="block rounded-lg border border-blue-200 p-3 text-xs text-gray-600">
                        <span class="flex items-start justify-between gap-3 text-sm font-semibold text-brand"><span class="min-w-0">{{ $row['project']->project_name }}</span><span class="whitespace-nowrap">{{ $row['due'] > 0 ? rupees($row['due']).' due' : 'Nothing due' }}</span></span>
                        @if($row['late'])<span class="mt-1 block font-semibold text-red-700">{{ $days($row['late']) }} late</span>@endif
                        <span class="mt-1 block">Received {{ rupees($row['received']) }} of {{ rupees($row['total']) }}</span>
                        @if($seesCost)<span class="mt-1 block">{{ $row['own'] > 0 ? 'Our money in it '.rupees($row['own']) : 'Client’s money in hand '.rupees(-$row['own']) }}{{ $row['contract']->paid_out_before === null ? ' *' : '' }}</span>@endif
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Project</th><th>Client</th><th class="sheet-num">Agreed</th><th class="sheet-num">Received</th><th class="sheet-num">Due now</th><th>Late</th>@if($seesCost)<th class="sheet-num">Paid out</th><th class="sheet-num">Our money in it</th>@endif</tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td><a href="{{ route('accounts.collections.show', $row['project']) }}" class="font-semibold text-accent hover:underline">{{ $row['project']->project_name }}</a></td>
                                <td>{{ $row['project']->client_name ?: '-' }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($row['total']) }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($row['received']) }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ $row['due'] > 0 ? rupees($row['due']) : '-' }}</td>
                                <td class="whitespace-nowrap {{ $row['late'] ? 'font-semibold text-red-700' : '' }}">{{ $row['late'] ? $days($row['late']) : '-' }}</td>
                                @if($seesCost)
                                    <td class="sheet-num whitespace-nowrap">{{ rupees($row['paid_out']) }}{{ $row['contract']->paid_out_before === null ? ' *' : '' }}</td>
                                    <td class="sheet-num whitespace-nowrap font-semibold {{ $row['own'] > 0 ? 'text-red-700' : '' }}">{{ $row['own'] > 0 ? rupees($row['own']) : '-' }}</td>
                                @endif
                            </tr>
                        @endforeach
                        <tr class="font-semibold"><td>Total</td><td></td><td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum('total')) }}</td><td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum('received')) }}</td><td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum('due')) }}</td><td></td>@if($seesCost)<td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum('paid_out')) }}</td><td class="sheet-num whitespace-nowrap">{{ rupees($rows->where('own', '>', 0)->sum('own')) }}</td>@endif</tr>
                    </tbody>
                </table>
            </div>
            @if($unsure)<p class="mt-3 text-xs text-gray-600">* Money paid out before {{ date('d M Y', strtotime(config('accounts.starts_on'))) }} is not entered yet, so our own money may be higher than shown. Open the project to enter it.</p>@endif
        @endif
    </section>

    @if($without->isNotEmpty())
        <section class="panel">
            <h2 class="panel-title">No client agreement yet<p>The agreed amount and the payment stages are entered in Client Control, Payments & Milestones.</p></h2>
            <ul class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach($without as $project)
                    <li>@if($setUp)<a href="{{ route('client-control.admin.payments.show', $project->id) }}" class="font-semibold text-accent hover:underline">{{ $project->project_name }}</a>@else{{ $project->project_name }}@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
