{{-- Icon for a row action. The parent link or button carries title and aria-label. --}}
@props(['name'])

<svg {{ $attributes->merge(['class' => 'h-[18px] w-[18px]']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor"
     stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('view')
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
            @break
        @case('edit')
            <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
            @break
        @case('delete')
            <path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5M14 11v5"/>
            @break
        @case('cancel')
            <circle cx="12" cy="12" r="9"/><path d="m5.7 5.7 12.6 12.6"/>
            @break
        @case('pdf')
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M12 11v6"/><path d="m9 14.5 3 3 3-3"/>
            @break
        @case('password')
            <circle cx="8" cy="15" r="4"/><path d="m11 12 8-8"/><path d="m16 7 3 3"/>
            @break
    @endswitch
</svg>
