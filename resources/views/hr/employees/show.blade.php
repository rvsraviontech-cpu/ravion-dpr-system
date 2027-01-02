@extends('layouts.app')

@section('content')
@php
    $date = fn ($value) => $value?->format('d M Y') ?? '-';
    $details = [
        'Designation' => $employee->designation?->name, 'Department' => $employee->department?->name,
        'Joined' => $date($employee->joining_date), 'Last working day' => $employee->exit_date ? $date($employee->exit_date) : null,
        'ERP login' => $employee->user?->email ?? ($employee->user ? 'Yes' : 'No login'), 'Mobile' => $employee->mobile, 'Email' => $employee->email,
        'Date of birth' => $date($employee->date_of_birth), 'Gender' => $employee->gender, 'Blood group' => $employee->blood_group,
        'Aadhaar' => $employee->aadhaar_number ? 'XXXX XXXX '.substr($employee->aadhaar_number, -4) : null, 'PAN' => $employee->pan_number,
        'Emergency contact' => collect([$employee->emergency_name, $employee->emergency_mobile])->filter()->implode(', '),
    ];
    $bank = ['Name on the account' => $employee->account_holder, 'Bank' => $employee->bank_name, 'Account number' => $employee->account_number, 'IFSC' => $employee->ifsc_code, 'UPI ID' => $employee->upi_id];
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>{{ $employee->name }}</h1>
            <p class="mt-1 text-sm text-blue-100">{{ $employee->code }}{{ $employee->has_left ? ', left on '.$date($employee->exit_date) : '' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('employees.manage'))<a href="{{ route('hr.employees.edit', $employee) }}" class="btn btn-primary max-sm:min-h-11">Edit</a>
                <x-testing-delete label="Delete" :url="route('hr.employees.destroy', $employee)" :ask="'Delete '.$employee->name.'? Attendance, salaries and what was paid on them are deleted too. The ERP login stays.'" />@endif
            <a href="{{ route('hr.employees.index') }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
        </div>
    </div>

    @include('accounts._messages')

    @if($labourer)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $labourer->full_name }} in the Labour Master has the same mobile number. Please make sure that wages and salary are not both paid to one person.</div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            <section class="panel">
                <h2 class="panel-title">Details</h2>
                <dl class="sheet-details">
                    @foreach(array_filter($details, fn ($value) => filled($value)) as $name => $value)<dt>{{ $name }}</dt><dd>{{ $value }}</dd>@endforeach
                    @if($employee->address)<dt>Address</dt><dd class="sheet-wide">{{ $employee->address }}</dd>@endif
                    @if($employee->remarks)<dt>Remarks</dt><dd class="sheet-wide whitespace-pre-line">{{ $employee->remarks }}</dd>@endif
                </dl>
            </section>
            <section class="panel">
                <h2 class="panel-title">Where the salary is paid</h2>
                @if(array_filter($bank))
                    <dl class="sheet-details">@foreach(array_filter($bank) as $name => $value)<dt>{{ $name }}</dt><dd>{{ $value }}</dd>@endforeach</dl>
                @else
                    <p class="text-sm text-gray-600">No bank account or UPI ID yet.</p>
                @endif
            </section>
            <section class="panel">
                <h2 class="panel-title">Salaries sent to the CEO</h2>
                @if($employee->slips->isEmpty())
                    <p class="text-sm text-gray-600">None yet.</p>
                @else
                    <div class="overflow-x-auto"><table class="sheet">
                        <thead><tr><th>Month</th><th class="max-sm:hidden">Days</th><th class="sheet-num">Amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($employee->slips as $slip)
                                <tr>
                                    <td class="whitespace-nowrap">@if(auth()->user()->hasPermission('accounts.view'))<a href="{{ route('accounts.bills.show', $slip->bill) }}" class="font-semibold text-accent hover:underline">{{ $slip->month->format('M Y') }}</a>@else{{ $slip->month->format('M Y') }}@endif</td>
                                    <td class="max-sm:hidden">{{ \App\Services\SalaryService::inWords($slip->days) ?: 'Entered by hand' }}</td>
                                    <td class="sheet-num">{{ rupees($slip->bill->amount) }}</td>
                                    <td>@include('accounts._state', ['state' => $slip->bill->state])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </section>
        </div>

        <div class="space-y-5 max-lg:order-first">
            @if($now)
                <section class="panel">
                    <h2 class="panel-title">{{ $month->format('F Y') }} so far</h2>
                    <p class="text-sm text-gray-800">{{ \App\Services\SalaryService::inWords($now['counts']) }}.</p>
                    <dl class="mt-3 space-y-2 text-sm text-brand">
                        <div class="flex justify-between gap-2"><dt>Paid days</dt><dd class="font-semibold">{{ formatQuantity($now['paid']) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt>Paid leave left</dt><dd class="font-semibold">{{ formatQuantity($now['leave_left']) }} days</dd></div>
                        <div class="flex justify-between gap-2"><dt>Salary so far</dt><dd class="font-semibold">{{ rupees($now['amount']) }}</dd></div>
                    </dl>
                    <a href="{{ route('hr.attendance.index') }}" class="mt-3 inline-block text-sm font-semibold text-accent hover:underline">Open the attendance</a>
                </section>
            @endif
            <section class="panel">
                <h2 class="panel-title">Monthly salary</h2>
                <table class="sheet">
                    <thead><tr><th>From</th><th class="sheet-num">Salary</th></tr></thead>
                    <tbody>@foreach($employee->salaries->reverse() as $salary)<tr><td>{{ $salary->from_month->format('M Y') }}</td><td class="sheet-num font-semibold">{{ rupees($salary->amount) }}</td></tr>@endforeach</tbody>
                </table>
            </section>
        </div>
    </div>
</div>
@endsection
