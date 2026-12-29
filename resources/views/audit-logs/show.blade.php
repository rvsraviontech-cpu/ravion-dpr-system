@extends('layouts.app')

@section('content')

<x-rds.page-header title="Audit Log Details">
    <x-slot:actions>
        <x-rds.button href="{{ route('audit-logs.index') }}" variant="secondary">
            Back
        </x-rds.button>
    </x-slot:actions>
</x-rds.page-header>

<div>

    <dl class="sheet-details mb-6">

        <dt>Date</dt>
        <dd>{{ $auditLog->created_at->format('d M Y, h:i:s A') }}</dd>

        <dt>User</dt>
        <dd>{{ optional($auditLog->user)->name ?? 'System' }}</dd>

        <dt>Module</dt>
        <dd>{{ $auditLog->module }}</dd>

        <dt>Action</dt>
        <dd>{{ $auditLog->action }}</dd>

        <dt>Record Type</dt>
        <dd>{{ $auditLog->record_type ?? '-' }}</dd>

        <dt>Record ID</dt>
        <dd>{{ $auditLog->record_id ?? '-' }}</dd>

        <dt>IP Address</dt>
        <dd>{{ $auditLog->ip_address ?? '-' }}</dd>

        <dt>User Agent</dt>
        <dd>{{ $auditLog->user_agent ?? '-' }}</dd>

        <dt>Description</dt>
        <dd class="sheet-wide">{{ $auditLog->description ?? '-' }}</dd>

    </dl>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

        <div>
            <h2 class="sheet-title">
                Old Values
            </h2>

            <pre class="overflow-auto rounded border border-gray-200 bg-gray-50 p-3 text-xs">{{ json_encode($auditLog->old_values, JSON_PRETTY_PRINT) }}</pre>
        </div>

        <div>
            <h2 class="sheet-title">
                New Values
            </h2>

            <pre class="overflow-auto rounded border border-gray-200 bg-gray-50 p-3 text-xs">{{ json_encode($auditLog->new_values, JSON_PRETTY_PRINT) }}</pre>
        </div>

    </div>

</div>

@endsection
