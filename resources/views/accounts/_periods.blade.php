{{-- Dates of a report, with the usual choices. Needs $from, $to and $periods; goes inside the filter form. --}}
<label class="block text-sm font-semibold text-brand">From<input type="date" name="from" value="{{ $from }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
<label class="block text-sm font-semibold text-brand">To<input type="date" name="to" value="{{ $to }}" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
<div class="order-last col-span-full flex flex-wrap gap-2 text-sm">
    @foreach($periods as $label => [$start, $end])
        @php $chosen = $from === $start && $to === $end; @endphp
        <a href="{{ request()->fullUrlWithQuery(['from' => $start, 'to' => $end, 'page' => null]) }}" @if($chosen) aria-current="true" @endif
           class="rounded-full border px-3 py-1.5 font-medium {{ $chosen ? 'border-brand bg-brand text-white' : 'border-blue-300 bg-white text-brand hover:bg-brand-soft' }}">{{ $label }}</a>
    @endforeach
</div>
