@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $accounts = $user->hasPermission('accounts.manage');
    $manage = $user->hasPermission('contractor_jobs.manage');
    $approve = $user->hasPermission('contractor_jobs.approve');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $contractor->contractor_name }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ (float) $contractor->hold_percent ? (float) $contractor->hold_percent.'% held back until the work is approved' : 'Paid in full, nothing held back' }}{{ (float) $contractor->commission_percent ? '. Commission '.(float) $contractor->commission_percent.'% on labour' : '' }}.</p>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            @if($manage)<a href="{{ route('accounts.contractors.jobs.create', ['contractor' => $contractor->id]) }}" class="btn btn-primary max-sm:min-h-11">Add work</a>@endif
            <a href="{{ route('accounts.contractors.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        @foreach($totals as $label => $amount)
            <div class="panel"><span class="block text-xs font-semibold text-gray-600">{{ $label }}</span><span class="mt-1 block text-lg font-bold text-brand">{{ rupees($amount) }}</span></div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <section class="panel">
                <h2 class="panel-title">Labour days to bill<p>Approved attendance that is on no bill yet.</p></h2>
                @if($unbilled->isEmpty())
                    <p class="text-sm text-gray-600">None. All approved days are billed.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Project</th><th>Dates</th><th class="sheet-num">Days</th>@if($accounts)<th></th>@endif</tr></thead>
                            <tbody>
                                @foreach($unbilled as $row)
                                    <tr>
                                        <td>{{ $row->project_name }}</td>
                                        <td><span class="whitespace-nowrap">{{ date('d M', strtotime($row->first_day)) }}</span> to <span class="whitespace-nowrap">{{ date('d M Y', strtotime($row->last_day)) }}</span></td>
                                        <td class="sheet-num">{{ $row->days }}</td>
                                        @if($accounts)<td class="whitespace-nowrap"><a href="{{ route('accounts.contractors.attendance', [$contractor, 'project_id' => $row->project_id]) }}" class="font-semibold text-accent hover:underline">Make the bill</a></td>@endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="panel">
                <h2 class="panel-title">Work by stages or quantity<p>For a fixed contract or measured work. Labour paid by days does not need it.</p></h2>
                @if($jobs->isEmpty())
                    <p class="text-sm text-gray-600">None yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Work</th><th class="max-sm:hidden">Project</th><th class="sheet-num max-sm:hidden">Agreed</th><th class="sheet-num">Approved</th><th class="sheet-num">Billed</th></tr></thead>
                            <tbody>
                                @foreach($jobs as $job)
                                    <tr>
                                        <td><a href="{{ route('accounts.contractors.jobs.show', $job) }}" class="font-semibold text-accent hover:underline">{{ $job->name }}</a><div class="text-xs text-gray-600">{{ $job->kind }}{{ $job->status === 'Closed' ? ', closed' : '' }}</div></td>
                                        <td class="max-sm:hidden">{{ $job->project?->project_name }}</td>
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ rupees($job->items->sum('amount')) }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($job->items->sum(fn ($item) => $item->approved_quantity * $item->rate)) }}</td>
                                        <td class="sheet-num whitespace-nowrap">{{ rupees($job->items->sum(fn ($item) => $item->billedLines->sum('amount'))) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="panel">
                <h2 class="panel-title">Bills and advances</h2>
                @if($bills->isEmpty())
                    <p class="text-sm text-gray-600">None yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Number</th><th>For</th><th class="max-sm:hidden">Date</th><th class="sheet-num max-sm:hidden">Amount</th><th class="sheet-num">Left to pay</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach($bills as $bill)
                                    <tr>
                                        <td class="whitespace-nowrap">@if($user->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->number }}</a>@else{{ $bill->number }}@endif</td>
                                        <td>{{ $bill->kind === 'Contractor advance' ? 'Advance' : ($bill->description ?: $bill->category ?: $bill->kind) }}<div class="text-xs text-gray-600">{{ $bill->place }}</div></td>
                                        <td class="whitespace-nowrap max-sm:hidden">{{ $bill->bill_date->format('d M Y') }}</td>
                                        <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ rupees($bill->amount) }}</td>
                                        <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($bill->status === 'Cancelled' ? 0 : $bill->balance) }}</td>
                                        <td>@include('accounts._state', ['state' => $bill->state])
                                            @if($bill->status === 'Open' && $bill->held_amount > 0)
                                                <div class="mt-1 text-xs text-gray-700">{{ rupees($bill->held_amount) }} held back</div>
                                                @if($approve)<form method="POST" action="{{ route('accounts.contractors.release', $bill) }}" onsubmit="return confirm('Release {{ rupees($bill->held_amount) }}? It can then be paid.')">@csrf @method('PATCH')<button class="text-xs font-semibold text-accent hover:underline max-sm:min-h-11">Release it</button></form>@endif
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="space-y-5">
            <section class="panel">
                <h2 class="panel-title">Terms</h2>
                @if($manage)
                    <form method="POST" action="{{ route('accounts.contractors.terms', $contractor) }}" class="space-y-3">
                        @csrf @method('PATCH')
                        <label class="block text-sm font-semibold text-brand">Hold back %
                            <input type="number" name="hold_percent" step="0.01" min="0" max="100" required value="{{ old('hold_percent', (float) $contractor->hold_percent) }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900">
                            <span class="block text-xs font-normal text-gray-600">Kept until the PMO approves the work. 0: pay in full at once.</span>
                        </label>
                        <label class="block text-sm font-semibold text-brand">Commission % on labour
                            <input type="number" name="commission_percent" step="0.01" min="0" max="100" required value="{{ old('commission_percent', (float) $contractor->commission_percent) }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900">
                            <span class="block text-xs font-normal text-gray-600">Added to the wages on a labour bill. 0: none.</span>
                        </label>
                        <button class="btn btn-primary w-full max-sm:min-h-11">Save terms</button>
                    </form>
                @else
                    <dl class="space-y-2 text-sm text-brand"><div class="flex justify-between"><dt>Hold back</dt><dd class="font-semibold">{{ (float) $contractor->hold_percent }}%</dd></div><div class="flex justify-between"><dt>Commission on labour</dt><dd class="font-semibold">{{ (float) $contractor->commission_percent }}%</dd></div></dl>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
