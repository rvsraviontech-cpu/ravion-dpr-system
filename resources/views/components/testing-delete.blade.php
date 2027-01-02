{{-- Deletes an entry while the modules are tested. The one form for it is in the layout. --}}
@props(['url', 'ask', 'label' => null])
@if(\App\Support\TestingMode::on())
    <button type="submit" form="testing-delete" formaction="{{ $url }}" onclick="return confirm({{ \Illuminate\Support\Js::from($ask) }})" title="Delete" aria-label="{{ strtok($ask, '?') }}"
        {{ $attributes->class($label ? 'btn btn-danger max-sm:min-h-11' : 'action-icon action-icon-danger') }}>@if($label){{ $label }}@else<x-action-icon name="delete" />@endif</button>
@endif
