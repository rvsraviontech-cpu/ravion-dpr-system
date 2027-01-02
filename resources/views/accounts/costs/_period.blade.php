<form method="GET" class="grid grid-cols-2 items-end gap-3 sm:flex">
    <label class="block text-sm font-semibold text-brand">From<input type="date" name="from" value="{{ $from }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
    <label class="block text-sm font-semibold text-brand">To<input type="date" name="to" value="{{ $to }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
    <button class="btn btn-secondary max-sm:col-span-2 max-sm:min-h-11">Show</button>
</form>
@if($notCounted)
    <p class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">Not in these figures yet:</span> {{ implode(', ', $notCounted) }}.</p>
@endif
