@extends('layouts.app')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    Location Unit Masters
</h1>

@if(session('success'))
    <div class="bg-green-100 text-green-800 p-4 rounded mb-4">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div class="bg-red-100 text-red-800 p-4 rounded mb-4">
        @foreach($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<div class="bg-white p-6 rounded shadow mb-6">

    <h2 class="text-xl font-bold mb-4">
        Add Location Unit Master
    </h2>

    <form method="POST"
          action="{{ route('location-unit-masters.store') }}">

        @csrf

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">

            <div>
                <label class="block font-semibold mb-1">Unit Name</label>
                <input type="text"
                       name="name"
                       placeholder="Flat 101 / Villa 1"
                       class="border p-2 rounded w-full"
                       required>
            </div>

            <div>
                <label class="block font-semibold mb-1">Type</label>
                <input type="text"
                       name="type"
                       placeholder="Flat / Villa / Office"
                       class="border p-2 rounded w-full">
            </div>

            <div>
                <label class="block font-semibold mb-1">Remarks</label>
                <input type="text"
                       name="remarks"
                       class="border p-2 rounded w-full">
            </div>

            <div class="flex items-end">
                <button type="submit"
                        class="px-4 py-2 rounded w-full bg-brand text-white hover:bg-brand-hover">
                    Add Master
                </button>
            </div>

        </div>

    </form>

</div>

<div class="bg-white rounded shadow overflow-x-auto">

    <table class="table-sticky-actions w-full text-sm">

        <thead class="bg-gray-100">
            <tr>
                <th class="p-3 text-left">#</th>
                <th class="p-3 text-left">Name</th>
                <th class="p-3 text-left">Type</th>
                <th class="p-3 text-left">Status</th>
                <th class="p-3 text-left">Actions</th>
            </tr>
        </thead>

        <tbody>

            @forelse($units as $index => $unit)

                <tr class="border-t">

                    <td class="p-3">
                        {{ $units->firstItem() + $index }}
                    </td>

                    <td class="p-3">
                        {{ $unit->name }}
                    </td>

                    <td class="p-3">
                        {{ $unit->type ?? '-' }}
                    </td>

                    <td class="p-3">
                        @if($unit->is_active)
                            <span class="bg-green-100 text-green-800 px-2 py-1 rounded">
                                Active
                            </span>
                        @else
                            <span class="bg-red-100 text-red-800 px-2 py-1 rounded">
                                Inactive
                            </span>
                        @endif
                    </td>

                    <td class="p-3 flex gap-2">

                        <a href="{{ route('location-unit-masters.edit', $unit) }}"
                           class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            Edit
                        </a>

                        <form method="POST"
                              action="{{ route('location-unit-masters.toggle-status', $unit) }}">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="{{ $unit->is_active ? 'border border-red-200 bg-white text-red-700 hover:bg-red-50' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }} px-3 py-1 rounded">
                                {{ $unit->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>

                    </td>

                </tr>

            @empty

                <tr>
                    <td colspan="5"
                        class="p-4 text-center text-gray-500">
                        No unit masters added.
                    </td>
                </tr>

            @endforelse

        </tbody>

    </table>

</div>

<div class="mt-4">
    {{ $units->links() }}
</div>

@endsection