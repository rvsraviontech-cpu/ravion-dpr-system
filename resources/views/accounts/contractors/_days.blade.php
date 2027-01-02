{{-- The dates of one labourer, so that a difference with the contractor's own list can be found. --}}
<details class="mt-0.5 text-xs">
    <summary class="cursor-pointer font-semibold text-accent">{{ count($rows) }} {{ count($rows) === 1 ? 'date' : 'dates' }}</summary>
    <span class="block max-w-xl pt-1 leading-6 text-gray-700">
        @foreach($rows as $row)<span class="mr-1 inline-block whitespace-nowrap rounded bg-brand-soft px-1.5">{{ date('d M', strtotime($row['date'])) }}{{ $row['days'] == 0.5 ? ', half day' : ($row['days'] == 0 ? ', overtime only' : '') }}{{ $row['hours'] > 0 ? ', '.formatQuantity($row['hours']).' h overtime' : '' }}</span>@endforeach
    </span>
</details>
