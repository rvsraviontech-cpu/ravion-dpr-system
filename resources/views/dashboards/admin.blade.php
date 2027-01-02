@extends('layouts.app')

@section('content')

<x-waiting-for-you />

<x-rds.page-header
    title="Admin Dashboard"
    subtitle="What needs attention across projects, people and materials."
/>

<h2 class="mb-3 text-base font-semibold text-gray-900">Needs attention</h2>

<div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <x-rds.stats-card title="DPRs to review" :value="$pendingDprs" description="{{ $approvedDprs }} approved so far" :href="route('dprs.index', ['status' => 'Pending'])" />
    <x-rds.stats-card title="Plans to approve" :value="$pendingTomorrowPlanApprovals" description="{{ $tomorrowPlans }} planned for tomorrow" :href="route('tomorrow-plans.index')" />
    <x-rds.stats-card title="Critical site issues" :value="$criticalSiteIssues" description="{{ $openSiteIssues }} open issues" :href="route('site-issues.index')" alert />
    <x-rds.stats-card title="Material shortages" :value="$materialShortageItems" description="Approved but not yet supplied" :href="route('material-shortage-report.index')" alert />
</div>

<div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <x-rds.stats-card title="Delayed projects" :value="$delayedProjects" description="No DPR for 7 days or more" alert />
    <x-rds.stats-card title="Overdue engineers" :value="$overdueEngineers" description="No DPR for 7 days or more" alert />
    <x-rds.stats-card title="Escalated to management" :value="$managementEscalations" description="Open or in progress" alert />
    <x-rds.stats-card title="Escalated to PMO" :value="$pmoEscalations" description="Open or in progress" alert />
</div>

<h2 class="mb-3 mt-8 text-base font-semibold text-gray-900">At a glance</h2>

<div class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <x-rds.stats-card title="Projects" :value="$totalProjects" description="{{ $activeProjects }} active" :href="route('projects.index')" />
    <x-rds.stats-card title="DPRs submitted today" :value="$todayDprs" description="{{ $totalDprs }} in total" :href="route('dprs.index')" />
    <x-rds.stats-card title="Users" :value="$totalUsers" description="{{ $totalEngineers }} engineers, {{ $totalPmos }} PMO" :href="route('users.index')" />
    <x-rds.stats-card title="Accountants" :value="$totalAccountants" description="{{ $totalCeos }} CEO, {{ $totalAdmins }} admins" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <div class="bg-white overflow-hidden rounded-xl border border-gray-200 shadow-sm">
        <div class="p-4 border-b">
            <h2 class="font-bold text-gray-800">Recent DPRs</h2>
        </div>

        <div class="divide-y">
            @forelse($recentDprs as $dpr)
                <div class="p-4">
                    <a href="{{ route('dprs.show', $dpr) }}" class="font-semibold hover:text-accent">{{ $dpr->project?->project_name ?? '-' }}</a>
                    <p class="text-sm text-gray-500">
                        {{ formatDate($dpr->dpr_date) }} · {{ $dpr->status ?? '-' }}
                    </p>
                </div>
            @empty
                <div class="p-4 text-gray-500">No recent DPRs found.</div>
            @endforelse
        </div>
    </div>

    <div class="bg-white overflow-hidden rounded-xl border border-gray-200 shadow-sm">
        <div class="p-4 border-b">
            <h2 class="font-bold text-gray-800">Recent Site Issues</h2>
        </div>

        <div class="divide-y">
            @forelse($recentIssues as $issue)
                <div class="p-4">
                    <a href="{{ route('site-issues.show', $issue) }}" class="font-semibold hover:text-accent">{{ $issue->title ?? '-' }}</a>
                    <p class="text-sm text-gray-500">
                        {{ $issue->project?->project_name ?? '-' }} ·
                        {{ $issue->priority }} ·
                        {{ $issue->status }}
                    </p>
                </div>
            @empty
                <div class="p-4 text-gray-500">No recent issues found.</div>
            @endforelse
        </div>
    </div>

    <div class="bg-white overflow-hidden rounded-xl border border-gray-200 shadow-sm">
        <div class="p-4 border-b">
            <h2 class="font-bold text-gray-800">Recent Tomorrow Plans</h2>
        </div>

        <div class="divide-y">
            @forelse($recentTomorrowPlans as $plan)
                <div class="p-4">
                    <p class="font-semibold">
                        {{ $plan->activity?->activity_name ?? '-' }}
                    </p>
                    <p class="text-sm text-gray-500">
                        {{ $plan->project?->project_name ?? '-' }} ·
                        {{ formatDate($plan->planned_date) }} ·
                        {{ $plan->status }}
                    </p>
                </div>
            @empty
                <div class="p-4 text-gray-500">No recent plans found.</div>
            @endforelse
        </div>
    </div>

</div>

@endsection
