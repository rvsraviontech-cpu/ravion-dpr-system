@extends('layouts.app')

@section('content')

<div class="flex justify-between items-center mb-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">Unit Masters</h1>
        <p class="text-gray-500 mt-1">
            Manage standard units used across DPR, BOQ, materials, billing and reports.
        </p>
    </div>

    <button onclick="document.getElementById('addModal').classList.remove('hidden')"
            class="px-5 py-3 rounded bg-brand text-white hover:bg-brand-hover">
        + Add Unit
    </button>

</div>

@if(session('success'))
    <div class="bg-green-100 text-green-700 p-4 rounded mb-6">
        {{ session('success') }}
    </div>
@endif

<div class="bg-white rounded shadow p-5 mb-6">

    <form method="GET">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">

            <div>
                <label class="font-semibold block mb-2">Search</label>
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Name / Code / Symbol"
                       class="border rounded p-3 w-full">
            </div>

            <div>
                <label class="font-semibold block mb-2">Unit Type</label>
                <select name="unit_type" class="border rounded p-3 w-full">
                    <option value="">All Types</option>
                    @foreach($unitTypes as $type)
                        <option value="{{ $type }}" {{ request('unit_type') == $type ? 'selected' : '' }}>
                            {{ $type }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="font-semibold block mb-2">Status</label>
                <select name="status" class="border rounded p-3 w-full">
                    <option value="">All</option>
                    <option value="1" {{ request('status') === '1' ? 'selected':'' }}>Active</option>
                    <option value="0" {{ request('status') === '0' ? 'selected':'' }}>Inactive</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button class="px-5 py-3 rounded bg-brand text-white hover:bg-brand-hover">Filter</button>
                <a href="{{ route('unit-masters.index') }}"
                   class="px-5 py-3 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Clear</a>
            </div>

        </div>
    </form>

</div>

<div class="bg-white rounded shadow overflow-hidden">

    <table class="table-sticky-actions w-full text-sm">

        <thead class="bg-gray-100">
            <tr>
                <th class="p-4 text-left">#</th>
                <th class="p-4 text-left">Unit</th>
                <th class="p-4 text-left">Code</th>
                <th class="p-4 text-left">Symbol</th>
                <th class="p-4 text-left">Type</th>
                <th class="p-4 text-center">Decimal</th>
                <th class="p-4 text-center">Status</th>
                <th class="p-4 text-center">Actions</th>
            </tr>
        </thead>

        <tbody>
            @forelse($units as $unit)
                <tr class="border-b hover:bg-gray-50">

                    <td class="p-4">
                        {{ $loop->iteration + ($units->currentPage()-1)*$units->perPage() }}
                    </td>

                    <td class="p-4 font-semibold">
                        {{ $unit->unit_name }}
                    </td>

                    <td class="p-4">
                        {{ $unit->unit_code }}
                    </td>

                    <td class="p-4">
                        {{ $unit->symbol }}
                    </td>

                    <td class="p-4">
                        {{ $unit->unit_type }}
                    </td>

                    <td class="p-4 text-center">
                        {{ $unit->decimal_allowed ? 'Yes' : 'No' }}
                    </td>

                    <td class="p-4 text-center">
                        @if($unit->is_active)
                            <span class="bg-green-100 text-green-700 px-3 py-1 rounded">Active</span>
                        @else
                            <span class="bg-red-100 text-red-700 px-3 py-1 rounded">Inactive</span>
                        @endif
                    </td>

                    <td class="p-4 text-center">
                        <a href="{{ route('unit-masters.edit', $unit) }}"
                           class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            Edit
                        </a>

                        <form action="{{ route('unit-masters.toggle-status', $unit) }}"
                              method="POST"
                              class="inline">
                            @csrf
                            @method('PATCH')

                            <button onclick="return confirm('Change unit status?')"
                                    class="ml-2 px-4 py-2 rounded {{ $unit->is_active ? 'border border-red-200 bg-white text-red-700 hover:bg-red-50' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }}">
                                {{ $unit->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                    </td>

                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center p-10 text-gray-500">
                        No Units Found
                    </td>
                </tr>
            @endforelse
        </tbody>

    </table>

    <div class="p-4">
        {{ $units->links() }}
    </div>

</div>

<div id="addModal"
     class="fixed inset-0 bg-black bg-opacity-40 hidden flex justify-center items-center z-50">

    <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl">

        <form method="POST" action="{{ route('unit-masters.store') }}">
            @csrf

            <div class="px-6 py-4 border-b">
                <h2 class="text-2xl font-bold">Add Unit</h2>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">

                <div>
                    <label class="font-semibold">Unit Name</label>
                    <input type="text" name="unit_name" class="border rounded w-full p-3" required>
                </div>

                <div>
                    <label class="font-semibold">Unit Code</label>
                    <input type="text" name="unit_code" class="border rounded w-full p-3">
                </div>

                <div>
                    <label class="font-semibold">Symbol</label>
                    <input type="text" name="symbol" class="border rounded w-full p-3" placeholder="Sqft / Kg / Nos">
                </div>

                <div>
                    <label class="font-semibold">Unit Type</label>
                    <select name="unit_type" class="border rounded w-full p-3">
                        <option value="">Select Type</option>
                        @foreach($unitTypes as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="decimal_allowed" value="1" checked>
                        <span class="font-semibold">Decimal Allowed</span>
                    </label>
                </div>

                <div class="md:col-span-2">
                    <label class="font-semibold">Remarks</label>
                    <textarea name="remarks" rows="3" class="border rounded w-full p-3"></textarea>
                </div>

            </div>

            <div class="border-t px-6 py-4 flex justify-end gap-3">
                <button type="button"
                        onclick="document.getElementById('addModal').classList.add('hidden')"
                        class="px-5 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Cancel
                </button>

                <button class="px-5 py-2 rounded bg-brand text-white hover:bg-brand-hover">
                    Save
                </button>
            </div>

        </form>

    </div>

</div>

@endsection