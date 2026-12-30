@extends('layouts.app')

@section('content')
@php
    $sections = [
        'dispatches' => ['On the way to this site', 'Sent from Head Office, a warehouse or another site.'],
        'orders' => ['Ordered from a vendor', 'Purchase orders that are not fully received.'],
        'requirements' => ['Required (MR), not ordered yet', 'Approved requirements that came without a purchase order.'],
    ];
@endphp

<div class="mx-auto max-w-5xl">
    <div class="mb-4 flex items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Receive Material</h1>
            <p class="mt-1 text-sm text-gray-600">What has arrived? Tap it to enter the quantities.</p>
        </div>
        <a href="{{ route('material-received.index') }}" class="btn btn-secondary">Back</a>
    </div>

    @if(session('error'))
        <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
    @endif

    @if($projects->count() !== 1)
        <form method="GET" action="{{ route('material-received.create') }}" class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <label><span class="mb-1 block text-sm font-semibold text-gray-700">Project</span>
                <select name="project_id" onchange="this.form.submit()" class="h-11 w-full rounded-lg border-gray-300 text-sm shadow-sm sm:max-w-md">
                    <option value="">Select project</option>
                    @foreach($projects as $row)
                        <option value="{{ $row->id }}" @selected($project?->id === $row->id)>{{ $row->project_name }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button class="btn btn-secondary mt-2">Show</button></noscript>
        </form>
    @endif

    <a href="{{ route('material-received.create', array_filter(['direct' => 1, 'project_id' => $project?->id])) }}"
       class="mb-5 flex min-h-16 items-center justify-between gap-3 rounded-xl border-2 border-dashed border-gray-300 bg-white px-4 py-3 hover:border-accent hover:bg-blue-50">
        <span>
            <span class="block text-base font-bold text-gray-900">Direct receipt</span>
            <span class="block text-sm text-gray-600">Came without a requirement, order or dispatch. Add the materials yourself.</span>
        </span>
        <span class="shrink-0 text-2xl text-accent" aria-hidden="true">+</span>
    </a>

    @if(! $project)
        <p class="rounded-xl border border-gray-200 bg-white px-5 py-8 text-center text-sm text-gray-600">Select the project to see what is expected there.</p>
    @elseif(collect($expected)->every->isEmpty())
        <p class="rounded-xl border border-gray-200 bg-white px-5 py-8 text-center text-sm text-gray-600">Nothing is expected at {{ $project->project_name }} right now. Use Direct receipt for anything that arrives.</p>
    @else
        @foreach($sections as $key => [$title, $text])
            @continue($expected[$key]->isEmpty())
            <section class="mb-5" aria-labelledby="{{ $key }}-title">
                <h2 id="{{ $key }}-title" class="text-base font-bold text-gray-900">{{ $title }} <span class="font-semibold text-gray-500">({{ $expected[$key]->count() }})</span></h2>
                <p class="mb-2 text-sm text-gray-600">{{ $text }}</p>
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach($expected[$key] as $card)
                        @php
                            $source = $card['source'];
                            $draft = $card['draft'];
                            $date = $key === 'requirements' ? $source->required_date : $source->expected_delivery_date;
                        @endphp
                        <a href="{{ $draft ? route('material-received.edit', $draft) : $card['url'] }}"
                           class="block rounded-xl border border-gray-200 bg-white p-4 shadow-sm hover:border-accent hover:bg-blue-50/40">
                            <span class="flex items-start justify-between gap-3">
                                <span class="min-w-0">
                                    <span class="block break-words font-bold text-brand">{{ $card['number'] }}</span>
                                    <span class="block break-words text-sm text-gray-600">
                                        {{ match($key) {
                                            'dispatches' => 'From '.$source->dispatch_from,
                                            'orders' => $source->vendor_name,
                                            default => $source->priority.' priority',
                                        } }}
                                    </span>
                                </span>
                                @if($date)
                                    <span class="shrink-0 text-right text-xs {{ $date->isPast() && ! $date->isToday() ? 'font-semibold text-red-700' : 'text-gray-600' }}">
                                        {{ $key === 'requirements' ? 'Needed' : 'Expected' }}<br>{{ $date->format('d M Y') }}
                                    </span>
                                @endif
                            </span>
                            <ul class="mt-2 space-y-0.5 text-sm text-gray-800">
                                @foreach($card['lines']->take(3) as $line)
                                    <li class="flex justify-between gap-3">
                                        <span class="min-w-0 truncate">{{ $line['product_name'] }}@if($line['details']) <span class="text-gray-500">{{ $line['details'] }}</span>@endif</span>
                                        <span class="shrink-0 font-semibold tabular-nums">{{ formatQuantity($line['expected']) }} {{ $line['unit_name'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <span class="mt-2 flex items-center justify-between gap-2 text-sm">
                                <span class="text-gray-500">{{ $card['lines']->count() > 3 ? '+ '.($card['lines']->count() - 3).' more' : '' }}</span>
                                <span class="font-semibold text-accent">{{ $draft ? 'Continue draft '.$draft->receipt_number : 'Receive' }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</div>
@endsection
