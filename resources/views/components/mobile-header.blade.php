@php
    $mobileHomeRoute = \App\Support\RoleHome::routeName(auth()->user());

    $mobileHomeUrl = route($mobileHomeRoute);
@endphp

<header class="lg:hidden sticky top-0 z-40 bg-white border-b border-gray-200">

    <div class="flex items-center justify-between gap-2 px-3 py-2">

        {{-- Back / Forward Navigation --}}
        <div class="flex items-center gap-1 shrink-0">

            {{-- Back --}}
            <button
                type="button"
                id="ravion-mobile-back"
                class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-700 active:bg-gray-100"
                aria-label="Go Back"
                title="Back"
            >
                <svg
                    class="w-5 h-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M15 19l-7-7 7-7"
                    />
                </svg>
            </button>

            {{-- Forward --}}
            <button
                type="button"
                id="ravion-mobile-forward"
                class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-700 active:bg-gray-100"
                aria-label="Go Forward"
                title="Forward"
            >
                <svg
                    class="w-5 h-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 5l7 7-7 7"
                    />
                </svg>
            </button>

        </div>

        {{-- App / User --}}
        <div class="min-w-0 flex-1 px-1">

            <div class="text-sm font-bold text-[#0F2A52] truncate">
                Ravion DPR
            </div>

            @auth
                <div class="text-[11px] text-gray-500 truncate">
                    {{ auth()->user()->name }}
                </div>
            @endauth

        </div>

        {{-- Home / Notifications / Log out --}}
        <div class="flex items-center gap-1 shrink-0">

            {{-- Dashboard --}}
            <a
                href="{{ $mobileHomeUrl }}"
                class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200 bg-white text-gray-700 active:bg-gray-100"
                aria-label="Dashboard"
                title="Dashboard"
            >
                <svg
                    class="w-5 h-5"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10"
                    />
                </svg>
            </a>

            @auth
                @include('notifications.bell')

                {{-- Asks first, so an accidental tap does not close a half-filled form. --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button
                        type="button"
                        @click="open = !open"
                        :aria-expanded="open"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-red-200 bg-white text-red-700 active:bg-red-50"
                        aria-label="Log out"
                        title="Log out"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 16l4-4-4-4M19 12H9M13 5V4a1 1 0 00-1-1H6a2 2 0 00-2 2v14a2 2 0 002 2h6a1 1 0 001-1v-1"/>
                        </svg>
                    </button>

                    <div
                        x-show="open"
                        x-cloak
                        class="absolute right-0 mt-2 w-60 rounded-xl border border-gray-200 bg-white p-4 shadow-lg"
                    >
                        <p class="text-xs text-gray-500">Logged in as</p>
                        <p class="break-words text-sm font-semibold text-gray-900">{{ auth()->user()->name }}</p>
                        @if(auth()->user()->role?->name)
                            <p class="text-xs text-gray-500">{{ auth()->user()->role->name }}</p>
                        @endif

                        <form method="POST" action="{{ route('logout') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="btn btn-danger w-full !py-2.5">Log out</button>
                        </form>
                    </div>
                </div>
            @endauth

        </div>

    </div>

</header>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const backButton = document.getElementById('ravion-mobile-back');
        const forwardButton = document.getElementById('ravion-mobile-forward');

        const homeUrl = @json($mobileHomeUrl);

        if (backButton) {
            backButton.addEventListener('click', function () {
                /*
                 * In an installed PWA there may be no previous page,
                 * especially when the application was launched directly
                 * from the home-screen icon.
                 */
                if (window.history.length > 1) {
                    window.history.back();
                    return;
                }

                window.location.href = homeUrl;
            });
        }

        if (forwardButton) {
            forwardButton.addEventListener('click', function () {
                window.history.forward();
            });
        }
    });
</script>