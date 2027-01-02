@extends('layouts.app')

@section('content')
@php
    $field = 'w-full rounded-lg border-blue-300 text-sm';
    $manage = auth()->user()->hasPermission('contractor_jobs.manage');
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div><h1>Contracts</h1><p class="mt-1 text-sm text-blue-100">Work awarded to contractors. Bills stop at the agreed amount.</p></div>
        @if($manage)
            <div class="grid grid-cols-2 gap-2 sm:flex">
                <a href="{{ route('accounts.contracts.create') }}" class="btn btn-primary max-sm:min-h-11">Award a contract</a>
                <a href="{{ route('accounts.contracts.types.index') }}" class="btn btn-secondary max-sm:min-h-11">Contract types</a>
            </div>
        @endif
    </div>

    @include('accounts._messages')

    @if($extras && request('status') !== 'extra')
        <a href="{{ route('accounts.contracts.index', ['status' => 'extra']) }}" class="block rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm font-semibold text-yellow-900 hover:underline">{{ $extras === 1 ? '1 contract has' : $extras.' contracts have' }} extra work waiting for approval</a>
    @endif

    <section class="panel">
        <form method="GET" class="mb-4 grid grid-cols-2 gap-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
            <select name="type" aria-label="Contract type" class="{{ $field }}"><option value="">All types</option>@foreach($types as $type)<option value="{{ $type->id }}" @selected(request('type') == $type->id)>{{ $type->name }}</option>@endforeach</select>
            <select name="project_id" aria-label="Project" class="{{ $field }}"><option value="">All projects</option>@foreach($projects as $id => $name)<option value="{{ $id }}" @selected(request('project_id') == $id)>{{ $name }}</option>@endforeach</select>
            <select name="contractor_id" aria-label="Contractor" class="{{ $field }}"><option value="">All contractors</option>@foreach($contractors as $id => $name)<option value="{{ $id }}" @selected(request('contractor_id') == $id)>{{ $name }}</option>@endforeach</select>
            <select name="status" aria-label="Status" class="{{ $field }}"><option value="">Every status</option>@foreach(['Draft' => 'Draft', 'Open' => 'Awarded', 'Closed' => 'Closed', 'extra' => 'Extra work to approve'] as $value => $text)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $text }}</option>@endforeach</select>
            <button class="btn btn-secondary max-lg:col-span-2">Show</button>
        </form>

        @if($jobs->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No contracts here yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Contract</th><th class="max-sm:hidden">Contractor</th><th class="max-sm:hidden">Project</th><th class="sheet-num">Agreed</th><th class="sheet-num max-sm:hidden">Extra</th><th class="sheet-num max-sm:hidden">Billed</th><th class="sheet-num">Left to bill</th><th class="max-sm:hidden">Status</th></tr></thead>
                    <tbody>
                        @foreach($jobs as $job)
                            <tr>
                                <td><a href="{{ route('accounts.contracts.show', $job) }}" class="font-semibold text-accent hover:underline">{{ $job->number }}</a> {{ $job->name }}
                                    <div class="text-xs text-gray-600">{{ collect([$job->type?->name === $job->name ? null : $job->type?->name, $job->basis])->filter()->implode(', ') }}</div>
                                    <div class="text-xs text-gray-600 sm:hidden">{{ $job->contractor->contractor_name }}, {{ $job->project?->project_name }}<div class="mt-1">@include('accounts.contracts._status')</div></div></td>
                                <td class="max-sm:hidden">{{ $job->contractor->contractor_name }}</td>
                                <td class="max-sm:hidden">{{ $job->project?->project_name }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($job->agreed_amount) }}</td>
                                <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $job->extra_amount > 0 ? rupees($job->extra_amount) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ rupees($job->billed_amount) }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ $job->status === 'Open' ? rupees($job->limit - $job->billed_amount) : '-' }}</td>
                                <td class="max-sm:hidden">@include('accounts.contracts._status')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $jobs->links() }}</div>
        @endif
    </section>
</div>
@endsection
