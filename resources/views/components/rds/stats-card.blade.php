@props([
    'title',
    'value',
    'description' => null,
    'icon' => null,
    'href' => null,
    'alert' => false,
])

@php($tag = $href ? 'a' : 'div')

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge([
    'class' => 'block rounded-xl border border-gray-200 bg-white p-4 shadow-sm' . ($href ? ' transition-colors hover:border-accent' : '')
]) }}>
    <div class="flex items-start justify-between gap-4">
        <div>
            <p class="text-sm text-gray-500">
                {{ $title }}
            </p>

            <p class="mt-1 text-2xl font-bold {{ $alert && $value ? 'text-red-700' : 'text-gray-900' }}">
                {{ $value }}
            </p>

            @if($description)
                <p class="mt-1 text-xs text-gray-500">
                    {{ $description }}
                </p>
            @endif
        </div>

        @if($icon)
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-gray-100 text-gray-500">
                {!! $icon !!}
            </div>
        @endif
    </div>
</{{ $tag }}>
