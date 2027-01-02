@php $waiting = \App\Support\WaitingForYou::for(auth()->user()); @endphp
@if($waiting)
    <section {{ $attributes->merge(['class' => 'panel mb-6']) }}>
        <h2 class="panel-title">Waiting for you</h2>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($waiting as $line)
                <a href="{{ $line['url'] }}" class="flex min-h-11 items-center gap-3 rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-brand hover:border-accent hover:bg-brand-soft">
                    <span class="inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-gold px-2 text-sm font-bold">{{ $line['count'] }}</span>
                    {{ $line['label'] }}
                </a>
            @endforeach
        </div>
    </section>
@endif
