@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>Payments to Approve</h1>
        <p class="mt-1 text-sm text-blue-100">Bills above {{ rupees(config('accounts.approval_limit')) }}. {{ $waiting->count() }} waiting, {{ rupees($waiting->sum('balance')) }} in all.</p>
    </div>

    @include('accounts._messages')

    @if($vendors > 0)<a href="{{ route('accounts.releases.index') }}" class="block rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm font-semibold text-yellow-900 hover:underline">{{ rupees($vendors) }} of vendor bills waits for you under Release to Vendors</a>@endif

    @if($waiting->isEmpty() && $calls->isEmpty())
        <p class="panel py-10 text-center text-sm text-brand">Nothing is waiting for you.</p>
    @endif

    @foreach([['bills' => $waiting, 'title' => null, 'id' => 'waiting'], ['bills' => $calls, 'title' => 'Approved by phone, please confirm', 'id' => 'calls']] as $group)
        @if($group['bills']->isNotEmpty())
            @if($group['title'])<h2 id="calls" class="scroll-mt-20 text-base font-bold text-brand">{{ $group['title'] }}</h2>@endif
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach($group['bills'] as $bill)
                    <section class="panel flex flex-col">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="font-bold text-brand">{{ $bill->payee_name }}</h3>
                                <p class="text-xs text-gray-600">{{ $bill->kind }} · <a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a></p>
                            </div>
                            <div class="whitespace-nowrap text-right text-xl font-bold text-brand">{{ rupees($group['id'] === 'calls' && $bill->kind === 'Vendor bill' ? $bill->approved_amount : $bill->amount) }}</div>
                        </div>
                        @if($bill->urgent_at && $group['id'] !== 'calls')<p class="mt-2 rounded-md bg-red-50 px-2 py-1.5 text-sm font-semibold text-red-800">Urgent: {{ $bill->urgent_reason }}</p>@endif
                        <dl class="mt-3 space-y-1 text-sm text-gray-800">
                            <div><dt class="inline font-semibold text-brand">Project:</dt> <dd class="inline">{{ $bill->place }}</dd></div>
                            <div><dt class="inline font-semibold text-brand">For:</dt> <dd class="inline">{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->category, $bill->description])->filter()->implode(' · ') ?: '-' }}</dd></div>
                            @if($bill->receipts->isNotEmpty())
                                @php $items = $bill->receipts->flatMap->items; @endphp
                                <div><dt class="inline font-semibold text-brand">Received:</dt> <dd class="inline">{{ $items->take(4)->map(fn ($item) => $item->display_name.' '.formatQuantity($item->accepted_quantity).' '.$item->unit?->unit_code)->implode(', ') }}{{ $items->count() > 4 ? ' and '.($items->count() - 4).' more' : '' }}</dd></div>
                            @endif
                            <div><dt class="inline font-semibold text-brand">Pay by:</dt> <dd class="inline">{{ $bill->due_date->format('d M Y') }}@if($bill->due_date->lt(today())) <span class="font-semibold text-red-700">(overdue)</span>@endif</dd></div>
                            @if((float) $bill->paid_amount > 0)<div><dt class="inline font-semibold text-brand">Already paid:</dt> <dd class="inline">{{ rupees($bill->paid_amount) }}</dd></div>@endif
                            @if($group['id'] === 'calls')<div><dt class="inline font-semibold text-brand">Noted by {{ $bill->approver?->name }}:</dt> <dd class="inline">{{ $bill->approval_note }}</dd></div>@endif
                        </dl>
                        <div class="my-3">@include('accounts._files', ['files' => $bill->files, 'photos' => $bill->receipts->flatMap->photos->where('photo_type', 'Bill / Invoice')])</div>
                        <div class="mt-auto space-y-2">
                            @if($group['id'] === 'calls')
                                <form method="POST" action="{{ route('accounts.approvals.confirm-call', $bill) }}">@csrf @method('PATCH')<button class="btn btn-success w-full min-h-11">Yes, I approved it by phone</button></form>
                                @include('accounts._reason', ['action' => route('accounts.approvals.reject', $bill), 'button' => 'I did not approve it', 'label' => 'What is wrong?'])
                            @else
                                @include('accounts._approve')
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    @endforeach
</div>
@endsection
