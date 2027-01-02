{{-- What the CEO wrote on the month's expenses. $instructions; $showMonth when they can be of different months. --}}
@php $user = auth()->user(); @endphp
@foreach($instructions as $instruction)
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm">
        <div class="min-w-0 flex-1 basis-60">
            <p class="break-words font-semibold text-brand">{{ $instruction->topic ? $instruction->topic.': ' : '' }}{{ $instruction->text }}</p>
            <p class="text-xs text-gray-600">{{ $instruction->creator?->name }}, {{ $instruction->created_at->format('d M Y') }}{{ ($showMonth ?? false) ? ', on the expenses of '.$instruction->month->format('F Y') : '' }}{{ $instruction->noted_at ? '. Noted by '.$instruction->noter?->name.', '.$instruction->noted_at->format('d M Y') : '' }}</p>
        </div>
        @if(! $instruction->noted_at && $user->hasPermission('accounts.manage') && $instruction->created_by !== $user->id)
            <form method="POST" action="{{ route('accounts.monthly.note', $instruction) }}">@csrf @method('PATCH')<button class="btn btn-secondary max-sm:min-h-11">Noted</button></form>
        @elseif(! $instruction->noted_at && $instruction->created_by === $user->id && $user->hasPermission('accounts.approve'))
            <form method="POST" action="{{ route('accounts.monthly.withdraw', $instruction) }}">@csrf @method('PATCH')<button class="btn btn-secondary max-sm:min-h-11">Take back</button></form>
        @endif
    </div>
@endforeach
