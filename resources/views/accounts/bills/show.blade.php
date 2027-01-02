@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $manage = $user->hasPermission('accounts.manage');
    $approver = $user->hasPermission('accounts.approve');
    $fromReceipt = $bill->comesFromReceipt();
    $odoo = $bill->odooEntry;
    $workedOut = $bill->isWorkedOut() || $odoo;
    $open = $bill->status === 'Open';
    $unconfirmed = $open && $bill->approval === 'Approved' && $bill->approved_by_call && ! $bill->call_confirmed_at;
    $waits = $bill->to_release > 0;
    $rest = $bill->not_approved > 0;
    // A charge the delivery calls paid: the payment is entered together with who approved it.
    $alreadyPaid = $waits && $bill->saidPaid();
    $billPhotos = $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3"><h1>{{ $bill->number }}</h1> @include('accounts._state', ['state' => $bill->state])</div>
            <p class="mt-1 text-sm text-blue-100">{{ $bill->payee_name }} · {{ $bill->kind }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if($manage && ($bill->canBePaid() || $alreadyPaid))<a href="{{ route('accounts.payments.create', ['bill' => $bill->id] + ($bill->canBePaid() ? [] : ['paid' => 1])) }}" class="btn btn-primary max-sm:min-h-11">{{ $bill->saidPaid() ? 'Enter the payment' : 'Record a payment' }}</a>@endif
            @php $testing = $manage && \App\Support\TestingMode::on(); @endphp
            @if($testing && ($to = \App\Support\TestingMode::editUrl($bill)))<a href="{{ $to }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>
            @elseif($manage && ! $fromReceipt && ! $workedOut && $bill->status !== 'Cancelled')<a href="{{ route('accounts.bills.edit', $bill) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>@endif
            @if($testing)<x-testing-delete label="Delete" :url="route('accounts.bills.destroy', $bill)" :ask="\App\Support\TestingMode::question($bill)" />@endif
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
                    @if($bill->isMove())<dt>From</dt><dd>{{ $bill->fromProject?->project_name ?? 'Head Office' }}</dd><dt>To site</dt><dd>{{ $bill->place }}</dd>@else<dt>Project</dt><dd>{{ $bill->place }}</dd>@endif
                    <dt>For</dt><dd>{{ $bill->category ?: '-' }}</dd>
                    <dt>Bill number</dt><dd>{{ $bill->bill_number ?: '-' }}</dd>
                    <dt>Date</dt><dd>{{ $bill->bill_date->format('d M Y') }}</dd>
                    <dt>Pay by</dt><dd>@include('accounts._pay_by'){{ ! $bill->pay_by_chosen && $bill->vendor?->credit_days ? ' ('.$bill->vendor->credit_days.' days credit)' : '' }}</dd>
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

            @if($odoo)
                <p class="text-sm text-gray-700">Brought in from Odoo: <a href="{{ route('accounts.odoo.show', $odoo) }}" class="font-semibold text-accent hover:underline">{{ $odoo->title }}</a>. To correct it, undo it there and move it again.</p>
            @endif

            <section class="panel">
                <h2 class="panel-title">Payments</h2>
                @if($bill->lines->isEmpty())
                    <p class="text-sm text-gray-600">{{ $odoo && $bill->paid_amount != 0 ? rupees($bill->paid_amount).' was paid while Odoo was used. Those payments are in Odoo History.' : 'Nothing paid yet.' }}</p>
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
                    @elseif($open && $bill->approval !== 'Not needed' && $bill->balance > 0)
                        <div class="flex justify-between gap-2"><dt>{{ $waits || $bill->kind === 'Vendor bill' ? 'Waits for the CEO' : 'Not approved' }}</dt><dd class="font-semibold">{{ rupees($waits ? $bill->to_release : $bill->not_approved) }}</dd></div>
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

            @if($manage && $bill->balance > 0 && in_array($bill->status, ['Open', 'To check'], true))
                <section class="panel">
                    <h2 class="panel-title">Pay by<p>The latest day {{ $bill->payee_name }} waits. The CEO sees it too.</p></h2>
                    <form method="POST" action="{{ route('accounts.bills.pay-by', $bill) }}" class="flex gap-2">
                        @csrf @method('PATCH')
                        <input type="date" name="pay_by" min="{{ $bill->bill_date->format('Y-m-d') }}" value="{{ old('pay_by', $bill->due_date->format('Y-m-d')) }}" aria-label="Pay by" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm">
                        <button class="btn btn-secondary max-sm:min-h-11">Save</button>
                    </form>
                </section>
            @endif

            @if($bill->status === 'To check' && $manage)
                <section class="panel space-y-3">
                    <h2 class="panel-title">Check this expense</h2>
                    <p class="text-sm text-gray-700">{{ $bill->approval === 'Not needed' ? 'Entered as materials, so it can be paid without the CEO. If it is not for materials, press Edit and correct "What for" first.' : 'Once it is correct, it goes to the CEO for approval.' }}</p>
                    <form method="POST" action="{{ route('accounts.bills.check', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">It is correct</button></form>
                    @include('accounts._reason', ['action' => route('accounts.bills.send-back', $bill), 'button' => 'Send back', 'label' => 'What should be corrected?'])
                </section>
            @endif

            @if($bill->status !== 'Cancelled' && $bill->approval !== 'Not needed')
                <section class="panel space-y-3">
                    <h2 class="panel-title">{{ $bill->kind === 'Vendor bill' ? 'Released by the CEO' : 'CEO approval' }}</h2>
                    @if($bill->urgent_at && $waits)<p class="rounded-md bg-red-50 px-2 py-1.5 text-sm font-semibold text-red-800">Urgent: {{ $bill->urgent_reason }}</p>@endif
                    @if($bill->releases->isNotEmpty())
                        <ul class="space-y-1 text-sm text-gray-800">
                            @foreach($bill->releases->sortBy('id') as $line)<li class="flex justify-between gap-2"><span>{{ $line->created_at->format('d M Y') }}, {{ $line->release->by_call ? 'by phone' : $line->release->creator?->name }}{{ $line->amount < 0 ? ', taken back' : '' }}</span><span class="whitespace-nowrap font-semibold">{{ rupees($line->amount) }}</span></li>@endforeach
                        </ul>
                    @endif
                    @if($bill->approval === 'Approved' && $bill->kind === 'Vendor bill' && ! $bill->approved_by_call)
                        @if($bill->approval_note)<p class="text-sm text-gray-700">{{ $bill->approval_note }}</p>@endif
                    @elseif($bill->approval === 'Approved')
                        <p class="text-sm text-green-800">{{ rupees($bill->approved_amount) }} {{ $bill->approved_by_call ? 'approved by phone' : 'approved by '.$bill->approver?->name }}, {{ $bill->approved_at->format('d M Y, h:i A') }}.</p>
                        @if(! $bill->approved_by_call && $bill->approval_note)<p class="rounded-md bg-gold-soft px-2 py-1.5 text-sm font-semibold text-brand">{{ $bill->approval_note }}</p>@endif
                        @if($rest && $manage)
                            <p class="text-sm text-gray-700">{{ rupees($bill->not_approved) }} is not approved. Correct the bill if it is not to be paid, or ask for it.</p>
                            @unless($unconfirmed)<form method="POST" action="{{ route('accounts.bills.ask-again', $bill) }}">@csrf @method('PATCH')<button class="btn btn-secondary w-full max-sm:min-h-11">Ask the CEO for the rest</button></form>@endunless
                        @endif
                        @if($bill->approved_by_call)<p class="text-sm text-gray-700">{{ $bill->approval_note }}{{ $bill->call_confirmed_at ? ' Confirmed by '.$bill->approver?->name.', '.$bill->call_confirmed_at->format('d M Y').'.' : ' Not confirmed by the CEO yet.' }}</p>@endif
                    @elseif($bill->approval === 'Rejected')
                        <p class="text-sm text-red-800">Rejected by {{ $bill->approver?->name }}, {{ $bill->approved_at?->format('d M Y') }}: {{ $bill->approval_note }}</p>
                        @if($manage && $open)<form method="POST" action="{{ route('accounts.bills.ask-again', $bill) }}">@csrf @method('PATCH')<button class="btn btn-secondary w-full">Ask the CEO again</button></form>@endif
                    @elseif($open)
                        <p class="text-sm text-gray-700">The CEO has to {{ $bill->kind === 'Vendor bill' ? 'release' : 'approve' }} it before it is paid.</p>
                    @else
                        <p class="text-sm text-gray-700">It goes to the CEO once the expense is checked.</p>
                    @endif

                    @if($approver && $waits && $bill->kind === 'Vendor bill')
                        <form method="POST" action="{{ route('accounts.releases.store') }}" class="space-y-2">
                            @csrf
                            <input type="hidden" name="left[{{ $bill->id }}]" value="{{ $bill->to_release }}">
                            <label class="block text-sm font-semibold text-brand">Release ₹<input type="number" name="amounts[{{ $bill->id }}]" required step="0.01" min="0.01" max="{{ $bill->to_release }}" value="{{ $bill->to_release }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
                            <button class="btn btn-success w-full min-h-11">Release this amount</button>
                        </form>
                        @if($bill->approval === 'Waiting')@include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'Reject', 'label' => 'Why? The accountant sees this.'])@endif
                    @elseif($approver && $waits)
                        @include('accounts._approve')
                    @endif
                    @if($unconfirmed && $approver)
                        <form method="POST" action="{{ route('accounts.approvals.confirm-call', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">Yes, I approved it by phone</button></form>
                        @include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'I did not approve it', 'label' => 'What is wrong?'])
                    @endif
                    @if($manage && $waits)
                        @if(! $bill->urgent_at)@include('accounts._reason', ['action' => route('accounts.bills.urgent', $bill), 'button' => 'Ask the CEO urgently', 'label' => 'Why is it urgent?', 'tone' => 'btn-secondary'])@endif
                        @include('accounts._reason', ['action' => route('accounts.bills.by-call', $bill), 'button' => 'Approved by phone', 'label' => 'Who approved it, and when?', 'field' => 'note', 'tone' => 'btn-secondary', 'amount' => $bill->to_release])
                    @endif
                </section>
            @endif

            @if($manage && ! $fromReceipt && ! $odoo && $bill->status !== 'Cancelled')
                <section class="panel">@include('accounts._reason', ['action' => route('accounts.bills.cancel', $bill), 'button' => $bill->labour_register_id ? 'Cancel the whole week' : 'Cancel this entry', 'label' => $bill->labour_register_id ? 'What is wrong? The register can then be corrected.' : 'Why is it cancelled?'])</section>
            @endif
        </div>
    </div>
</div>
@endsection
