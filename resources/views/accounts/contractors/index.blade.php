@extends('layouts.app')

@section('content')
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero">
        <h1>Contractor Bills</h1>
        <p class="mt-1 text-sm text-blue-100">Labour days to bill, work on contracts, and the money held back.</p>
    </div>

    @include('accounts._messages')

    <section class="panel">
        <form method="GET" class="mb-4 flex gap-2">
            <input type="search" name="search" value="{{ $search }}" placeholder="Contractor" aria-label="Search" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm sm:max-w-sm">
            <button class="btn btn-secondary">Search</button>
        </form>

        @if($rows->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No contractor found.</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($rows as $row)
                    <a href="{{ route('accounts.contractors.show', $row['contractor']) }}" class="block rounded-lg border border-blue-200 p-3">
                        <span class="flex items-start justify-between gap-3 font-semibold text-brand"><span class="min-w-0">{{ $row['contractor']->contractor_name }}</span><span class="whitespace-nowrap">{{ rupees($row['owed']) }}</span></span>
                        <span class="mt-1 block text-xs text-gray-600">{{ collect([$row['days'] ? $row['days'].' labour days to bill' : null, $row['jobs'] ? 'Approved work to bill' : null, $row['held'] > 0 ? rupees($row['held']).' held back' : null, $row['advance'] > 0 ? rupees($row['advance']).' advance left' : null])->filter()->implode(' · ') ?: 'Nothing waiting' }}</span>
                    </a>
                @endforeach
            </div>

            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Contractor</th><th class="sheet-num">Labour days to bill</th><th>Approved work</th><th class="sheet-num">Advance left</th><th class="sheet-num">Held back</th><th class="sheet-num">Owed</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td><a href="{{ route('accounts.contractors.show', $row['contractor']) }}" class="font-semibold text-accent hover:underline">{{ $row['contractor']->contractor_name }}</a></td>
                                <td class="sheet-num">{{ $row['days'] ?: '-' }}</td>
                                <td>{{ $row['jobs'] ? 'Ready to bill' : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ $row['advance'] > 0 ? rupees($row['advance']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap">{{ $row['held'] > 0 ? rupees($row['held']) : '-' }}</td>
                                <td class="sheet-num whitespace-nowrap font-semibold">{{ $row['owed'] > 0 ? rupees($row['owed']) : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
