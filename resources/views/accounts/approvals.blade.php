@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $rows = $waiting->mapWithKeys(fn ($bill) => [$bill->id => ['on' => in_array($bill->id, old('bills', [])), 'amount' => old('amounts.'.$bill->id, $bill->to_release)]]);
@endphp
<div class="bright mx-auto max-w-6xl space-y-5">
    <div class="page-hero">
        <h1>Payments to Approve</h1>
        <p class="mt-1 text-sm text-blue-100">{{ $waiting->count() }} waiting, {{ rupees($waiting->sum('to_release')) }} in all. Accounts can pay only what you approve here.</p>
    </div>

    @include('accounts._messages')

    @if($vendors > 0)<a href="{{ route('accounts.releases.index') }}" class="block rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm font-semibold text-yellow-900 hover:underline">{{ rupees($vendors) }} of vendor bills waits for you under Release to Vendors</a>@endif

    @if($waiting->isEmpty() && $calls->isEmpty())
        <p class="panel py-10 text-center text-sm text-brand">Nothing is waiting for you.</p>
    @endif

    @if($waiting->isNotEmpty())
        <div :class="chosen.length && 'mb-24'" x-data="{ rows: @js((object) $rows->all()),
                       get chosen() { return Object.values(this.rows).filter(row => row.on) },
                       get total() { return this.chosen.reduce((sum, row) => sum + Number(row.amount || 0), 0) },
                       get all() { return this.chosen.length === Object.keys(this.rows).length },
                       set all(on) { Object.values(this.rows).forEach(row => row.on = on) },
                       money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
            {{-- The fields below belong to this form, so that Reject can be a form of its own. --}}
            <form id="approve" method="POST" action="{{ route('accounts.approvals.approve') }}">@csrf @method('PATCH')</form>
            <section class="panel">
                <label class="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-brand"><input type="checkbox" x-model="all" class="h-5 w-5 rounded border-blue-300 text-accent"> Choose all</label>
                <div class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                    @foreach($waiting as $bill)
                        @php $photos = $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice'); @endphp
                        <div class="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-3 p-3 text-sm lg:grid-cols-[1.25rem_minmax(0,1fr)_9rem_15rem_7rem]" :class="rows[{{ $bill->id }}].on && 'bg-brand-soft'">
                            <input type="checkbox" form="approve" name="bills[]" value="{{ $bill->id }}" x-model="rows[{{ $bill->id }}].on" aria-label="Choose {{ $bill->number }}" class="h-5 w-5 rounded border-blue-300 text-accent">
                            <div class="min-w-0 space-y-1 text-gray-800">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="min-w-0 font-bold text-brand">{{ $bill->category ?: $bill->kind }}<span class="font-semibold">, {{ $bill->payee_name }}</span></p>
                                    <p class="whitespace-nowrap text-base font-bold text-brand">{{ rupees($bill->to_release) }}</p>
                                </div>
                                @if($bill->urgent_at)<p class="font-semibold text-red-700">Urgent: {{ $bill->urgent_reason }}</p>@endif
                                <p class="text-xs text-gray-600"><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a> · {{ collect([$bill->kind === 'Other' ? null : $bill->kind, $bill->place, $bill->bill_number ? 'Bill '.$bill->bill_number : null, 'dated '.$bill->bill_date->format('d M Y')])->filter()->implode(' · ') }} · due <span class="{{ $bill->due_date->lt(today()) ? 'font-semibold text-red-700' : '' }}">{{ $bill->due_date->format('d M Y') }}</span></p>
                                @if($bill->description)<p>{{ $bill->description }}</p>@endif
                                @if($bill->to_release < (float) $bill->amount)<p class="text-xs text-gray-600">The bill is {{ rupees($bill->amount) }}, {{ rupees($bill->paid_amount) }} is paid.</p>@endif
                                @if($bill->saidPaid())<p class="text-xs font-semibold text-yellow-800">The delivery says Accounts already paid this by UPI.</p>@endif
                                @if($bill->files->isNotEmpty() || $photos->isNotEmpty())
                                    <details><summary class="inline-flex cursor-pointer items-center text-xs font-semibold text-accent max-sm:min-h-11">Photos ({{ $bill->files->count() + $photos->count() }})</summary><div class="mt-2">@include('accounts._files', ['files' => $bill->files, 'photos' => $photos])</div></details>
                                @endif
                            </div>
                            <input type="hidden" form="approve" name="left[{{ $bill->id }}]" value="{{ $bill->to_release }}">
                            <div class="col-start-2 grid grid-cols-2 gap-3 lg:contents">
                                <label class="block text-xs font-semibold text-brand">Approve ₹
                                    <input type="number" form="approve" step="0.01" min="0" max="{{ $bill->to_release }}" inputmode="decimal" name="amounts[{{ $bill->id }}]" x-model="rows[{{ $bill->id }}].amount" class="{{ $field }}"></label>
                                <label class="block text-xs font-semibold text-brand">Remark for Accounts
                                    <input type="text" form="approve" maxlength="500" name="notes[{{ $bill->id }}]" value="{{ old('notes.'.$bill->id) }}" class="{{ $field }}"></label>
                            </div>
                            <div class="col-start-2 grid grid-cols-2 items-start gap-2 lg:col-start-auto lg:grid-cols-1">
                                <button form="approve" name="only" value="{{ $bill->id }}" class="btn btn-success w-full max-sm:min-h-11">Approve</button>
                                @include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'Reject', 'label' => 'Why? Accounts sees this.'])
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
            <div x-show="chosen.length" x-cloak class="fixed inset-x-4 bottom-20 z-30 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-brand px-4 py-3 text-white shadow-lg sm:left-auto sm:right-6 lg:bottom-4">
                <span class="text-sm"><span x-text="chosen.length"></span> chosen, <span class="text-base font-bold" x-text="money(total)"></span></span>
                <button form="approve" class="btn btn-success max-sm:min-h-11">Approve the chosen ones</button>
            </div>
        </div>
    @endif

    @if($calls->isNotEmpty())
            <h2 id="calls" class="scroll-mt-20 text-base font-bold text-brand">Approved by phone, please confirm</h2>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach($calls as $bill)
                    <section class="panel flex flex-col">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="font-bold text-brand">{{ $bill->payee_name }}</h3>
                                <p class="text-xs text-gray-600">{{ $bill->kind }} · <a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></p>
                            </div>
                            <div class="whitespace-nowrap text-right text-xl font-bold text-brand">{{ rupees($bill->approved_amount) }}</div>
                        </div>
                        <dl class="mt-3 space-y-1 text-sm text-gray-800">
                            <div><dt class="inline font-semibold text-brand">Project:</dt> <dd class="inline">{{ $bill->place }}</dd></div>
                            <div><dt class="inline font-semibold text-brand">For:</dt> <dd class="inline">{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->category, $bill->description])->filter()->implode(' · ') ?: '-' }}</dd></div>
                            @if($bill->receipts->isNotEmpty())
                                @php $items = $bill->receipts->flatMap->items; @endphp
                                <div><dt class="inline font-semibold text-brand">Received:</dt> <dd class="inline">{{ $items->take(4)->map(fn ($item) => $item->display_name.' '.formatQuantity($item->accepted_quantity).' '.$item->unit?->unit_code)->implode(', ') }}{{ $items->count() > 4 ? ' and '.($items->count() - 4).' more' : '' }}</dd></div>
                            @endif
                            <div><dt class="inline font-semibold text-brand">Pay by:</dt> <dd class="inline">{{ $bill->due_date->format('d M Y') }}@if($bill->due_date->lt(today())) <span class="font-semibold text-red-700">(overdue)</span>@endif</dd></div>
                            @if((float) $bill->paid_amount > 0)<div><dt class="inline font-semibold text-brand">Already paid:</dt> <dd class="inline">{{ rupees($bill->paid_amount) }}</dd></div>@endif
                            <div><dt class="inline font-semibold text-brand">Noted by {{ $bill->approver?->name }}:</dt> <dd class="inline">{{ $bill->approval_note }}</dd></div>
                        </dl>
                        <div class="my-3">@include('accounts._files', ['files' => $bill->files, 'photos' => $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice')])</div>
                        <div class="mt-auto space-y-2">
                            <form method="POST" action="{{ route('accounts.approvals.confirm-call', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">Yes, I approved it by phone</button></form>
                            @include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'I did not approve it', 'label' => 'What is wrong?'])
                        </div>
                    </section>
                @endforeach
            </div>
    @endif
</div>
@endsection
