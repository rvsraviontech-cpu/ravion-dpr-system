@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $receive = $user->hasPermission('client_collections.receive');
    $complete = $user->hasPermission('client_collections.complete');
    $setUp = $user->hasPermission('client_control.payments.view');
    $starts = date('d M Y', strtotime(config('accounts.starts_on')));
    $days = fn ($count) => $count.($count === 1 ? ' day' : ' days');
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div><h1>{{ $project->project_name }}</h1><p class="mt-1 text-sm text-blue-100">{{ collect([$project->client_name, $project->client_mobile])->filter()->implode(' · ') ?: 'Client collections' }}</p></div>
        <div class="grid grid-cols-2 gap-2 sm:flex">
            @if($receive && $contract)<a href="{{ route('accounts.collections.receive', $project) }}" class="btn btn-primary max-sm:col-span-2 max-sm:min-h-11">Record money received</a>@endif
            @if($setUp)<a href="{{ route('client-control.admin.payments.show', $project->id) }}" class="btn btn-secondary max-sm:min-h-11">Agreement and stages</a>@endif
            <a href="{{ route('accounts.collections.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    @if(! $contract)
        <p class="panel py-8 text-center text-sm text-brand">The client's agreed amount is not entered yet.{{ $setUp ? ' Open Agreement and stages to enter it.' : '' }}</p>
    @else
        @php $planned = round($row['stages']->sum('amount'), 2); @endphp
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach(['Agreed amount' => $row['total'], 'Received' => $row['received'], 'Due now' => $row['due'], 'Left in all' => $row['left']] as $name => $amount)
                <div class="panel !p-4"><p class="text-xs font-semibold text-gray-600">{{ $name }}</p><p class="mt-1 font-bold sm:text-lg {{ $name === 'Due now' && $row['late'] ? 'text-red-700' : 'text-brand' }}">{{ rupees($amount) }}</p>@if($name === 'Due now' && $row['late'])<p class="text-xs font-semibold text-red-700">{{ $days($row['late']) }} late</p>@endif</div>
            @endforeach
        </div>

        @if($planned !== $row['total'] || ((float) $project->contract_value > 0 && round((float) $project->contract_value, 2) !== round((float) $contract->agreed_amount, 2)))
            <div class="space-y-1 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                @if($planned !== $row['total'])<p>The stages add up to {{ rupees($planned) }}, and the agreed amount is {{ rupees($row['total']) }}.</p>@endif
                @if((float) $project->contract_value > 0 && round((float) $project->contract_value, 2) !== round((float) $contract->agreed_amount, 2))<p>The Project Master says {{ rupees($project->contract_value) }}. Accounts uses the agreement, {{ rupees($contract->agreed_amount) }}{{ (float) $contract->approved_variations > 0 ? ' and '.rupees($contract->approved_variations).' additional' : '' }}.</p>@endif
            </div>
        @endif

        <section class="panel">
            <h2 class="panel-title">Payment stages<p>A stage's amount is due from the day it is complete, or from a later day you choose.</p></h2>
            @if($row['stages']->isEmpty())
                <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No payment stages yet.</p>
            @else
                <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                    @foreach($row['stages'] as $line)
                        @php $stage = $line['stage']; @endphp
                        <div class="grid grid-cols-1 gap-3 p-3 text-sm {{ $complete ? 'lg:grid-cols-[minmax(0,1fr)_24rem_12rem]' : 'lg:grid-cols-[minmax(0,1fr)_28rem]' }} lg:items-center">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2"><span class="font-semibold text-brand">{{ $loop->iteration }}. {{ $stage->title }}</span> @include('accounts._state', ['state' => $line['state']])</div>
                                <p class="mt-1 text-xs text-gray-600">@if($line['late'])<span class="font-semibold text-red-700">{{ $days($line['late']) }} late.</span> @endif @if($stage->certified_on)Complete {{ $stage->certified_on->format('d M Y') }}{{ $stage->certifier ? ', marked by '.$stage->certifier->name : '' }}. Due {{ ($stage->due_date ?? $stage->certified_on)->format('d M Y') }}.@elseif($stage->planned_due_date)Expected {{ $stage->planned_due_date->format('d M Y') }}@endif</p>
                            </div>
                            <dl class="grid grid-cols-3 gap-2 text-right max-lg:text-left">
                                @foreach(['Amount' => $line['amount'], 'Received' => $line['received'], 'Left' => $line['left']] as $name => $amount)
                                    <div><dt class="text-xs text-gray-600">{{ $name }}</dt><dd class="whitespace-nowrap font-semibold text-brand max-sm:text-xs">{{ rupees($amount) }}</dd></div>
                                @endforeach
                            </dl>
                            @if($complete)<div class="min-w-0">
                                @if(! $stage->certified_on)
                                    <details>
                                        <summary class="btn btn-success w-full cursor-pointer list-none max-sm:min-h-11">{{ $stage->type === 'advance' ? 'Payment is due' : 'Stage is complete' }}</summary>
                                        <form method="POST" action="{{ route('accounts.collections.complete', $stage) }}" class="mt-2 space-y-2">
                                            @csrf @method('PATCH')
                                            <label class="block font-semibold text-brand">{{ $stage->type === 'advance' ? 'Agreed on' : 'Completed on' }}<input type="date" name="completed_on" required max="{{ today()->format('Y-m-d') }}" value="{{ ($stage->type === 'advance' && $contract->agreement_date?->isPast() ? $contract->agreement_date : today())->format('Y-m-d') }}" class="{{ $field }}"></label>
                                            <label class="block font-semibold text-brand">Client pays by, if later<input type="date" name="due_on" class="{{ $field }}"></label>
                                            <button class="btn btn-primary w-full max-sm:min-h-11">Save</button>
                                        </form>
                                    </details>
                                @elseif($line['left'] > 0)
                                    @include('accounts._reason', ['action' => route('accounts.collections.reopen', $stage), 'button' => 'Undo complete', 'label' => 'Why is it not complete?', 'tone' => 'btn-secondary'])
                                @endif
                            </div>@endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if($seesCost)
            <section class="panel">
                <h2 class="panel-title">Our money in this project<p>What was paid out for the project, less what the client has paid.</p></h2>
                <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                    <dl class="divide-y divide-blue-200 rounded-lg border border-blue-200 text-sm">
                        @foreach(['Paid out before '.$starts => $contract->paid_out_before, 'Paid out since then' => $row['paid_out'] - (float) $contract->paid_out_before, 'Received from the client' => -$row['received']] as $name => $amount)
                            <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-gray-700">{{ $name }}</dt><dd class="whitespace-nowrap font-semibold {{ $amount === null ? 'text-amber-800' : 'text-brand' }}">{{ $amount === null ? 'Not entered' : rupees($amount) }}</dd></div>
                        @endforeach
                        <div class="flex justify-between gap-3 bg-brand-soft px-3 py-2 font-bold"><dt class="text-brand">{{ $row['own'] > 0 ? 'Our own money in it' : 'Client’s money still in hand' }}</dt><dd class="whitespace-nowrap {{ $row['own'] > 0 ? 'text-red-700' : 'text-green-800' }}">{{ rupees(abs($row['own'])) }}</dd></div>
                    </dl>
                    <div class="space-y-3 text-sm text-gray-700">
                        @if($row['personal'] > 0)<p>{{ rupees($row['personal']) }} of it was paid from a personal account.</p>@endif
                        <p>{{ $row['unpaid'] > 0 ? rupees($row['unpaid']).' of bills for this project are not paid yet. They are not counted here.' : 'No unpaid bills for this project.' }} <a href="{{ route('accounts.costs.show', $project) }}" class="font-semibold text-accent hover:underline">See the project's cost</a></p>
                        @if($receive)
                            <form method="POST" action="{{ route('accounts.collections.paid-before', $project) }}" class="flex flex-wrap items-end gap-2">
                                @csrf @method('PATCH')
                                <label class="min-w-0 flex-1 font-semibold text-brand">Paid out before {{ $starts }}, from Odoo<input type="number" step="0.01" min="0" inputmode="decimal" name="paid_out_before" value="{{ $contract->paid_out_before }}" class="{{ $field }}"></label>
                                <button class="btn btn-secondary max-sm:min-h-11">Save</button>
                            </form>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        <section class="panel">
            <h2 class="panel-title">Money received</h2>
            @if($payments->isEmpty())
                <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">Nothing received yet.</p>
            @else
                <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                    @foreach($payments as $key => $parts)
                        @php
                            $first = $parts->firstWhere('id', $key) ?? $parts->first();
                            $void = $first->status === 'void';
                        @endphp
                        <div class="grid grid-cols-1 gap-3 p-3 text-sm lg:grid-cols-[minmax(0,1fr)_auto_14rem] lg:items-start">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><span class="font-bold {{ $void ? 'text-gray-500 line-through' : 'text-brand' }}">{{ rupees($parts->sum('amount')) }}</span><span class="text-gray-800">{{ $first->received_on->format('d M Y') }}</span><span class="text-xs text-gray-600">{{ $first->number }}</span> @if($void) @include('accounts._state', ['state' => 'Cancelled']) @elseif($first->status === 'draft') @include('accounts._state', ['state' => 'To check']) @endif</div>
                                <p class="mt-1 text-xs text-gray-600">{{ collect([$first->payment_method, $first->account ? 'into '.$first->account->name : 'account not written', $first->transaction_reference ? 'reference '.$first->transaction_reference : null, $first->recorder ? 'by '.$first->recorder->name : null])->filter()->implode(', ') }}</p>
                                <p class="mt-1 text-xs text-gray-700">{{ $parts->sortBy('id')->map(fn ($part) => ($part->milestone?->title ?? 'Without a stage').($parts->count() > 1 ? ' '.rupees($part->amount) : ''))->implode(' · ') }}</p>
                                @if($first->remarks)<p class="mt-1 text-xs text-gray-700">{{ $first->remarks }}</p>@endif
                                @if($void && $first->void_reason)<p class="mt-1 text-xs text-red-700">Cancelled by {{ $first->voider?->name ?? 'unknown' }}, {{ $first->voided_at?->format('d M Y') }}: {{ $first->void_reason }}</p>@endif
                            </div>
                            <div>@if($first->files->isNotEmpty())@include('accounts._files', ['files' => $first->files])@endif</div>
                            @if($receive && $first->status === 'verified')
                                <div class="grid grid-cols-2 items-start gap-2 {{ $first->files->isEmpty() ? '' : '[&>*]:col-start-2' }}">
                                    @if($first->files->isEmpty())<form method="POST" action="{{ route('accounts.collections.files', $first) }}" enctype="multipart/form-data">@csrf
                                        <label class="btn btn-secondary w-full cursor-pointer focus-within:ring-2 max-sm:min-h-11">Add proof<input type="file" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" onchange="this.files.length && this.form.requestSubmit()"></label></form>@endif
                                    @include('accounts._reason', ['action' => route('accounts.collections.cancel', $first), 'button' => 'Cancel', 'label' => 'Why is it cancelled?', 'tone' => 'btn-secondary'])
                                </div>
                            @endif
                            @if($receive)<x-testing-delete label="Delete" class="lg:col-start-3" :url="route('accounts.collections.destroy', $first)" :ask="'Delete '.$first->number.', '.rupees($parts->sum('amount')).' received? It is taken off every stage it was for.'" />@endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
@endsection
