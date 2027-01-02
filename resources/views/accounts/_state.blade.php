@php
    $tone = match($state) {
        'Paid' => 'bg-green-100 text-green-800',
        'Overdue', 'Late', 'Rejected by CEO', 'Sent back' => 'bg-red-100 text-red-800',
        'Waiting for CEO', 'Rest not approved', 'To check', 'Held back', 'Enter payment', 'Due', 'Amount missing' => 'bg-yellow-100 text-yellow-800',
        'Cancelled', 'Not complete' => 'bg-gray-200 text-gray-700',
        default => 'bg-blue-100 text-blue-800',
    };
@endphp
<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone }}">{{ $state }}</span>
