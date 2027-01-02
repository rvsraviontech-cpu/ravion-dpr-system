@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $first = $rows->first();
    $last = $rows->last();
    $overall = $rows->count() > 1 ? \App\Services\ItemPriceService::change($last['price'], $first['price']) : null;
    $per = $unit ? ' / '.$unit : '';
    $carry = ['from' => $from, 'to' => $to, 'price' => $withGst ? 'gst' : null];
    $points = $rows->map(fn ($row) => ['x' => $row['date']->format('Y-m-d'), 'y' => $row['price'], 'vendor' => $row['vendor'], 'project' => $row['project'], 'quantity' => $row['quantity'].' '.$unit]);
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $name }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ implode(' > ', $path) }}. Prices {{ $withGst ? 'with' : 'before' }} GST{{ $unit ? ', for 1 '.$unit : '' }}.</p>
        </div>
        <a href="{{ route('accounts.prices.index', $carry) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
    </div>

    <section class="panel">
        <form method="GET" class="grid grid-cols-2 items-end gap-3 lg:grid-cols-4">
            @include('accounts._periods')
            <label class="block text-sm font-semibold text-brand">Price<select name="price" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"><option value="">Before GST</option><option value="gst" @selected($withGst)>With GST</option></select></label>
            <button class="btn btn-primary max-sm:min-h-11">Show</button>
        </form>
    </section>

    @if($rows->isEmpty())
        <p class="panel py-8 text-center text-sm text-brand">Not bought in these dates.</p>
    @else
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach([
                ['First price', rupees($first['price']), $first['date']->format('d M Y')],
                ['Last price', rupees($last['price']), $last['date']->format('d M Y')],
                ['Lowest and highest', rupees($rows->min('price')).' to '.rupees($rows->max('price')), $rows->count().($rows->count() === 1 ? ' bill' : ' bills')],
            ] as [$label, $value, $note])
                <div class="panel"><span class="block text-xs font-semibold text-gray-600">{{ $label }}</span><span class="mt-1 block text-base font-bold text-brand sm:text-lg">{{ $value }}</span><span class="text-xs text-gray-600">{{ $note }}</span></div>
            @endforeach
            <div class="panel"><span class="block text-xs font-semibold text-gray-600">Change, first to last</span><span class="mt-1 block text-base sm:text-lg">@if($overall)@include('accounts.prices._change', $overall)@else<span class="text-gray-600">Only one bill</span>@endif</span></div>
        </div>

        @if($rows->count() > 1)
            <section class="panel">
                <h2 class="panel-title">Price over time</h2>
                <div class="h-64 sm:h-72"><canvas id="price-chart" role="img" aria-label="Price of {{ $name }} over time. Every price is in the table below."></canvas></div>
            </section>
        @endif

        <section class="panel">
            <h2 class="panel-title">Every bill</h2>
            <div class="space-y-2 sm:hidden">
                @foreach($rows->reverse() as $row)
                    <div class="rounded-lg border border-blue-200 p-3 text-sm">
                        <span class="flex items-start justify-between gap-3"><span class="font-semibold text-brand">{{ $row['date']->format('d M Y') }}</span><span class="font-semibold">{{ rupees($row['price']) }}{{ $per }}</span></span>
                        <span class="mt-1 flex items-start justify-between gap-3"><span class="min-w-0">{{ $row['vendor'] }}</span>@include('accounts.prices._change', $row)</span>
                        <span class="mt-1 block text-xs text-gray-600">{{ $row['quantity'] }} {{ $unit }} for {{ $row['project'] }}, {{ rupees($row['amount']) }} with GST</span>
                        @if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $row['bill']) }}" class="mt-1 inline-flex min-h-11 items-center font-semibold text-accent">{{ $row['bill']->bill_number ? 'Bill '.$row['bill']->bill_number : $row['bill']->number }}</a>@endif
                    </div>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Date</th><th>Vendor</th><th>Project</th><th>Bill</th><th class="sheet-num">Quantity</th><th class="sheet-num">Price</th><th class="sheet-num">Change</th><th class="sheet-num">Amount with GST</th></tr></thead>
                    <tbody>
                        @foreach($rows->reverse() as $row)
                            <tr>
                                <td class="whitespace-nowrap">{{ $row['date']->format('d M Y') }}</td>
                                <td>{{ $row['vendor'] }}</td>
                                <td>{{ $row['project'] }}</td>
                                <td>@if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $row['bill']) }}" class="font-semibold text-accent hover:underline">{{ $row['bill']->bill_number ?: $row['bill']->number }}</a>@else{{ $row['bill']->bill_number ?: $row['bill']->number }}@endif</td>
                                <td class="sheet-num">{{ $row['quantity'] }} {{ $unit }}</td>
                                <td class="sheet-num font-semibold">{{ rupees($row['price']) }}</td>
                                <td class="sheet-num">@include('accounts.prices._change', $row)</td>
                                <td class="sheet-num">{{ rupees($row['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @if($vendors->count() > 1)
            <section class="panel">
                <h2 class="panel-title">Vendor by vendor <p>Cheapest on average first.</p></h2>
                <div class="overflow-x-auto">
                    <table class="sheet">
                        <thead><tr><th>Vendor</th><th class="sheet-num">Average</th><th class="sheet-num">Last price</th><th class="sheet-num">Lowest</th><th class="sheet-num">Highest</th><th class="sheet-num">Bills</th></tr></thead>
                        <tbody>
                            @foreach($vendors as $vendor)
                                <tr><td>{{ $vendor['name'] }}</td><td class="sheet-num font-semibold">{{ rupees($vendor['average']) }}</td><td class="sheet-num">{{ rupees($vendor['last']['price']) }}<div class="text-xs text-gray-600">{{ $vendor['last']['date']->format('d M Y') }}</div></td><td class="sheet-num">{{ rupees($vendor['low']) }}</td><td class="sheet-num">{{ rupees($vendor['high']) }}</td><td class="sheet-num">{{ $vendor['times'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif

    @if($others->isNotEmpty())
        <section class="panel">
            <h2 class="panel-title">Same product, other makes and sizes</h2>
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Item</th><th class="sheet-num">Last price</th><th class="sheet-num">Change</th></tr></thead>
                    <tbody>
                        @foreach($others as $row)
                            <tr><td><a href="{{ route('accounts.prices.show', [$row['last']['id']] + $carry) }}" class="font-semibold text-accent hover:underline">{{ $row['last']['name'] }}</a></td><td class="sheet-num">{{ rupees($row['last']['price']) }}{{ $row['last']['unit'] ? ' / '.$row['last']['unit'] : '' }}<div class="text-xs text-gray-600">{{ $row['last']['date']->format('d M Y') }}</div></td><td class="sheet-num">@include('accounts.prices._change', $row)</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection

@if($rows->count() > 1)
    @push('scripts')
        @vite('resources/js/charts.js')
        <script type="module">
            const points = @json($points).map((point) => ({ ...point, x: Date.parse(point.x) }));
            const day = (time) => new Date(time).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
            const money = (value) => '₹' + value.toLocaleString('en-IN', { maximumFractionDigits: 2 });
            const ink = '#4b5563';

            new window.Chart(document.getElementById('price-chart'), {
                type: 'line',
                data: { datasets: [{ data: points, clip: false, borderColor: '#2563EB', borderWidth: 2, borderJoinStyle: 'round', pointRadius: 5, pointHoverRadius: 7, pointHitRadius: 14, pointBackgroundColor: '#2563EB', pointBorderColor: '#fff', pointBorderWidth: 2 }] },
                options: {
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'nearest', axis: 'x', intersect: false },
                    layout: { padding: { top: 10, right: 12 } },
                    scales: {
                        x: { type: 'linear', min: points[0].x, max: Math.max(points.at(-1).x, points[0].x + 86400000), grid: { display: false }, border: { color: '#cbd5e1' }, ticks: { color: ink, maxTicksLimit: window.innerWidth < 640 ? 3 : 7, maxRotation: 0, stepSize: 86400000, callback: day } },
                        y: { grace: '15%', grid: { color: '#e5e7eb' }, border: { display: false }, ticks: { color: ink, maxTicksLimit: 6, callback: money } },
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: { displayColors: false, callbacks: { title: ([point]) => money(point.raw.y), label: ({ raw }) => [day(raw.x), raw.vendor, `${raw.quantity} for ${raw.project}`] } },
                    },
                },
            });
        </script>
    @endpush
@endif
