@php
    $tone = match(true) {
        $entry->state === 'Moved' => 'bg-green-100 text-green-800',
        $entry->state === 'Not needed' => 'bg-gray-200 text-gray-700',
        $entry->state === 'Paid a bill' => 'bg-blue-100 text-blue-800',
        default => 'bg-yellow-100 text-yellow-800',
    };
@endphp
@if($entry->isMovable() || $entry->state !== 'To sort')<span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone }}">{{ $entry->state }}</span>@else<span class="text-xs text-gray-600">Kept</span>@endif
@if($entry->state === 'To sort' && $entry->isPossibleRepeat())<span class="whitespace-nowrap text-xs font-semibold text-red-700">May be a repeat</span>@endif
@if($entry->state === 'To sort' && $entry->isDraft())<span class="whitespace-nowrap text-xs text-gray-600">Draft in Odoo</span>@endif
