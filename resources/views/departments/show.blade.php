@extends('layouts.app')

@section('content')

<div class="space-y-5">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">

        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-gray-900">
                    {{ $department->name }}
                </h1>

                @if($department->is_active)
                    <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-semibold text-green-700 ring-1 ring-inset ring-green-600/20">
                        Active
                    </span>
                @else
                    <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600 ring-1 ring-inset ring-gray-500/20">
                        Inactive
                    </span>
                @endif
            </div>

            <div class="mt-1 font-mono text-sm font-semibold text-gray-500">
                {{ $department->code }}
            </div>
        </div>


        <div class="flex flex-wrap gap-2">

            <a href="{{ route('departments.index') }}"
               class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50">
                Back
            </a>

            @if(auth()->user()?->hasPermission('departments.manage'))
                <a href="{{ route('departments.edit', $department->id) }}"
                   class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Edit Department
                </a>
            @endif

        </div>

    </div>


    {{-- Alerts --}}
    @if(session('success'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('success') }}
        </div>
    @endif


    {{-- Overview --}}
    <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">

        <div>

            <div class="sheet-title">
                <h2>
                    Department Details
                </h2>
            </div>

            <dl class="sheet-details">

                <dt>Code</dt>
                <dd>{{ $department->code }}</dd>

                <dt>Name</dt>
                <dd>{{ $department->name }}</dd>

                <dt>Sort Order</dt>
                <dd>{{ $department->sort_order }}</dd>

                <dt>Status</dt>
                <dd>{{ $department->is_active ? 'Active' : 'Inactive' }}</dd>

            </dl>

        </div>


        <div>

            <div class="sheet-title">
                <h2>
                    Usage Summary
                </h2>
            </div>

            <dl class="sheet-details">

                <dt>Designations</dt>
                <dd>{{ $department->designations->count() }}</dd>

                <dt>Users</dt>
                <dd>{{ $department->users->count() }}</dd>

                <dt>Created</dt>
                <dd>{{ $department->created_at?->format('d M Y, h:i A') ?? '—' }}</dd>

                <dt>Updated</dt>
                <dd>{{ $department->updated_at?->format('d M Y, h:i A') ?? '—' }}</dd>

            </dl>

        </div>

    </div>


    {{-- Designations --}}
    <div>

        <div class="sheet-title flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2>
                    Employee Designations
                </h2>

                <p>
                    Designations linked to this department.
                </p>
            </div>

            @if(auth()->user()?->hasPermission('employee_designations.manage'))
                <a href="{{ route('employee-designations.create', ['department_id' => $department->id]) }}"
                   class="text-xs font-semibold text-blue-700 hover:text-blue-800">
                    + Add Designation
                </a>
            @endif
        </div>

        <div class="overflow-x-auto">

            <table class="sheet">

                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Designation</th>
                        <th>Status</th>
                        <th class="sheet-num">Action</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($department->designations as $designation)
                        <tr>
                            <td class="font-mono">
                                {{ $designation->code }}
                            </td>

                            <td>
                                {{ $designation->name }}
                            </td>

                            <td>
                                {{ $designation->is_active ? 'Active' : 'Inactive' }}
                            </td>

                            <td class="sheet-num">
                                <a href="{{ route('employee-designations.show', $designation->id) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4"
                                class="sheet-mid">
                                No designations linked to this department.
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>

        </div>

    </div>


    {{-- Assigned Users --}}
    <div>

        <div class="sheet-title">
            <h2>
                Assigned Users
            </h2>

            <p>
                Users currently mapped to this department.
            </p>
        </div>

        <div class="overflow-x-auto">

            <table class="sheet">

                <thead>
                    <tr>
                        <th>Code</th>
                        <th>User</th>
                        <th>Designation</th>
                        <th>Status</th>
                        <th class="sheet-num">Action</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($department->users as $user)
                        <tr>
                            <td class="font-mono">
                                {{ $user->employee_code ?? '—' }}
                            </td>

                            <td>
                                <div>
                                    {{ $user->name }}
                                </div>

                                <div class="text-xs text-gray-500">
                                    {{ $user->email }}
                                </div>
                            </td>

                            <td>
                                {{ $user->employeeDesignation?->name ?? $user->designation ?? '—' }}
                            </td>

                            <td>
                                {{ $user->account_status }}
                            </td>

                            <td class="sheet-num">
                                <a href="{{ route('users.show', $user->id) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5"
                                class="sheet-mid">
                                No users assigned to this department.
                            </td>
                        </tr>
                    @endforelse

                </tbody>

            </table>

        </div>

    </div>


    {{-- Remarks --}}
    @if($department->remarks)
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 bg-gray-50 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">
                    Remarks
                </h2>
            </div>

            <div class="px-5 py-4 text-sm leading-6 text-gray-700">
                {{ $department->remarks }}
            </div>
        </div>
    @endif


    {{-- Status Action --}}
    @if(auth()->user()?->hasPermission('departments.manage'))
        <div class="flex justify-end">

            @if($department->is_active)
                <form method="POST"
                      action="{{ route('departments.deactivate', $department->id) }}"
                      onsubmit="return confirm('Deactivate this department? Existing user and designation links will be preserved.');">
                    @csrf

                    <button type="submit"
                            class="rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-red-100">
                        Deactivate Department
                    </button>
                </form>
            @else
                <form method="POST"
                      action="{{ route('departments.activate', $department->id) }}"
                      onsubmit="return confirm('Activate this department?');">
                    @csrf

                    <button type="submit"
                            class="rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition bg-green-700 text-white hover:bg-green-800">
                        Activate Department
                    </button>
                </form>
            @endif

        </div>
    @endif

</div>

@endsection
