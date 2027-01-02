{{-- $items, $approve. Agreed work or approved extra work, with what is finished and billed. --}}
<div class="overflow-x-auto">
    <table class="sheet">
        <thead><tr><th>Work</th><th class="sheet-num max-sm:hidden">Agreed</th><th class="sheet-num max-sm:hidden">Rate</th><th class="sheet-num">Amount</th><th>Finished</th><th class="sheet-num max-sm:hidden">Billed</th></tr></thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td>{{ $item->name }}
                        @if(! $item->isLumpSum())<div class="text-xs text-gray-600 sm:hidden">{{ $item->show($item->quantity) }} at {{ rupees($item->rate) }}</div>@endif
                        @if($item->billed_quantity > 0)<div class="text-xs text-gray-600 sm:hidden">{{ $item->show($item->billed_quantity) }} billed</div>@endif
                        @if($item->approver)<div class="text-xs text-gray-600">{{ $item->approver->name }}, {{ $item->approved_at?->format('d M Y') }}</div>@endif</td>
                    <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $item->isLumpSum() ? 'Lump sum' : $item->show($item->quantity) }}</td>
                    <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $item->isLumpSum() ? '-' : rupees($item->rate) }}</td>
                    <td class="sheet-num whitespace-nowrap">{{ rupees($item->amount) }}</td>
                    <td class="whitespace-nowrap">
                        @if($approve)
                            @php $scale = $item->isLumpSum() ? 100 : 1; @endphp
                            <input type="number" form="approve" step="{{ $item->isLumpSum() ? '0.1' : '0.001' }}" min="{{ round($item->billed_quantity * $scale, 3) }}" max="{{ round($item->quantity * $scale, 3) }}" name="approved[{{ $item->id }}]" value="{{ old('approved.'.$item->id, round($item->approved_quantity * $scale, 3)) }}" aria-label="Finished of {{ $item->name }}" class="w-24 rounded-lg border-blue-300 py-1 text-right text-sm"> {{ $item->isLumpSum() ? '%' : $item->unit }}
                        @else
                            {{ $item->show($item->approved_quantity) }}
                        @endif
                    </td>
                    <td class="sheet-num whitespace-nowrap max-sm:hidden">{{ $item->billed_quantity > 0 ? $item->show($item->billed_quantity) : '-' }}</td>
                </tr>
            @endforeach
            <tr><td class="font-semibold">Total</td><td class="max-sm:hidden"></td><td class="max-sm:hidden"></td><td class="sheet-num whitespace-nowrap font-semibold">{{ rupees($items->sum('amount')) }}</td><td></td><td class="max-sm:hidden"></td></tr>
        </tbody>
    </table>
</div>
