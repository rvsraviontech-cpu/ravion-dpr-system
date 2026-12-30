<x-guest-layout>
    <h1 class="text-2xl font-bold tracking-tight text-gray-900">
        @auth Log in as someone else @else Log in to Ravion ERP @endauth
    </h1>
    <p class="mb-6 mt-1 text-sm text-gray-500">Site progress, labour and materials.</p>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1 block w-full !rounded-lg py-3 text-base" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4" x-data="{ shown: false }">
            <x-input-label for="password" :value="__('Password')" />

            <div class="relative mt-1">
                <x-text-input id="password" class="block w-full !rounded-lg py-3 pr-16 text-base"
                                type="password"
                                x-bind:type="shown ? 'text' : 'password'"
                                name="password"
                                required autocomplete="current-password" />

                <button
                    type="button"
                    x-cloak
                    @click="shown = !shown"
                    x-text="shown ? 'Hide' : 'Show'"
                    :aria-label="shown ? 'Hide password' : 'Show password'"
                    class="absolute inset-y-0 right-0 px-4 text-sm font-semibold text-accent"
                >Show</button>
            </div>

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="mt-4 flex items-center justify-between gap-4">
            <label for="remember_me" class="inline-flex shrink-0 items-center py-1">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-accent shadow-sm focus:ring-accent" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>

            <a class="shrink-0 py-1 text-sm text-accent hover:underline" href="{{ route('password.request') }}">
                {{ __('Forgot password?') }}
            </a>
        </div>

        <x-primary-button class="mt-6 w-full !py-3 !text-base">
            {{ __('Log in') }}
        </x-primary-button>
    </form>
</x-guest-layout>
