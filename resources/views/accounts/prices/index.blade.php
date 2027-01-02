@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $carry = ['from' => $from, 'to' => $to, 'price' => $withGst ? 'gst' : null];
    $per = fn (array $row): string => $row['unit'] ? ' / '.$row['unit'] : '';
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Item Prices</h1>
            <p class="mt-1 text-sm text-blue-100">What we paid for each item, from the verified vendor bills. Open an item to see every price.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('accounts.prices.download', ['excel'] + request()->except('page')) }}" class="btn btn-secondary max-sm:min-h-11">Excel</a>
            <a href="{{ route('accounts.prices.download', ['pdf'] + request()->except('page')) }}" class="btn btn-secondary max-sm:min-h-11">PDF</a>
        </div>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <form method="GET" class="grid grid-cols-2 items-end gap-3 lg:grid-cols-4">
            <input type="hidden" name="show" value="{{ $show }}">
            @include('accounts._periods')
            <label class="col-span-2 block text-sm font-semibold text-brand">Item<input type="search" name="search" value="{{ request('search') }}" placeholder="Cement, 12 mm, pipe" class="{{ $field }}"></label>
            <label class="block text-sm font-semibold text-brand max-sm:col-span-2">Trade category<select name="trade" class="{{ $field }}"><option value="">All trades</option>@foreach($trades as $trade)<option @selected(request('trade') === $trade)>{{ $trade }}</option>@endforeach</select></label>
            <label class="block text-sm font-semibold text-brand max-sm:col-span-2">Project<select name="project" class="{{ $field }}"><option value="">All projects</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected(request('project') == $project->id)>{{ $project->project_name }}</option>@endforeach</select></label>
            <label class="col-span-2 block text-sm font-semibold text-brand">Vendor<select name="vendor" class="{{ $field }}"><option value="">All vendors</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}" @selected(request('vendor') == $vendor->id)>{{ $vendor->vendor_name }}</option>@endforeach</select></label>
            <label class="block text-sm font-semibold text-brand">Price<select name="price" class="{{ $field }}"><option value="">Before GST</option><option value="gst" @selected($withGst)>With GST</option></select></label>
            <button class="btn btn-primary max-sm:min-h-11">Show</button>
        </form>
    </section>

    <section class="panel">
        <nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto pb-1" aria-label="Items">
            @foreach($tabs as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['show' => $key, 'page' => null]) }}" @if($show === $key) aria-current="page" @endif
                   class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold {{ $show === $key ? 'bg-brand text-white' : 'text-brand hover:bg-brand-soft' }}">{{ $label }} ({{ $counts[$key] }})</a>
            @endforeach
        </nav>

        @if($rows->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No items found. An item comes here when the accountant verifies its bill and enters the amounts.</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($rows as $row)
                    <a href="{{ route('accounts.prices.show', [$row['last']['id']] + $carry) }}" class="block rounded-lg border border-blue-200 p-3 text-sm">
                        <span class="flex items-start justify-between gap-3 font-semibold text-brand"><span class="min-w-0">{{ $row['last']['name'] }}</span><span class="whitespace-nowrap">{{ rupees($row['last']['price']) }}{{ $per($row['last']) }}</span></span>
                        <span class="mt-1 flex items-start justify-between gap-3"><span>@include('accounts.prices._change', $row)</span>@if($row['before'])<span class="text-right text-xs text-gray-600">was {{ rupees($row['before']['price']) }} on {{ $row['before']['date']->format('d M Y') }}</span>@endif</span>
                        <span class="mt-1 block text-xs text-gray-600">{{ $row['last']['date']->format('d M Y') }}, {{ $row['last']['vendor'] }}</span>
                    </a>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Item</th><th class="sheet-num">Last price</th><th class="sheet-num">Price before</th><th class="sheet-num">Change</th><th class="sheet-num">Low and high</th><th class="sheet-num">Quantity</th><th class="sheet-num">Amount with GST</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td><a href="{{ route('accounts.prices.show', [$row['last']['id']] + $carry) }}" class="font-semibold text-accent hover:underline">{{ $row['last']['name'] }}</a><div class="text-xs text-gray-600">{{ implode(' > ', array_filter($row['last']['path'])) }}</div></td>
                                <td class="sheet-num"><span class="font-semibold">{{ rupees($row['last']['price']) }}</span>{{ $per($row['last']) }}<div class="text-xs text-gray-600">{{ $row['last']['date']->format('d M Y') }}</div><div class="ml-auto max-w-36 whitespace-normal text-xs text-gray-600">{{ $row['last']['vendor'] }}</div></td>
                                <td class="sheet-num">@if($row['before']){{ rupees($row['before']['price']) }}<div class="text-xs text-gray-600">{{ $row['before']['date']->format('d M Y') }}</div><div class="ml-auto max-w-36 whitespace-normal text-xs text-gray-600">{{ $row['before']['vendor'] }}</div>@else-@endif</td>
                                <td class="sheet-num">@include('accounts.prices._change', $row)</td>
                                <td class="sheet-num">{{ rupees($row['low']) }}<div>{{ rupees($row['high']) }}</div></td>
                                <td class="sheet-num">{{ $row['quantity'] }} {{ $row['last']['unit'] }}<div class="text-xs text-gray-600">{{ $row['times'] }} {{ $row['times'] === 1 ? 'time' : 'times' }}</div></td>
                                <td class="sheet-num">{{ rupees($row['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
        <p class="mt-3 text-xs text-gray-600">Prices are {{ $withGst ? 'with' : 'before' }} GST, after discount, without auto or hamali. Each make, size and grade is its own item. The change is against the bill just before the last one.</p>
    </section>
</div>
@endsection
