@props([
    'title' => null,
    'subtitle' => null,
    'padding' => true,
    // Flat: no frame or padding, for content that is already a ruled sheet.
    'flat' => false,
])

@if($flat)
<div {{ $attributes }}>
    @if($title)
        <h2 class="sheet-title">{{ $title }}</h2>
    @endif

    {{ $slot }}
</div>
@else
<div {{ $attributes->merge(['class' => 'bg-white border border-gray-200 rounded-xl shadow-sm']) }}>
    @if($title || $subtitle)
        <div class="px-5 py-4 border-b border-gray-200">
            @if($title)
                <h2 class="text-lg font-semibold text-gray-900">
                    {{ $title }}
                </h2>
            @endif

            @if($subtitle)
                <p class="text-sm text-gray-500 mt-1">
                    {{ $subtitle }}
                </p>
            @endif
        </div>
    @endif

    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>
</div>
@endif
