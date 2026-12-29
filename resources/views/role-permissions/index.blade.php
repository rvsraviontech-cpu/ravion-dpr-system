@extends('layouts.app')

@section('content')

<x-rds.page-header title="Role Permissions" subtitle="Choose a role to set which pages and actions its users can open." />

<x-rds.alert />

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @forelse($roles as $role)
        @php($share = $totalPermissions ? round($role->permissions_count / $totalPermissions * 100) : 0)

        <div class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-lg font-bold text-gray-900">{{ $role->name }}</h2>
                <span class="whitespace-nowrap text-sm text-gray-500">{{ $role->users_count }} {{ Str::plural('user', $role->users_count) }}</span>
            </div>

            <p class="mt-3 text-sm text-gray-600">
                <span class="font-semibold text-gray-900">{{ $role->permissions_count }}</span> of {{ $totalPermissions }} permissions
            </p>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100">
                <div class="h-full rounded-full bg-brand" style="width: {{ $share }}%"></div>
            </div>

            @if(auth()->user()->hasPermission('role_permissions.manage'))
                <x-rds.button href="{{ route('role-permissions.edit', $role) }}" variant="secondary" class="mt-5 w-full"
                              aria-label="Set permissions for {{ $role->name }}">Set permissions</x-rds.button>
            @endif
        </div>
    @empty
        <p class="text-gray-500">No roles found.</p>
    @endforelse
</div>

@endsection
