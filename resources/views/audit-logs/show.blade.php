@extends('layouts.app')

@section('content')

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    Audit Log Details
</h1>

<div class="mb-4">
    <a href="{{ route('audit-logs.index') }}"
       class="text-blue-600 hover:underline">
        ← Back to Audit Trail
    </a>
</div>

<div>

    <dl class="sheet-details mb-6">

        <dt>Date</dt>
        <dd>{{ $auditLog->created_at->format('d-m-Y H:i:s') }}</dd>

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

    </dl>

    <div class="mb-6">
        <strong>Description:</strong>
        <div class="mt-2">
            {{ $auditLog->description ?? '-' }}
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

        <div>
            <h2 class="text-xl font-semibold mb-2">
                Old Values
            </h2>

            <pre class="bg-gray-100 p-4 rounded overflow-auto text-sm">{{ json_encode($auditLog->old_values, JSON_PRETTY_PRINT) }}</pre>
        </div>

        <div>
            <h2 class="text-xl font-semibold mb-2">
                New Values
            </h2>

            <pre class="bg-gray-100 p-4 rounded overflow-auto text-sm">{{ json_encode($auditLog->new_values, JSON_PRETTY_PRINT) }}</pre>
        </div>

    </div>

</div>

@endsection