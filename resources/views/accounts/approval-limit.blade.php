@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>Approval Limit</h1>
        <p class="mt-1 text-sm text-blue-100">Above this amount a bill goes to the CEO before it is paid.</p>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <h2 class="panel-title">Accounts can pay without the CEO up to</h2>
        <form method="POST" action="{{ route('accounts.approval-limit.update') }}" class="flex flex-wrap items-end gap-2">
            @csrf @method('PATCH')
            <label class="min-w-0 flex-1 text-sm font-semibold text-brand sm:max-w-xs">Amount ₹
                <input type="number" name="limit" required step="0.01" min="0" max="10000000" inputmode="decimal" value="{{ old('limit', $limit) }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900">
            </label>
            <button class="btn btn-primary min-h-11">Save</button>
        </form>
        <dl class="sheet-details mt-4">
            <dt>Uses this limit</dt><dd class="sheet-wide">Vendor bills, materials bought by an engineer, auto or hamali on a delivery, and site expenses. The whole bill counts, not each payment.</dd>
            <dt>Always to the CEO</dt><dd class="sheet-wide">Monthly expenses, contractor bills and advances, labour wages, and other money spent by an engineer.</dd>
            <dt>Older bills</dt><dd class="sheet-wide">Nothing changes on bills that are already approved, paid or waiting, unless the bill is changed.</dd>
        </dl>
    </section>

    <section class="panel">
        <h2 class="panel-title">Changes</h2>
        @if($changes->isEmpty())
            <p class="text-sm text-gray-600">Not changed yet.</p>
        @else
            <table class="sheet">
                <thead><tr><th>Date</th><th>Changed by</th><th class="sheet-num">From</th><th class="sheet-num">To</th></tr></thead>
                <tbody>
                    @foreach($changes as $change)
                        <tr><td>{{ $change->created_at->format('d M Y, h:i A') }}</td><td>{{ $change->user?->name ?? '-' }}</td><td class="sheet-num">{{ isset($change->old_values['value']) ? rupees($change->old_values['value']) : '-' }}</td><td class="sheet-num font-semibold">{{ rupees($change->new_values['value'] ?? 0) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
@endsection
