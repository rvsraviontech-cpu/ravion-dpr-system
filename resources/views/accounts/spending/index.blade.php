@extends('layouts.app')

@section('content')
@php
    $share = fn (float $amount): float => $total > 0 ? round($amount * 100 / $total, 1) : 0;
    $bar = fn (float $amount, float $most): float => $most > 0 ? max(0, min(100, round($amount * 100 / $most, 1))) : 0;
    $mostTrade = (float) $trades->max('amount');
    $mostProject = (float) $projects->max('total');
    $here = fn (?int $id): string => route('accounts.spending.index', ['project' => $id, 'from' => $from, 'to' => $to]);
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $name ? 'Spending on '.$name : 'Spending Report' }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ rupees($total) }} from {{ date('d M Y', strtotime($from)) }} to {{ date('d M Y', strtotime($to)) }}, with GST. Verified bills count, paid or not.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($name)<a href="{{ $here(null) }}" class="btn btn-secondary max-sm:min-h-11">All projects</a>@endif
            <a href="{{ route('accounts.spending.download', ['excel'] + request()->query()) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
            <a href="{{ route('accounts.spending.download', ['pdf'] + request()->query()) }}" class="btn btn-secondary max-sm:min-h-11">PDF</a>
        </div>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <form method="GET" class="grid grid-cols-2 items-end gap-3 lg:grid-cols-4">
            @include('accounts._periods')
            <label class="block text-sm font-semibold text-brand max-sm:col-span-2">Project<select name="project" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"><option value="">All projects</option><option value="0" @selected($project === 0)>Head Office</option>@foreach($options as $id => $option)<option value="{{ $id }}" @selected($project === $id)>{{ $option }}</option>@endforeach</select></label>
            <button class="btn btn-primary max-sm:col-span-2 max-sm:min-h-11">Show</button>
        </form>
        @if($notCounted)
            <p class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">Not in these figures yet:</span> {{ implode(', ', $notCounted) }}.</p>
        @endif
    </section>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach($groups as $group)
            <div class="panel"><span class="block text-xs font-semibold text-gray-600">{{ $group['label'] }}</span><span class="mt-1 block text-base font-bold text-brand sm:text-lg">{{ rupees($group['amount']) }}</span><span class="text-xs text-gray-600">{{ $share($group['amount']) }}%</span></div>
        @endforeach
    </div>

    @if($projects->isNotEmpty())
        <section class="panel">
            <h2 class="panel-title">Project by project <p>Open a project to see its trade categories.</p></h2>
            <div class="divide-y divide-blue-100">
                @foreach($projects as $row)
                    <a href="{{ $here($row['project']?->id ?? 0) }}" class="block rounded px-1 py-2.5 hover:bg-brand-soft">
                        <span class="flex items-baseline justify-between gap-3 text-sm"><span class="min-w-0 font-semibold text-accent">{{ $row['project']?->project_name ?? 'Head Office' }}</span><span class="whitespace-nowrap font-semibold text-brand">{{ rupees($row['total']) }} <span class="inline-block w-12 text-right text-xs font-normal text-gray-600">{{ $share($row['total']) }}%</span></span></span>
                        <span class="mt-1.5 block h-2 rounded-r bg-blue-50" aria-hidden="true"><span class="block h-2 rounded-r bg-accent" style="width: {{ $bar($row['total'], $mostProject) }}%"></span></span>
                        <span class="mt-1 block text-xs text-gray-600">{{ collect(\App\Services\ProjectCostService::GROUPS)->filter(fn ($label, $key) => $row[$key] != 0)->map(fn ($label, $key) => $label.' '.rupees($row[$key]))->implode(' · ') }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="panel">
        <h2 class="panel-title">Materials by trade category <p>{{ $name ?? 'All projects together' }}. Open a trade to see its categories and items.</p></h2>
        @forelse($trades as $trade)
            <details class="group border-b border-blue-100 last:border-0">
                <summary class="cursor-pointer list-none rounded px-1 py-2.5 hover:bg-brand-soft [&::-webkit-details-marker]:hidden">
                    <span class="flex items-baseline justify-between gap-3 text-sm"><span class="min-w-0 font-semibold text-brand"><span class="mr-1 inline-block text-xs text-accent transition-transform group-open:rotate-90" aria-hidden="true">▶</span>{{ $trade['name'] }}</span><span class="whitespace-nowrap font-semibold text-brand">{{ rupees($trade['amount']) }} <span class="inline-block w-12 text-right text-xs font-normal text-gray-600">{{ $share($trade['amount']) }}%</span></span></span>
                    <span class="mt-1.5 block h-2 rounded-r bg-blue-50" aria-hidden="true"><span class="block h-2 rounded-r bg-accent" style="width: {{ $bar($trade['amount'], $mostTrade) }}%"></span></span>
                </summary>
                <div class="overflow-x-auto pb-4 pt-1">
                    <table class="sheet">
                        <thead><tr><th>Item</th><th class="sheet-num">Quantity</th><th class="sheet-num">Amount</th></tr></thead>
                        <tbody>
                            @foreach($trade['sections'] as $section)
                                @if($section['name'])<tr class="sheet-group"><td colspan="2">{{ $section['name'] }}</td><td class="sheet-num">{{ rupees($section['amount']) }}</td></tr>@endif
                                @foreach($section['items'] as $item)
                                    <tr><td>@if($item['item_id'])<a href="{{ route('accounts.prices.show', [$item['item_id'], 'to' => $to]) }}" class="text-accent hover:underline">{{ $item['name'] }}</a>@else{{ $item['name'] }}@endif</td><td class="sheet-num">{{ $item['quantity'] }} {{ $item['unit'] }}</td><td class="sheet-num">{{ rupees($item['amount']) }}</td></tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <p class="rounded-lg bg-brand-soft px-4 py-6 text-center text-sm text-brand">No material bills in these dates.</p>
        @endforelse

        @if($groups['materials']['others']->isNotEmpty())
            <dl class="mt-3 space-y-2 border-t border-blue-200 px-1 pt-3 text-sm">
                @foreach($groups['materials']['others'] as $row)
                    <div class="flex items-baseline justify-between gap-3"><dt>{{ $row['name'] }}</dt><dd class="whitespace-nowrap font-semibold">{{ rupees($row['amount']) }}</dd></div>
                @endforeach
            </dl>
        @endif
        <p class="mt-3 flex items-baseline justify-between gap-3 border-t border-blue-200 px-1 pt-3 text-sm font-bold text-brand"><span>All materials</span><span>{{ rupees($groups['materials']['amount']) }}</span></p>
        @if($several->isNotEmpty())
            <p class="mt-3 text-xs text-gray-600">Listed under more than one trade in the Product Master, and counted once, in the first: {{ $several->take(8)->implode(', ') }}{{ $several->count() > 8 ? ' and '.($several->count() - 8).' more' : '' }}.</p>
        @endif
    </section>

    @php $rest = $groups->except('materials')->filter(fn ($group) => $group['others']->isNotEmpty()); @endphp
    @if($rest->isNotEmpty())
        <div class="grid gap-5 lg:grid-cols-2">
            @foreach($rest as $key => $group)
                <section class="panel">
                    <h2 class="panel-title">{{ $group['label'] }}@if($key === 'contractors') <p>By type of contract.</p>@endif</h2>
                    <table class="sheet">
                        <tbody>
                            @foreach($group['others'] as $row)<tr><td>{{ $row['name'] }}</td><td class="sheet-num">{{ rupees($row['amount']) }}</td></tr>@endforeach
                            <tr class="font-semibold"><td>Total</td><td class="sheet-num">{{ rupees($group['amount']) }}</td></tr>
                        </tbody>
                    </table>
                </section>
            @endforeach
        </div>
    @endif

    @if($project !== null)
        <p class="text-sm"><a href="{{ route('accounts.costs.show', [$project, 'from' => $from, 'to' => $to]) }}" class="font-semibold text-accent hover:underline">See every bill of {{ $name }}</a></p>
    @endif
</div>
@endsection
