{{-- The latest day to pay. It stands out once it is near. --}}
<span class="whitespace-nowrap">{{ $bill->due_date->format('d M Y') }}</span>@if($note = $bill->pay_by_note) <span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $bill->due_date->lte(today()) ? 'bg-red-600 text-white' : 'bg-amber-200 text-amber-900' }}">{{ $note }}</span>@endif
