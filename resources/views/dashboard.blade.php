@extends('layouts.app')

@section('content')

@php($sections = \App\Support\Navigation::for(auth()->user()))

<x-rds.page-header
    :title="'Welcome, ' . auth()->user()->name"
    subtitle="Everything you can open in Ravion ERP."
/>

<x-waiting-for-you />

@if($sections === [])
    <x-rds.empty-state
        title="No pages are assigned to your role yet"
        message="Ask an administrator to give your role access."
    />
@endif

<div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
    @foreach($sections as $section)
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="mb-2 text-base font-semibold text-gray-900">{{ $section['title'] }}</h2>

            <ul class="-mx-2">
                @foreach($section['items'] as $item)
                    @continue($item['route'] === 'dashboard')

                    <li>
                        <a href="{{ route($item['route']) }}" class="block rounded-lg px-2 py-2 text-sm text-gray-700 hover:bg-gray-50 hover:text-accent">
                            {{ $item['title'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>

@endsection
