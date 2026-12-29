@props([
    'type' => null,
])

{{-- With content: one notice. Without: the messages of the last action, or nothing. --}}
@php
    $classes = [
        'success' => 'bg-green-50 border-green-200 text-green-800',
        'error' => 'bg-red-50 border-red-200 text-red-800',
        'warning' => 'bg-yellow-50 border-yellow-200 text-yellow-800',
        'info' => 'bg-blue-50 border-blue-200 text-blue-800',
    ];

    $notices = $slot->isNotEmpty()
        ? [$type ?? 'success' => $slot]
        : collect(array_keys($classes))
            ->mapWithKeys(fn ($key) => [$key => session($key)])
            ->filter(fn ($message) => is_string($message) && $message !== '')
            ->all();
@endphp

@foreach($notices as $noticeType => $message)
    <div
        role="{{ $noticeType === 'error' ? 'alert' : 'status' }}"
        {{ $attributes->merge(['class' => 'mb-4 border rounded-lg p-4 text-sm ' . ($classes[$noticeType] ?? $classes['info'])]) }}
    >
        {{ $message }}
    </div>
@endforeach
