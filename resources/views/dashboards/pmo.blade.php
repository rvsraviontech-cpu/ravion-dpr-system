@extends('layouts.app')

@section('content')

<x-waiting-for-you />

<h1 class="mb-6 text-2xl font-bold text-gray-900">
    PMO Dashboard
</h1>

<div class="grid grid-cols-3 gap-6 mb-8">

    <div class="grid grid-cols-3 gap-6 mb-8">

    <x-dashboard-card
        title="Pending DPRs"
        :value="$pendingDprs ?? ($counts['dpr_pending'] ?? 0)" />

    <x-dashboard-card
        title="Approved DPRs"
        :value="$approvedDprs ?? 0" />

    <x-dashboard-card
        title="Rejected DPRs"
        :value="$rejectedDprs ?? 0" />

</div>

</div>

<div class="bg-white rounded shadow p-6">

    <h2 class="text-2xl font-bold mb-4">
        Quick Actions
    </h2>

    <a href="/pmo/dprs"
       class="px-5 py-3 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">

        Open DPR Review Queue

    </a>

</div>

@include('pmo.partials.work_done_approvals')

@endsection