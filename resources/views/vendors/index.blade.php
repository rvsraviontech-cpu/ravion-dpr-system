@extends('layouts.app')

@section('content')
@php $field = 'w-full rounded-lg border-blue-300 text-sm'; @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div><h1>Vendors</h1><p class="mt-1 text-sm text-blue-100">{{ $counts['All'] }} vendors, {{ $counts['Active'] }} active.</p></div>
        <a href="{{ route('vendors.create') }}" class="btn btn-primary max-sm:min-h-11">Add a vendor</a>
    </div>

    @include('accounts._messages')

    @if($incomplete && ! request()->boolean('missing'))
        <a href="{{ route('vendors.index', ['missing' => 1, 'status' => 1]) }}" class="block rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm font-semibold text-yellow-900 hover:underline">{{ $incomplete === 1 ? '1 active vendor has' : $incomplete.' active vendors have' }} details missing. Fill them in one by one.</a>
    @endif

    <section class="panel">
        <form method="GET" class="mb-4 grid grid-cols-2 gap-2 lg:grid-cols-[2fr_1.5fr_1fr_1.2fr_auto_auto]">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name, contact, mobile or GST" aria-label="Search" class="{{ $field }} max-lg:col-span-2">
            <select name="material_category_id" aria-label="Material" class="{{ $field }}"><option value="">All materials</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('material_category_id') == $category->id)>{{ $category->category_name }}</option>@endforeach</select>
            <select name="status" aria-label="Status" class="{{ $field }}"><option value="">All</option><option value="1" @selected(request('status') === '1')>Active</option><option value="0" @selected(request('status') === '0')>Inactive</option></select>
            <select name="missing" aria-label="Details" class="{{ $field }} max-lg:col-span-2"><option value="">All details</option><option value="1" @selected(request()->boolean('missing'))>Something missing</option></select>
            <button class="btn btn-secondary">Search</button>
            <a href="{{ route('vendors.index') }}" class="btn btn-secondary">Clear</a>
        </form>

        @if($vendors->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">No vendor found.</p>
        @else
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Vendor</th><th class="max-sm:hidden">Material</th><th class="max-sm:hidden">Contact</th><th class="max-sm:hidden">GST number</th><th class="sheet-num max-sm:hidden">Credit days</th><th>Missing</th><th></th></tr></thead>
                    <tbody>
                        @foreach($vendors as $vendor)
                            <tr>
                                <td><span class="font-semibold text-brand">{{ $vendor->vendor_name }}</span>@unless($vendor->is_active) <span class="text-xs font-semibold text-red-700">Inactive</span>@endunless<div class="text-xs text-gray-600">{{ $vendor->vendor_code }}<span class="sm:hidden"> {{ $vendor->mobile }}</span></div></td>
                                <td class="max-sm:hidden">{{ $vendor->category?->category_name ?? '-' }}</td>
                                <td class="max-sm:hidden">{{ $vendor->contact_person ?: '-' }}<div class="text-xs text-gray-600">{{ $vendor->mobile }}</div></td>
                                <td class="max-sm:hidden">{{ $vendor->no_gst ? 'Has none' : ($vendor->gst_number ?: '-') }}</td>
                                <td class="sheet-num max-sm:hidden">{{ $vendor->credit_days }}</td>
                                <td>@if($vendor->missing)<span class="text-xs font-semibold text-amber-800">{{ implode(', ', $vendor->missing) }}</span>@else<span class="text-xs font-semibold text-green-800">Complete</span>@endif</td>
                                <td class="whitespace-nowrap">
                                    <a href="{{ route('vendors.edit', $vendor) }}" class="action-icon" title="Edit" aria-label="Edit {{ $vendor->vendor_name }}"><x-action-icon name="edit" /></a>
                                    <form action="{{ route('vendors.toggle-status', $vendor) }}" method="POST" class="inline max-sm:hidden" onsubmit="return confirm('Change the status of this vendor?')">@csrf @method('PATCH')<button class="ml-2 text-xs font-semibold {{ $vendor->is_active ? 'text-red-700' : 'text-accent' }} hover:underline">{{ $vendor->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $vendors->links() }}</div>
        @endif
    </section>
</div>
@endsection
