<div class="overflow-x-auto">
    <table class="sheet">
        <thead><tr><th>Name</th><th class="sheet-num">Days</th><th class="sheet-num">Day rate</th><th class="sheet-num">Overtime</th><th class="sheet-num">Amount</th></tr></thead>
        <tbody>
            @foreach($people as $person)
                <tr>
                    <td>{{ $person['name'] }} @include('accounts.contractors._days', ['rows' => $person['rows']])</td>
                    <td class="sheet-num">{{ formatQuantity($person['days']) }}</td>
                    <td class="sheet-num whitespace-nowrap">{{ $person['rates'] ? collect($person['rates'])->map(fn ($rate) => rupees($rate))->implode(', ') : '-' }}</td>
                    <td class="sheet-num whitespace-nowrap">{{ $person['hours'] > 0 ? formatQuantity($person['hours']).' h' : '-' }}</td>
                    <td class="sheet-num whitespace-nowrap">{{ rupees($person['amount']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
