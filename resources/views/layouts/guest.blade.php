<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0F2A52">

        <title>Ravion ERP</title>

        <link rel="icon" type="image/svg+xml" href="{{ asset('images/ravion-homes-mark.svg') }}">
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        <link rel="apple-touch-icon" href="{{ asset('pwa/icons/apple-touch-icon.png') }}">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white">
        <div class="flex min-h-screen flex-col lg:grid lg:grid-cols-[1.15fr_1fr]" style="min-height: 100dvh;">

            {{-- Building picture: a band on phones, half the screen on a computer. --}}
            <div class="relative h-36 shrink-0 bg-brand sm:h-56 lg:h-auto">
                <picture>
                    <source media="(min-width: 1024px)" srcset="{{ asset('images/login-building.webp') }}">
                    <img src="{{ asset('images/login-building-phone.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                </picture>
                <div class="absolute inset-0 bg-gradient-to-t from-brand via-brand/60 to-brand/10 lg:via-brand/50"></div>

                <div class="absolute inset-x-0 bottom-0 hidden p-12 text-white lg:block xl:p-16">
                    <x-ravion-homes-logo class="w-64 xl:w-72" />
                    <p class="mt-6 max-w-sm text-sm leading-6 text-white/85">
                        Ravion Homes is the construction brand of Ravion Vertex Systems Private Limited.
                    </p>
                </div>
            </div>

            <div class="flex flex-1 flex-col px-6">
                <img
                    src="{{ asset('images/ravion-homes-mark.svg') }}"
                    alt="Ravion Homes"
                    class="relative mx-auto -mt-14 h-28 w-28 rounded-full bg-white p-1 lg:hidden"
                >

                <main class="mx-auto flex w-full max-w-sm flex-1 flex-col pb-8 pt-5 lg:justify-center lg:py-10">
                    @auth
                        <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-gray-800">
                            <p>
                                You are logged in as <span class="font-semibold">{{ auth()->user()->name }}</span>@if(auth()->user()->role?->name) ({{ auth()->user()->role->name }})@endif.
                            </p>

                            <div class="mt-3 flex gap-2">
                                @if(request()->routeIs('login'))
                                    <a href="{{ route('mobile-app.launch') }}" class="btn btn-secondary flex-1">Continue</a>
                                @endif

                                <form method="POST" action="{{ route('logout') }}" class="flex-1">
                                    @csrf
                                    <button type="submit" class="btn btn-danger w-full">Log out</button>
                                </form>
                            </div>
                        </div>
                    @endauth

                    {{ $slot }}
                </main>

                <footer class="pb-6 text-center text-xs leading-5 text-gray-500" style="padding-bottom: calc(1.5rem + env(safe-area-inset-bottom));">
                    <p>© {{ now()->year }} Ravion Vertex Systems Private Limited</p>
                    <p>Developed by <span class="font-semibold text-brand">RAVION <span class="font-normal text-[#E1A00E]" aria-hidden="true">|</span> Tech</span></p>
                </footer>
            </div>
        </div>
    </body>
</html>
