{{-- Shared error page. It carries its own styles, so it also works while the build is missing. --}}
@php
    // After a server failure the database may be down, so the user is not looked up.
    $canCheckLogin = $code < 500;
    $isClientPortal = request()->is('client', 'client/*');
    $user = $canCheckLogin ? auth($isClientPortal ? 'client' : 'web')->user() : null;

    $homeUrl = $isClientPortal
        ? route('client.projects.index')
        : ($user ? route(\App\Support\RoleHome::routeName($user)) : route('mobile-app.launch'));

    // On their own dashboard, a button back to it would lead to the same page.
    $showHome = $canCheckLogin && $homeUrl !== request()->url();

    // Reasons written for people, such as "You do not have access to this project."
    $reason = $code === 403 ? $exception->getMessage() : '';
    $reason = in_array($reason, ['', 'Forbidden', 'Unauthorized Access', 'This action is unauthorized.'], true) ? '' : $reason;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0F2A52">
    <title>{{ $heading }} · Ravion</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/ravion-homes-mark.svg') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; display: flex; align-items: center; justify-content: center; background: #F8FAFC; color: #1f2937; font-family: "Inter Variable", Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { width: 100%; max-width: 24rem; padding: 1.5rem; text-align: center; }
        img { width: 112px; height: 112px; }
        h1 { margin: 1.25rem 0 .5rem; font-size: 1.375rem; line-height: 1.3; color: #0F2A52; }
        p { margin: 0 0 .75rem; line-height: 1.5; color: #4b5563; }
        .who { margin: 1.25rem 0; padding: .75rem 1rem; border: 1px solid #E5E7EB; border-radius: 12px; background: #fff; font-size: .875rem; overflow-wrap: anywhere; }
        .who strong { color: #111827; }
        form { margin: 0; }
        .button { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 48px; margin-top: .625rem; border: 1px solid #D1D5DB; border-radius: 12px; background: #fff; color: #374151; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .primary { border-color: #0F2A52; background: #0F2A52; color: #fff; }
        .danger { border-color: #FECACA; color: #B91C1C; }
        .button:focus-visible { outline: 2px solid #2563EB; outline-offset: 2px; }
        small { display: block; margin-top: 1.5rem; color: #6B7280; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('images/ravion-homes-mark.svg') }}" alt="Ravion Homes">
    <h1>{{ $heading }}</h1>
    @if($reason !== '')
        <p>{{ $reason }}</p>
    @endif
    <p>{{ $text }}</p>

    @if($user)
        <p class="who">Logged in as <strong>{{ $user->name }}</strong>@if(! $isClientPortal && $user->role?->name) ({{ $user->role->name }})@endif</p>
    @endif

    @if($showHome)
        <a class="button primary" href="{{ $homeUrl }}">{{ $isClientPortal ? 'Go to my projects' : 'Go to my dashboard' }}</a>
    @elseif(! $canCheckLogin)
        <a class="button primary" href="{{ request()->isMethod('GET') ? request()->fullUrl() : $homeUrl }}">Try again</a>
    @endif

    @if($user)
        <form method="POST" action="{{ route($isClientPortal ? 'client.logout' : 'logout') }}">
            @csrf
            <button type="submit" class="button danger">Log out</button>
        </form>
    @elseif($canCheckLogin && ! $isClientPortal)
        {{-- An unknown address does not know who is logged in; the login page does, and offers Log out. --}}
        <a class="button" href="{{ route('login') }}">Log in as someone else</a>
    @endif

    <button type="button" class="button" onclick="history.back()">Go back</button>

    <small>Error {{ $code }}</small>
</main>
</body>
</html>
