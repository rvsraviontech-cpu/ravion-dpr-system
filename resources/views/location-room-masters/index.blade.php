@extends('layouts.app')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    Location Room Masters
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
        Add Location Room Master
    </h2>

    <form method="POST"
          action="{{ route('location-room-masters.store') }}">

        @csrf

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">

            <div>
                <label class="block font-semibold mb-1">Room Name</label>
                <input type="text"
                       name="name"
                       placeholder="Master Bedroom / Kitchen"
                       class="border p-2 rounded w-full"
                       required>
            </div>

            <div>
                <label class="block font-semibold mb-1">Room Type</label>
                <input type="text"
                       name="room_type"
                       placeholder="Bedroom / Kitchen / Toilet"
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
                <th class="p-3 text-left">Room Name</th>
                <th class="p-3 text-left">Room Type</th>
                <th class="p-3 text-left">Status</th>
                <th class="p-3 text-left">Actions</th>
            </tr>
        </thead>

        <tbody>

            @forelse($rooms as $index => $room)

                <tr class="border-t">

                    <td class="p-3">
                        {{ $rooms->firstItem() + $index }}
                    </td>

                    <td class="p-3">
                        {{ $room->name }}
                    </td>

                    <td class="p-3">
                        {{ $room->room_type ?? '-' }}
                    </td>

                    <td class="p-3">
                        @if($room->is_active)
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

                        <a href="{{ route('location-room-masters.edit', $room) }}"
                           class="px-3 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                            Edit
                        </a>

                        <form method="POST"
                              action="{{ route('location-room-masters.toggle-status', $room) }}">
                            @csrf
                            @method('PATCH')

                            <button type="submit"
                                    class="{{ $room->is_active ? 'border border-red-200 bg-white text-red-700 hover:bg-red-50' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' }} px-3 py-1 rounded">
                                {{ $room->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>

                    </td>

                </tr>

            @empty

                <tr>
                    <td colspan="5"
                        class="p-4 text-center text-gray-500">
                        No room masters added.
                    </td>
                </tr>

            @endforelse

        </tbody>

    </table>

</div>

<div class="mt-4">
    {{ $rooms->links() }}
</div>

@endsection