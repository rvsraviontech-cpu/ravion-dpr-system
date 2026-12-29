@props([
    'show' => null,
    'edit' => null,
    'toggle' => null,
    'active' => true,
])

<div class="inline-flex items-center gap-1.5">
    @if($show)
        <a href="{{ $show }}" class="action-icon" title="View" aria-label="View"><x-action-icon name="view" /></a>
    @endif

    @if($edit)
        <a href="{{ $edit }}" class="action-icon" title="Edit" aria-label="Edit"><x-action-icon name="edit" /></a>
    @endif

    @if($toggle)
        <form action="{{ $toggle }}" method="POST">
            @csrf
            @method('DELETE')

            <button type="submit" onclick="return confirm('Change status?')"
                    class="btn !px-2.5 !py-1.5 !text-xs {{ $active ? 'btn-danger' : 'btn-secondary' }}">
                {{ $active ? 'Deactivate' : 'Activate' }}
            </button>
        </form>
    @endif
</div>
