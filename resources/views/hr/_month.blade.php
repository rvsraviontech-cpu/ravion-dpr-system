{{-- Month before, month, month after. --}}
<form method="GET" class="flex items-center gap-2 max-sm:w-full">
    <a href="{{ route($route, ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month before">&lsaquo;</a>
    <input type="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Month" onchange="this.form.submit()" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm text-gray-900 max-sm:min-h-11">
    <a href="{{ route($route, ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-secondary max-sm:min-h-11" aria-label="Month after">&rsaquo;</a>
</form>
