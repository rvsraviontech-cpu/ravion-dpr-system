@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $manage = $user->hasPermission('accounts.manage');
    $approver = $user->hasPermission('accounts.approve');
    $fromReceipt = $bill->comesFromReceipt();
    $workedOut = $bill->isWorkedOut();
    $open = $bill->status === 'Open';
    $unconfirmed = $open && $bill->approval === 'Approved' && $bill->approved_by_call && ! $bill->call_confirmed_at;
    $billPhotos = $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3"><h1>{{ $bill->number }}</h1> @include('accounts._state', ['state' => $bill->state])</div>
            <p class="mt-1 text-sm text-blue-100">{{ $bill->payee_name }} · {{ $bill->kind }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if($manage && $bill->canBePaid())<a href="{{ route('accounts.payments.create', ['bill' => $bill->id]) }}" class="btn btn-primary max-sm:min-h-11">{{ $bill->saidPaid() ? 'Enter the payment' : 'Record a payment' }}</a>@endif
            @if($manage && ! $fromReceipt && ! $workedOut && $bill->status !== 'Cancelled')<a href="{{ route('accounts.bills.edit', $bill) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>@endif
            <a href="{{ route('accounts.bills.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    @if($bill->reason)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">{{ $bill->status }}:</span> {{ $bill->reason }}</div>
    @endif

    @if($bill->saidPaid())
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">The delivery says Accounts already paid this by UPI. Do not pay it again: enter that payment's date and reference. If it was not paid, correct "Paid by" on the delivery.</div>
    @elseif($bill->kind === 'Vendor bill' && $open && ! $bill->vendor_id && $bill->payee_name === 'Vendor not named' && $bill->receipts->isNotEmpty())
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">The delivery has no vendor. <a href="{{ route('material-received.show', $bill->receipts->first()) }}#bill" class="font-semibold underline">Open the delivery</a>, press "Correct the amounts" and choose the vendor printed on the bill.</div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <section class="panel">
                <h2 class="panel-title">Details</h2>
                <dl class="sheet-details">
                    <dt>To</dt><dd>{{ $bill->payee_name }}</dd>
                    <dt>Project</dt><dd>{{ $bill->place }}</dd>
                    <dt>For</dt><dd>{{ $bill->category ?: '-' }}</dd>
                    <dt>Bill number</dt><dd>{{ $bill->bill_number ?: '-' }}</dd>
                    <dt>Date</dt><dd>{{ $bill->bill_date->format('d M Y') }}</dd>
                    <dt>Pay by</dt><dd>{{ $bill->due_date->format('d M Y') }}{{ $bill->vendor?->credit_days ? ' ('.$bill->vendor->credit_days.' days credit)' : '' }}</dd>
                    <dt>Entered by</dt><dd>{{ $bill->creator?->name ?? '-' }}, {{ $bill->created_at->format('d M Y') }}</dd>
                    <dt>Checked by</dt><dd>{{ $bill->checker?->name ?? ($bill->receipts->isNotEmpty() ? 'With the delivery' : '-') }}</dd>
                    @if($bill->description)<dt>Details</dt><dd class="sheet-wide whitespace-pre-line">{{ $bill->description }}</dd>@endif
                </dl>
            </section>

            @if($bill->receipts->isNotEmpty())
                <section class="panel">
                    <h2 class="panel-title">{{ $bill->receipts->count() > 1 ? 'Deliveries on this bill' : 'Delivery' }}</h2>
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Receipt</th><th>Date</th><th>Project</th><th>Material</th><th class="sheet-num">GST</th><th class="sheet-num">Amount</th></tr></thead>
                            <tbody>
                                @foreach($bill->receipts as $receipt)
                                    <tr>
                                        <td class="whitespace-nowrap">@if($user->hasPermission('material_received.view'))<a href="{{ route('material-received.show', $receipt) }}" class="font-semibold text-accent hover:underline">{{ $receipt->receipt_number ?: '#'.$receipt->id }}</a>@else{{ $receipt->receipt_number }}@endif</td>
                                        <td class="whitespace-nowrap">{{ $receipt->received_date?->format('d M Y') }}</td>
                                        <td>{{ $receipt->project?->project_name }}</td>
                                        <td>{{ $receipt->items->take(3)->map(fn ($item) => $item->display_name.' '.formatQuantity($item->accepted_quantity).' '.$item->unit?->unit_code)->implode(', ') }}{{ $receipt->items->count() > 3 ? ' and '.($receipt->items->count() - 3).' more' : '' }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($receipt->tax_amount) }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($receipt->grand_total) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @elseif($charge = $bill->charges->first())
                <p class="text-sm text-gray-700">This charge was entered with a <a href="{{ route('material-received.show', $charge->material_received_id) }}" class="font-semibold text-accent hover:underline">delivery</a>. Correct it there.</p>
            @endif

            @if($bill->parts->isNotEmpty())
                <section class="panel">
                    <h2 class="panel-title">How it was worked out</h2>
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>For</th><th class="sheet-num">Quantity</th><th class="sheet-num">Rate</th><th class="sheet-num">Amount</th></tr></thead>
                            <tbody>
                                @foreach($bill->parts as $part)
                                    <tr>
                                        <td>{{ $part->name }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ $part->quantity === null ? '-' : formatQuantity($part->quantity).' '.$part->unit }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ $part->rate === null ? '-' : rupees($part->rate) }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($part->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($bill->labourDays->isNotEmpty())
                        <h3 class="mb-2 mt-4 text-sm font-semibold text-brand">Labour on this bill</h3>
                        @include('accounts.contractors._people', ['people' => \App\Models\ContractorLabourDay::byPerson($bill->labourDays)])
                    @endif
                </section>
            @endif
            @if($bill->job)
                <p class="text-sm text-gray-700">Made from the contract @if($user->hasPermission('contractor_jobs.view'))<a href="{{ route('accounts.contracts.show', $bill->job) }}" class="font-semibold text-accent hover:underline">{{ $bill->job->number }}, {{ $bill->job->name }}</a>@else{{ $bill->job->name }}@endif.</p>
            @endif
            @if($bill->labourRegister)
                <p class="text-sm text-gray-700">Made from @if($user->hasPermission('weekly_labour_payments.view'))<a href="{{ route('weekly-labour-payments.show', $bill->labourRegister) }}" class="font-semibold text-accent hover:underline">{{ $bill->labourRegister->register_number }}</a>@else{{ $bill->labourRegister->register_number }}@endif, which lists what each person gets. Every project has its own bill, and one payment can cover them all.</p>
            @endif

            <section class="panel">
                <h2 class="panel-title">Payments</h2>
                @if($bill->lines->isEmpty())
                    <p class="text-sm text-gray-600">Nothing paid yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Payment</th><th>Date</th><th>How</th><th>Reference</th><th>Proof</th><th class="sheet-num">Amount</th></tr></thead>
                            <tbody>
                                @foreach($bill->lines->sortBy('id') as $line)
                                    <tr @class(['text-gray-500 line-through' => $line->payment->status === 'Cancelled'])>
                                        <td class="whitespace-nowrap"><a href="{{ route('accounts.payments.show', $line->payment) }}" class="font-semibold text-accent hover:underline">{{ $line->payment->number }}</a></td>
                                        <td class="whitespace-nowrap">{{ $line->payment->paid_on->format('d M Y') }}</td>
                                        <td>{{ collect([$line->payment->method, $line->payment->account?->name])->filter()->implode(', ') }}</td>
                                        <td>{{ $line->payment->reference ?: '-' }}</td>
                                        <td>{{ $line->payment->files->isNotEmpty() ? 'Yes' : '-' }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($line->amount) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="panel">
                <h2 class="panel-title">Bill photos</h2>
                @if($bill->files->isEmpty() && $billPhotos->isEmpty())<p class="mb-3 text-sm text-gray-600">No photo yet.</p>@else<div class="mb-3">@include('accounts._files', ['files' => $bill->files, 'photos' => $billPhotos])</div>@endif
                @if($manage && $bill->status !== 'Cancelled')
                    <form method="POST" action="{{ route('accounts.bills.files', $bill) }}" enctype="multipart/form-data">@csrf @include('accounts._upload', ['label' => 'Add a photo or PDF', 'send' => true])</form>
                @endif
            </section>
        </div>

        <div class="space-y-5 max-lg:order-first">
            <section class="panel">
                <h2 class="panel-title">Amount</h2>
                <dl class="space-y-2 text-sm text-brand">
                    <div class="flex justify-between gap-2"><dt>Bill</dt><dd class="font-semibold">{{ rupees($bill->amount) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Paid</dt><dd class="font-semibold">{{ rupees($bill->paid_amount) }}</dd></div>
                    @if($bill->status !== 'Cancelled')<div class="flex items-baseline justify-between gap-2 border-t border-blue-200 pt-2 font-bold"><dt>Left to pay</dt><dd class="text-lg">{{ rupees($bill->balance) }}</dd></div>@endif
                    @if($open && $bill->held_amount > 0)
                        <div class="flex justify-between gap-2"><dt>Held back ({{ (float) $bill->hold_percent }}%)</dt><dd class="font-semibold">{{ rupees($bill->held_amount) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Can be paid now</dt><dd class="font-semibold">{{ rupees($bill->payable_now) }}</dd></div>
                    @elseif($bill->hold_released_at)
                        <p class="text-gray-700">Held amount released on {{ $bill->hold_released_at->format('d M Y') }}.</p>
                    @endif
                    @if($advanceLeft > 0)<div class="rounded-md bg-gold-soft px-2 py-1.5 font-semibold">{{ rupees($advanceLeft) }} of advance can be taken off. Use "Record a payment".</div>@endif
                </dl>
                @if($open && $bill->held_amount > 0 && $user->hasPermission('contractor_jobs.approve'))
                    <form method="POST" action="{{ route('accounts.contractors.release', $bill) }}" class="mt-3" onsubmit="return confirm('Release {{ rupees($bill->held_amount) }}? It can then be paid.')">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">Work is approved, release {{ rupees($bill->held_amount) }}</button></form>
                @endif
            </section>

            @if($bill->status === 'To check' && $manage)
                <section class="panel space-y-3">
                    <h2 class="panel-title">Check this expense</h2>
                    <form method="POST" action="{{ route('accounts.bills.check', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">It is correct</button></form>
                    @include('accounts._reason', ['action' => route('accounts.bills.send-back', $bill), 'button' => 'Send back', 'label' => 'What should be corrected?'])
                </section>
            @endif

            @if($bill->status !== 'Cancelled' && $bill->approval !== 'Not needed')
                <section class="panel space-y-3">
                    <h2 class="panel-title">CEO approval</h2>
                    @if($bill->approval === 'Approved')
                        <p class="text-sm text-green-800">{{ $bill->approved_by_call ? 'Approved by phone' : 'Approved by '.$bill->approver?->name }}, {{ $bill->approved_at->format('d M Y, h:i A') }}.</p>
                        @if($bill->approved_by_call)<p class="text-sm text-gray-700">{{ $bill->approval_note }}{{ $bill->call_confirmed_at ? ' Confirmed by '.$bill->approver?->name.', '.$bill->call_confirmed_at->format('d M Y').'.' : ' Not confirmed by the CEO yet.' }}</p>@endif
                    @elseif($bill->approval === 'Rejected')
                        <p class="text-sm text-red-800">Rejected by {{ $bill->approver?->name }}, {{ $bill->approved_at?->format('d M Y') }}: {{ $bill->approval_note }}</p>
                        @if($manage && $open)<form method="POST" action="{{ route('accounts.bills.ask-again', $bill) }}">@csrf @method('PATCH')<button class="btn btn-secondary w-full">Ask the CEO again</button></form>@endif
                    @elseif($open)
                        <p class="text-sm text-gray-700">Above {{ rupees(config('accounts.approval_limit')) }}, so the CEO has to approve it before it is paid.</p>
                    @else
                        <p class="text-sm text-gray-700">It goes to the CEO once the expense is checked.</p>
                    @endif

                    @if($open && $approver && $bill->approval === 'Waiting')
                        @include('accounts._approve')
                    @elseif($unconfirmed && $approver)
                        <form method="POST" action="{{ route('accounts.approvals.confirm-call', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">Yes, I approved it by phone</button></form>
                        @include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'I did not approve it', 'label' => 'What is wrong?'])
                    @endif
                    @if($open && $manage && $bill->approval === 'Waiting')
                        @include('accounts._reason', ['action' => route('accounts.bills.by-call', $bill), 'button' => 'Approved by phone', 'label' => 'Who approved it, and when?', 'field' => 'note', 'tone' => 'btn-secondary'])
                    @endif
                </section>
            @endif

            @if($manage && ! $fromReceipt && $bill->status !== 'Cancelled')
                <section class="panel">@include('accounts._reason', ['action' => route('accounts.bills.cancel', $bill), 'button' => $bill->labour_register_id ? 'Cancel the whole week' : 'Cancel this entry', 'label' => $bill->labour_register_id ? 'What is wrong? The register can then be corrected.' : 'Why is it cancelled?'])</section>
            @endif
        </div>
    </div>
</div>
@endsection
