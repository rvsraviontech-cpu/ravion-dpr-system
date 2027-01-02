@extends('layouts.app')

@section('content')
@php
    $manage = auth()->user()->hasPermission('accounts.manage');
    $paid = $payment->status === 'Paid';
    $first = $payment->lines->first()?->bill;
    $numbers = $payment->lines->map(fn ($line) => $line->bill->bill_number)->filter();
    $message = 'Ravion Homes paid '.rupees($payment->amount).' to '.$payment->payee_name.' on '.$payment->paid_on->format('d M Y').' by '.$payment->method
        .($payment->reference ? ', reference '.$payment->reference : '').($numbers->isNotEmpty() ? ', for bill '.$numbers->implode(', ') : '').'.';
    // Opens the chat with the vendor or contractor when a mobile number is known.
    $mobile = substr(preg_replace('/\D/', '', (string) ($first?->vendor?->mobile ?? $first?->contractor?->mobile)), -10);
    $whatsapp = 'https://wa.me/'.(strlen($mobile) === 10 ? '91'.$mobile : '').'?text='.rawurlencode($message);
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3"><h1>{{ $payment->number }}</h1> @include('accounts._state', ['state' => $payment->status])</div>
            <p class="mt-1 text-sm text-blue-100">{{ rupees($payment->amount) }} to {{ $payment->payee_name }}</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if($paid && $payment->method !== \App\Models\AccountPayment::FROM_ADVANCE)
                <button type="button" class="btn btn-primary max-sm:min-h-11"
                        x-data="{ files: [], message: @js($message),
                                  async init() {
                                      if (! navigator.canShare) return;
                                      for (const file of @js($payment->files->map(fn ($file) => ['url' => route('accounts.files.show', $file), 'name' => $file->original_name, 'type' => $file->mime_type])->values())) {
                                          try { this.files.push(new File([await (await fetch(file.url)).blob()], file.name, { type: file.type })) } catch (error) {}
                                      }
                                  },
                                  share() {
                                      const files = Alpine.raw(this.files);
                                      const data = files.length && navigator.canShare?.({ files }) ? { files, text: this.message } : { text: this.message };
                                      if (navigator.share) { navigator.share(data).catch(() => {}) } else { window.open(@js($whatsapp), '_blank', 'noopener') }
                                  } }" @click="share()">Share proof</button>
            @endif
            @if($manage)
                @if($paid && \App\Support\TestingMode::on())<a href="{{ route('accounts.payments.edit', $payment) }}" class="btn btn-secondary max-sm:min-h-11">Edit</a>@endif
                <x-testing-delete label="Delete" :url="route('accounts.payments.destroy', $payment)" :ask="'Delete '.$payment->number.', '.rupees($payment->amount).' to '.$payment->payee_name.'? '.($paid ? 'Its bills are open again.' : '')" />
            @endif
            <a href="{{ route('accounts.payments.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    @if(! $paid)
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Cancelled by {{ $payment->canceller?->name }} on {{ $payment->cancelled_at?->format('d M Y, h:i A') }}: {{ $payment->cancel_reason }}</div>
    @endif

    <section class="panel">
        <h2 class="panel-title">Details</h2>
        <dl class="sheet-details">
            <dt>To</dt><dd>{{ $payment->payee_name }}</dd>
            <dt>Date</dt><dd>{{ $payment->paid_on->format('d M Y') }}</dd>
            <dt>How</dt><dd>{{ $payment->method }}</dd>
            <dt>Paid from</dt><dd>{{ $payment->account?->name ?? '-' }}</dd>
            <dt>Reference</dt><dd>{{ $payment->reference ?: '-' }}</dd>
            <dt>Recorded by</dt><dd>{{ $payment->creator?->name ?? '-' }}, {{ $payment->created_at->format('d M Y') }}</dd>
            @if($payment->note)<dt>Note</dt><dd class="sheet-wide">{{ $payment->note }}</dd>@endif
        </dl>
    </section>

    <section class="panel">
        <h2 class="panel-title">Bills it covers</h2>
        <div class="overflow-x-auto">
            <table class="sheet">
                <thead><tr><th>Bill</th><th>For</th><th>Project</th><th class="sheet-num">Paid here</th><th class="sheet-num">Left on the bill</th></tr></thead>
                <tbody>
                    @foreach($payment->lines as $line)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('accounts.bills.show', $line->bill) }}" class="font-semibold text-accent hover:underline">{{ $line->bill->number }}</a></td>
                            <td>{{ collect([$line->bill->bill_number ? 'Bill '.$line->bill->bill_number : null, $line->bill->category])->filter()->implode(' · ') ?: $line->bill->kind }}</td>
                            <td>{{ $line->bill->place }}</td>
                            <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($line->amount) }}</td>
                            <td class="sheet-num whitespace-nowrap">{{ rupees($line->bill->balance) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if($payment->method !== \App\Models\AccountPayment::FROM_ADVANCE)
        <section class="panel">
            <h2 class="panel-title">Payment proof</h2>
            @if($payment->files->isEmpty())<p class="mb-3 text-sm text-gray-600">No proof yet.</p>@else<div class="mb-3">@include('accounts._files', ['files' => $payment->files])</div>@endif
            @if($manage && $paid)
                <form method="POST" action="{{ route('accounts.payments.files', $payment) }}" enctype="multipart/form-data">@csrf @include('accounts._upload', ['label' => 'Add the UPI screenshot or bank proof', 'send' => true])</form>
            @endif
        </section>
    @endif

    @if($manage && $paid)
        <section class="panel max-w-sm">@include('accounts._reason', ['action' => route('accounts.payments.cancel', $payment), 'button' => 'Cancel this payment', 'label' => 'Why is it cancelled?'])</section>
    @endif
</div>
@endsection
