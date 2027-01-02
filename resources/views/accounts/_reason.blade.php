{{-- A step that needs a reason: the button opens the field. --}}
<details class="text-sm">
    <summary class="btn {{ $tone ?? 'btn-danger' }} w-full cursor-pointer list-none max-sm:min-h-11">{{ $button }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 space-y-2">
        @csrf
        @method('PATCH')
        <label class="block font-semibold text-brand">{{ $label }}
            <textarea name="{{ $field ?? 'reason' }}" rows="2" maxlength="500" required class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></textarea>
        </label>
        @if($amount ?? 0)
            <label class="block font-semibold text-brand">Amount ₹<input type="number" name="amount" required step="0.01" min="0.01" max="{{ $amount }}" value="{{ $amount }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
        @endif
        <button class="btn btn-primary w-full max-sm:min-h-11">Save</button>
    </form>
</details>
