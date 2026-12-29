@php($current = \App\Support\Navigation::current())

<header class="flex h-14 items-center justify-between gap-4 border-b border-gray-200 bg-white px-6">
    <div class="flex min-w-0 items-center gap-3">
        <button
            type="button"
            x-data
            @click="
                const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
                localStorage.setItem('ravion.sidebar', collapsed ? 'collapsed' : 'open');
            "
            class="-ml-2 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100"
            aria-label="Show or hide the menu"
            title="Show or hide the menu"
        >
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>

        @if($current)
            <nav class="flex min-w-0 items-center gap-2 text-sm" aria-label="Breadcrumb">
                <span class="shrink-0 text-gray-500">{{ $current['section'] }}</span>
                <span class="text-gray-300" aria-hidden="true">/</span>
                <a href="{{ route($current['route']) }}" class="truncate font-semibold text-gray-900 hover:text-accent">
                    {{ $current['title'] }}
                </a>
            </nav>
        @endif
    </div>

    @auth
        <div class="flex shrink-0 items-center gap-3">
            @include('notifications.bell')

            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button
                    type="button"
                    @click="open = !open"
                    :aria-expanded="open"
                    class="flex items-center gap-2 rounded-lg py-1 pl-1 pr-2 hover:bg-gray-100"
                >
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white">
                        {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <span class="text-left leading-tight">
                        <span class="block text-sm font-semibold text-gray-900">{{ auth()->user()->name }}</span>
                        <span class="block text-xs text-gray-500">{{ auth()->user()->role?->name }}</span>
                    </span>
                    <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    class="absolute right-0 mt-1 w-52 rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
                >
                    <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                        Profile and password
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50">
                            Log out
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endauth
</header>
