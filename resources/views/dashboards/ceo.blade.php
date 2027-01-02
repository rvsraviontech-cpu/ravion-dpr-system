@extends('layouts.app')

@section('content')

<x-waiting-for-you />

<x-rds.page-header title="CEO Dashboard" subtitle="Reporting and open issues by project." />

<div class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <x-rds.stats-card title="Projects" :value="$totalProjects" />
    <x-rds.stats-card title="DPRs" :value="$totalDprs" />
    <x-rds.stats-card title="Approved DPRs" :value="$approvedDprs" />
    <x-rds.stats-card title="DPRs waiting for review" :value="$pendingDprs" />
</div>

<h2 class="mb-3 text-base font-semibold text-gray-900">Active projects</h2>

<div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
    <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-xs text-gray-600">
            <tr>
                <th class="px-4 py-3 text-left font-semibold">Project</th>
                <th class="px-4 py-3 text-left font-semibold">Last DPR</th>
                <th class="px-4 py-3 text-right font-semibold">Waiting for review</th>
                <th class="px-4 py-3 text-right font-semibold">Open issues</th>
                <th class="px-4 py-3 text-right font-semibold">Critical issues</th>
                <th class="px-4 py-3 text-left font-semibold">Target completion</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($projects as $project)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-semibold text-gray-900">
                        @if(auth()->user()->hasPermission('project_dashboard.view'))
                            <a href="{{ route('project-dashboard.show', $project) }}" class="hover:text-accent">{{ $project->project_name }}</a>
                        @else
                            {{ $project->project_name }}
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">{{ $project->last_dpr_date ? formatDate($project->last_dpr_date) : 'None yet' }}</td>
                    <td class="px-4 py-3 text-right">{{ $project->pending_dprs }}</td>
                    <td class="px-4 py-3 text-right">{{ $project->open_issues }}</td>
                    <td class="px-4 py-3 text-right {{ $project->critical_issues ? 'font-semibold text-red-700' : '' }}">{{ $project->critical_issues }}</td>
                    <td class="whitespace-nowrap px-4 py-3">{{ formatDate($project->target_completion_date) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No active projects.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@endsection
