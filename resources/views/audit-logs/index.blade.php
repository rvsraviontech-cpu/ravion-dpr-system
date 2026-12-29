@extends('layouts.app')

@section('content')

<x-rds.page-header
    title="Audit Trail"
    subtitle="Who did what, and when. Newest first."
/>

<form
    method="GET"
    action="{{ route('audit-logs.index') }}"
    class="mb-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm"
>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">

        <x-rds.input name="from_date" label="From Date" type="date" :value="request('from_date')" />

        <x-rds.input name="to_date" label="To Date" type="date" :value="request('to_date')" />

        <x-rds.select name="user_id" label="User">
            <option value="">All Users</option>
            @foreach($users as $user)
                <option value="{{ $user->id }}" @selected((string) request('user_id') === (string) $user->id)>
                    {{ $user->name }}
                </option>
            @endforeach
        </x-rds.select>

        <x-rds.select name="module" label="Module">
            <option value="">All Modules</option>
            @foreach($modules as $module)
                <option value="{{ $module }}" @selected((string) request('module') === (string) $module)>
                    {{ $module }}
                </option>
            @endforeach
        </x-rds.select>

        <x-rds.select name="action" label="Action">
            <option value="">All Actions</option>
            @foreach($actions as $action)
                <option value="{{ $action }}" @selected((string) request('action') === (string) $action)>
                    {{ $action }}
                </option>
            @endforeach
        </x-rds.select>

    </div>

    <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:justify-end">
        <x-rds.button href="{{ route('audit-logs.index') }}" variant="secondary" class="!px-4 !py-2 !text-sm">
            Reset
        </x-rds.button>

        <x-rds.button type="submit" variant="primary" class="!px-4 !py-2 !text-sm">
            Filter
        </x-rds.button>
    </div>
</form>

<x-rds.card :padding="false">

    <div class="overflow-x-auto">

        <table class="table-sticky-actions w-full min-w-[1000px] border-collapse text-left text-sm">

            <thead class="bg-gray-50">
                <tr>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600">Date</th>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600">User</th>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600">Module</th>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600">Action</th>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600">Description</th>
                    <th class="border-b border-gray-200 px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-gray-600 text-center">Details</th>
                </tr>
            </thead>

            <tbody class="bg-white">

                @forelse($auditLogs as $log)

                    <tr class="transition hover:bg-gray-50">

                        <td class="border-b border-gray-100 px-3 py-2 whitespace-nowrap text-gray-700">
                            {{ $log->created_at->format('d M Y, h:i A') }}
                        </td>

                        <td class="border-b border-gray-100 px-3 py-2 whitespace-nowrap font-medium text-gray-900">
                            {{ $log->user?->name ?? 'System' }}
                        </td>

                        <td class="border-b border-gray-100 px-3 py-2 whitespace-nowrap text-gray-700">
                            {{ $log->module }}
                        </td>

                        <td class="border-b border-gray-100 px-3 py-2 text-gray-700">
                            {{ $log->action }}
                        </td>

                        <td class="border-b border-gray-100 px-3 py-2 text-gray-700">
                            {{ $log->description }}
                        </td>

                        <td class="border-b border-gray-100 px-3 py-2 text-center">
                            <a href="{{ route('audit-logs.show', $log) }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-sm text-gray-500">
                            No audit entries found.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    @if($auditLogs->hasPages())
        <div class="border-t border-gray-200 px-4 py-3">
            {{ $auditLogs->links() }}
        </div>
    @endif

</x-rds.card>

@endsection
