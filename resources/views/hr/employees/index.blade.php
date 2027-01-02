@extends('layouts.app')

@section('content')
@php $manage = auth()->user()->hasPermission('employees.manage'); @endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Employees</h1>
            <p class="mt-1 text-sm text-blue-100">{{ $left ? $employees->count().' who left.' : $employees->count().' employees, '.rupees($employees->sum(fn ($employee) => $employee->salaryIn($month))).' of salaries a month.' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($manage)<a href="{{ route('hr.employees.create') }}" class="btn btn-primary max-sm:min-h-11">Add an employee</a>@endif
            <a href="{{ route('hr.attendance.index') }}" class="btn btn-secondary max-sm:min-h-11">Attendance</a>
        </div>
    </div>

    @include('accounts._messages')

    @if($manage && $logins->isNotEmpty() && ! $left)
        <section class="panel">
            <h2 class="panel-title">ERP logins that are not employees yet<p>Choose a name to add the salary. What the login says is filled in.</p></h2>
            <div class="flex flex-wrap gap-2">
                @foreach($logins as $login)<a href="{{ route('hr.employees.create', ['user' => $login->id]) }}" class="inline-flex items-center rounded-full border border-blue-300 px-3 py-1 text-sm font-semibold text-accent hover:bg-brand-soft max-sm:min-h-11">+ {{ $login->name }}</a>@endforeach
            </div>
        </section>
    @endif

    <section class="panel">
        <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Name or mobile" aria-label="Search" class="min-w-0 flex-1 rounded-lg border-blue-300 text-sm max-sm:min-h-11 sm:max-w-xs">
            @if($left)<input type="hidden" name="show" value="left">@endif
            <button class="btn btn-secondary max-sm:min-h-11">Search</button>
            <a href="{{ route('hr.employees.index', $left ? [] : ['show' => 'left']) }}" class="text-sm font-semibold text-accent hover:underline">{{ $left ? 'Show who works here' : 'Show who left' }}</a>
        </form>

        @if($employees->isEmpty())
            <p class="rounded-lg bg-brand-soft px-4 py-8 text-center text-sm text-brand">Nobody here yet.</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach($employees as $employee)
                    <a href="{{ route('hr.employees.show', $employee) }}" class="block rounded-lg border border-blue-200 p-3 text-sm">
                        <span class="flex items-start justify-between gap-3 font-semibold text-brand"><span class="min-w-0">{{ $employee->name }}</span><span class="whitespace-nowrap">{{ rupees($employee->salaryIn($month)) }}</span></span>
                        <span class="mt-1 block text-xs text-gray-600">{{ collect([$employee->code, $employee->designation?->name, $employee->mobile, $employee->user ? null : 'No ERP login'])->filter()->implode(' · ') }}</span>
                    </a>
                @endforeach
            </div>
            <div class="hidden overflow-x-auto sm:block">
                <table class="sheet">
                    <thead><tr><th>Code</th><th>Name</th><th>Designation</th><th>Department</th><th>Mobile</th><th>{{ $left ? 'Last day' : 'Joined' }}</th><th>ERP login</th><th class="sheet-num">Monthly salary</th>@if($manage)<th></th>@endif</tr></thead>
                    <tbody>
                        @foreach($employees as $employee)
                            <tr>
                                <td class="whitespace-nowrap">{{ $employee->code }}</td>
                                <td><a href="{{ route('hr.employees.show', $employee) }}" class="font-semibold text-accent hover:underline">{{ $employee->name }}</a></td>
                                <td>{{ $employee->designation?->name ?? '-' }}</td>
                                <td>{{ $employee->department?->name ?? '-' }}</td>
                                <td class="whitespace-nowrap">{{ $employee->mobile ?: '-' }}</td>
                                <td class="whitespace-nowrap">{{ ($left ? $employee->exit_date : $employee->joining_date)->format('d M Y') }}</td>
                                <td>{{ $employee->user ? 'Yes' : 'No' }}</td>
                                <td class="sheet-num font-semibold">{{ rupees($employee->salaryIn($month)) }}</td>
                                @if($manage)<td class="w-10 whitespace-nowrap"><a href="{{ route('hr.employees.edit', $employee) }}" class="action-icon" title="Edit" aria-label="Edit {{ $employee->name }}"><x-action-icon name="edit" /></a> <x-testing-delete :url="route('hr.employees.destroy', $employee)" :ask="'Delete '.$employee->name.'? Attendance, salaries and what was paid on them are deleted too. The ERP login stays.'" /></td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
