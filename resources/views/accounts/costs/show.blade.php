@extends('layouts.app')

@section('content')
@php $user = auth()->user(); @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $name }}</h1>
            <p class="mt-1 text-sm text-blue-100">Cost {{ rupees($entries->sum('amount')) }}{{ ($row['contract'] ?? 0) > 0 ? ', contract value '.rupees($row['contract']) : '' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('accounts.spending.index', ['project' => $projectId, 'from' => $from, 'to' => $to]) }}" class="btn btn-secondary max-sm:min-h-11">By trade category</a>
            <a href="{{ route('accounts.costs.index', ['from' => $from, 'to' => $to]) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    <section class="panel">@include('accounts.costs._period')</section>

    @if($entries->isEmpty())
        <p class="panel py-8 text-center text-sm text-brand">No costs in these dates.</p>
    @endif
    @foreach(\App\Services\ProjectCostService::GROUPS as $group => $label)
        @php $mine = $entries->where('group', $group); @endphp
        @if($mine->isNotEmpty())
            <details class="panel" open>
                <summary class="flex cursor-pointer items-baseline justify-between gap-3 font-bold text-brand"><span>{{ $label }}</span><span>{{ rupees($mine->sum('amount')) }}</span></summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="sheet">
                        <thead><tr><th>Date</th><th>To</th><th>For</th><th class="sheet-num">Cost</th><th>Bill</th></tr></thead>
                        <tbody>
                            @foreach($mine as $entry)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $entry['date']?->format('d M Y') }}</td>
                                    <td>{{ $entry['name'] }}</td>
                                    <td class="{{ ($entry['unpriced'] ?? false) ? 'font-semibold text-amber-800' : '' }}">{{ $entry['text'] ?: '-' }}</td>
                                    <td class="sheet-num whitespace-nowrap">{{ rupees($entry['amount']) }}</td>
                                    <td class="whitespace-nowrap">@if($entry['bill'])@if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $entry['bill']) }}" class="font-semibold text-accent hover:underline">{{ $entry['bill']->number }}</a>@else{{ $entry['bill']->number }}@endif{{ $entry['bill']->balance > 0 ? ', not fully paid' : '' }}@else-@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    @endforeach
</div>
@endsection
