<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    @php($currentPage = \App\Support\Navigation::current())

    <title>@hasSection('title')@yield('title') · @elseif($currentPage){{ $currentPage['title'] }} · @endif Ravion DPR</title>

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, viewport-fit=cover"
    >

    <meta name="theme-color" content="#0F2A52">

    <meta
        name="description"
        content="Ravion Daily Progress Report & Site Execution"
    >

    <meta name="mobile-web-app-capable" content="yes">

    <meta
        name="apple-mobile-web-app-capable"
        content="yes"
    >

    <meta
        name="apple-mobile-web-app-status-bar-style"
        content="default"
    >

    <meta
        name="apple-mobile-web-app-title"
        content="Ravion DPR"
    >

    <link
        rel="manifest"
        href="{{ asset('manifest.webmanifest') }}"
    >

    <link
        rel="icon"
        type="image/svg+xml"
        href="{{ asset('images/ravion-homes-mark.svg') }}"
    >

    <link
        rel="apple-touch-icon"
        href="{{ asset('pwa/icons/apple-touch-icon.png') }}"
    >

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="ravion-user" content="{{ auth()->id() }}">

    @if(session()->has('success'))
        <meta name="ravion-saved" content="1">
    @endif

    @if(session()->hasOldInput())
        <meta name="ravion-refilled" content="1">
    @endif

    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

    <script>
        if (localStorage.getItem('ravion.sidebar') === 'collapsed') {
            document.documentElement.classList.add('sidebar-collapsed');
        }
    </script>

    @stack('styles')
</head>

<body
    style="background: {{ config('ravion.theme.page_bg') }};"
    x-data="{ mobileMenuOpen: false }"
    @open-mobile-menu.window="mobileMenuOpen = true"
>

<div class="min-h-screen">

    {{-- Desktop Sidebar --}}
    <div class="hidden lg:block">
        <x-sidebar />
    </div>

    {{-- Mobile Header --}}
    <x-mobile-header />

    {{-- Desktop Topbar --}}
    <div class="app-shell app-topbar sticky top-0 z-20 hidden lg:block">
        <x-topbar />
    </div>

    {{-- A page with a sticky toolbar defines the "sticky" section: a scroll container here would stop it sticking. --}}
    <main class="app-shell min-h-screen {{ $__env->hasSection('sticky') ? 'overflow-x-clip' : 'overflow-x-auto' }} pb-24 lg:px-6 lg:py-6">

        {{-- Mobile Content Padding --}}
        <div class="px-4 py-4 lg:p-0">
            @if(\App\Support\TestingMode::on() && request()->routeIs('accounts.*', 'hr.*', 'material-received.show'))
                <p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900"><span class="font-semibold">Testing mode.</span> Entries can be changed and deleted at any stage. The Audit Trail keeps a record.</p>
                <form id="testing-delete" method="POST" class="hidden">@csrf @method('DELETE')</form>
            @endif
            @yield('content')
        </div>

    </main>

    {{-- Mobile Bottom Navigation --}}
    <x-mobile-bottom-nav />

    {{-- Mobile More Menu --}}
    <div
        x-show="mobileMenuOpen"
        x-cloak
        class="lg:hidden fixed inset-0 z-50"
    >

        <div
            class="absolute inset-0 bg-black/40"
            @click="mobileMenuOpen = false"
        ></div>

        <div
            class="
                absolute
                bottom-0
                left-0
                right-0
                bg-white
                rounded-t-2xl
                shadow-xl
                p-4
                ravion-sheet
            "
            style="padding-bottom: calc(2rem + env(safe-area-inset-bottom));"
        >

            <div class="flex items-center justify-between mb-4">

                <div>
                    <div class="text-lg font-bold text-[#0F2A52]">
                        Site Execution
                    </div>

                    <div class="text-xs text-gray-500">
                        Ravion DPR
                    </div>
                </div>

                <button
                    type="button"
                    @click="mobileMenuOpen = false"
                    class="
                        w-9
                        h-9
                        inline-flex
                        items-center
                        justify-center
                        rounded-lg
                        bg-gray-100
                        text-gray-600
                    "
                >
                    ✕
                </button>

            </div>

            <div class="grid grid-cols-2 gap-3">

                @if(Route::has('dprs.create') && auth()->user()?->hasPermission('dpr.view'))
                    <a
                        href="{{ route('dprs.create') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Create DPR
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Daily progress entry
                        </div>
                    </a>
                @endif

                @if(Route::has('dprs.index') && auth()->user()?->hasPermission('dpr.view'))
                    <a
                        href="{{ route('dprs.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            DPR List
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Open past and returned DPRs
                        </div>
                    </a>
                @endif

                @if(Route::has('labour-attendances.index') && auth()->user()?->hasPermission('labour_attendances.view'))
                    <a
                        href="{{ route('labour-attendances.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Labour Attendance
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Daily attendance
                        </div>
                    </a>
                @endif

                @if(Route::has('work-done.index'))
                    <a
                        href="{{ route('work-done.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Work Done
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Record completed work
                        </div>
                    </a>
                @endif

                @if(Route::has('tomorrow-plans.index') && auth()->user()?->hasPermission('tomorrow_plans.view'))
                    <a
                        href="{{ route('tomorrow-plans.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Tomorrow Plan
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Plan next-day work
                        </div>
                    </a>
                @endif

                @if(Route::has('site-issues.index') && auth()->user()?->hasPermission('site_issues.view'))
                    <a
                        href="{{ route('site-issues.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Site Issues
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Report site concerns
                        </div>
                    </a>
                @endif

                @if(
                    Route::has('site-photos.index')
                    && auth()->user()?->hasPermission('site_photos.view')
                )
                    <a
                        href="{{ route('site-photos.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Site Photos
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Capture & view site progress
                        </div>
                    </a>
                @endif

                @if(
                    Route::has('machinery-daily-usages.index')
                    && auth()->user()?->hasPermission('machinery_daily_usages.view')
                )
                    <a
                        href="{{ route('machinery-daily-usages.index') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            Machinery & Equipment
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Daily equipment usage
                        </div>
                    </a>
                @endif

                @foreach([
                    ['accounts.releases.index', 'accounts.approve', 'Release to Vendors', 'Decide how much each vendor gets'],
                    ['accounts.approvals.index', 'accounts.approve', 'Payments to Approve', 'Expenses and contractor bills'],
                    ['accounts.monthly.index', 'accounts.view', 'Monthly Expenses', 'What was spent, and instructions'],
                    ['accounts.bills.index', 'accounts.view', 'Bills to Pay', 'What the company owes'],
                    ['accounts.bills.paid', 'accounts.view', 'Bills Paid', 'Paid in full, with the payment'],
                    ['accounts.contracts.index', 'contractor_jobs.view', 'Contracts', 'Awarded work, billed and left'],
                    ['accounts.contractors.index', 'contractor_jobs.view', 'Contractor Bills', 'Labour days, work and held amounts'],
                    ['accounts.costs.index', 'project_costs.view', 'Project Cost', 'What each project costs'],
                    ['accounts.spending.index', 'project_costs.view', 'Spending Report', 'By project and trade category'],
                    ['accounts.prices.index', 'project_costs.view', 'Item Prices', 'How the price of each item changes'],
                    ['accounts.approval-limit.edit', 'accounts.approve', 'Approval Limit', 'Above this amount the CEO approves'],
                    ['hr.employees.index', 'employees.view', 'Employees', 'Salaries and personal details'],
                    ['hr.attendance.index', 'employees.view', 'Employee Attendance', 'Days worked this month'],
                    ['accounts.expenses.index', 'accounts.expenses', 'My Expenses', 'Paid with your own money'],
                ] as [$accountsRoute, $accountsPermission, $accountsTitle, $accountsText])
                    @if(auth()->user()?->hasPermission($accountsPermission))
                        <a href="{{ route($accountsRoute) }}" class="rounded-xl border border-gray-200 p-4">
                            <div class="font-semibold text-gray-900">{{ $accountsTitle }}</div>
                            <div class="mt-1 text-xs text-gray-500">{{ $accountsText }}</div>
                        </a>
                    @endif
                @endforeach

                @if(Route::has('profile.edit'))
                    <a
                        href="{{ route('profile.edit') }}"
                        class="rounded-xl border border-gray-200 p-4"
                    >
                        <div class="font-semibold text-gray-900">
                            My Profile
                        </div>
                        <div class="text-xs text-gray-500 mt-1">
                            Change your password
                        </div>
                    </a>
                @endif

            </div>

            @auth
                <form method="POST" action="{{ route('logout') }}" class="mt-4">
                    @csrf

                    <button
                        type="submit"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 font-semibold text-red-700"
                    >
                        Log out
                    </button>
                </form>
            @endauth

        </div>

    </div>

</div>

@stack('scripts')

<script>
document.addEventListener('wheel', function (event) {
    const input = event.target.closest('input[type="number"]');

    if (input && !input.disabled && !input.readOnly) {
        input.blur();
    }
}, { passive: true });
</script>

</body>
</html>