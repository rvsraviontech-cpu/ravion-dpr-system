@extends('layouts.app')

@section('content')
@php $groups = \App\Services\ProjectCostService::GROUPS; @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero">
        <h1>Project Cost</h1>
        <p class="mt-1 text-sm text-blue-100">{{ rupees($rows->sum('total')) }} from {{ date('d M Y', strtotime($from)) }} to {{ date('d M Y', strtotime($to)) }}. Verified bills count, paid or not. Advances do not.</p>
    </div>

    @include('accounts._messages')

    <section class="panel">
        @include('accounts.costs._period')

        <div class="mt-4 space-y-2 sm:hidden">
            @foreach($rows as $row)
                <a href="{{ route('accounts.costs.show', [$row['project']?->id ?? 0, 'from' => $from, 'to' => $to]) }}" class="block rounded-lg border border-blue-200 p-3 text-sm">
                    <span class="flex items-start justify-between gap-3 font-semibold text-brand"><span class="min-w-0">{{ $row['project']?->project_name ?? 'Head Office' }}</span><span class="whitespace-nowrap">{{ rupees($row['total']) }}</span></span>
                    <span class="mt-1 block text-xs text-gray-600">{{ collect($groups)->filter(fn ($label, $group) => $row[$group] != 0)->map(fn ($label, $group) => $label.' '.rupees($row[$group]))->implode(' · ') ?: 'No costs yet' }}</span>
                </a>
            @endforeach
        </div>

        <div class="mt-4 hidden overflow-x-auto sm:block">
            <table class="sheet">
                <thead><tr><th>Project</th>@foreach($groups as $label)<th class="sheet-num">{{ $label }}</th>@endforeach<th class="sheet-num">Total cost</th><th class="sheet-num">Contract value</th><th class="sheet-num">Used</th></tr></thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td><a href="{{ route('accounts.costs.show', [$row['project']?->id ?? 0, 'from' => $from, 'to' => $to]) }}" class="font-semibold text-accent hover:underline">{{ $row['project']?->project_name ?? 'Head Office' }}</a></td>
                            @foreach($groups as $group => $label)<td class="sheet-num whitespace-nowrap">{{ $row[$group] != 0 ? rupees($row[$group]) : '-' }}</td>@endforeach
                            <td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($row['total']) }}</td>
                            <td class="sheet-num whitespace-nowrap">{{ $row['contract'] > 0 ? rupees($row['contract']) : '-' }}</td>
                            <td class="sheet-num">{{ $row['contract'] > 0 ? round($row['total'] * 100 / $row['contract'], 1).'%' : '-' }}</td>
                        </tr>
                    @endforeach
                    <tr class="font-semibold"><td>Total</td>@foreach($groups as $group => $label)<td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum($group)) }}</td>@endforeach<td class="sheet-num whitespace-nowrap">{{ rupees($rows->sum('total')) }}</td><td></td><td></td></tr>
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
