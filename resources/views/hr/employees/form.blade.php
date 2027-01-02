@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $value = fn (string $name) => old($name, $employee->{$name} instanceof \Carbon\CarbonInterface ? $employee->{$name}->format('Y-m-d') : $employee->{$name});
    // One line for each field: name => [label, input type, needed].
    $sections = [
        'Work' => ['joining_date' => ['Joining date', 'date', true], 'exit_date' => ['Last working day, if they left', 'date', false]],
        'Personal details' => [
            'mobile' => ['Mobile', 'tel', false], 'email' => ['Email', 'email', false], 'date_of_birth' => ['Date of birth', 'date', false],
            'gender' => ['Gender', \App\Models\Employee::GENDERS, false], 'blood_group' => ['Blood group', \App\Models\Employee::BLOOD_GROUPS, false],
            'aadhaar_number' => ['Aadhaar number', 'text', false], 'pan_number' => ['PAN', 'text', false],
            'emergency_name' => ['Emergency contact', 'text', false], 'emergency_mobile' => ['Emergency mobile', 'tel', false], 'address' => ['Address', 'text', false],
        ],
        'Where the salary is paid' => [
            'account_holder' => ['Name on the account', 'text', false], 'bank_name' => ['Bank', 'text', false], 'account_number' => ['Account number', 'text', false],
            'ifsc_code' => ['IFSC', 'text', false], 'upi_id' => ['UPI ID', 'text', false],
        ],
    ];
@endphp
<div class="bright mx-auto max-w-5xl space-y-5">
    <div class="page-hero">
        <h1>{{ $employee->exists ? 'Edit '.$employee->name : 'Add an employee' }}</h1>
        <p class="mt-1 text-sm text-blue-100">Only people with access to HR can see this.</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ $employee->exists ? route('hr.employees.update', $employee) : route('hr.employees.store') }}" class="space-y-5" autocomplete="off">
        @csrf @if($employee->exists) @method('PUT') @endif

        <section class="panel">
            <h2 class="panel-title">Employee</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="{{ $label }}">Name *<input type="text" name="name" required maxlength="255" value="{{ $value('name') }}" class="{{ $field }}"></label>
                <label class="{{ $label }}">Monthly salary ₹ *<input type="number" name="salary" required step="0.01" min="1" inputmode="decimal" value="{{ old('salary', $salary) }}" class="{{ $field }}"></label>
                @if($employee->exists)
                    <label class="{{ $label }}">A changed salary counts from<input type="month" name="salary_from" required value="{{ old('salary_from', today()->format('Y-m')) }}" class="{{ $field }}"></label>
                @endif
                <label class="{{ $label }}">ERP login
                    <select name="user_id" class="{{ $field }}"><option value="">No login, mark attendance by hand</option>@foreach($logins as $login)<option value="{{ $login->id }}" @selected((int) $value('user_id') === $login->id)>{{ collect([$login->name, $login->employee_code])->filter()->implode(', ') }}</option>@endforeach</select></label>
                @foreach(['employee_designation_id' => ['Designation', $designations], 'department_id' => ['Department', $departments]] as $name => [$title, $options])
                    <label class="{{ $label }}">{{ $title }}<select name="{{ $name }}" class="{{ $field }}"><option value="">-</option>@foreach($options as $option)<option value="{{ $option->id }}" @selected((int) $value($name) === $option->id)>{{ $option->name }}</option>@endforeach</select></label>
                @endforeach
            </div>
        </section>

        @foreach($sections as $title => $inputs)
            <section class="panel">
                <h2 class="panel-title">{{ $title }}</h2>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($inputs as $name => [$text, $type, $needed])
                        <label @class([$label, 'sm:col-span-2' => $name === 'address'])>{{ $text }}{{ $needed ? ' *' : '' }}
                            @if(is_array($type))
                                <select name="{{ $name }}" class="{{ $field }}"><option value="">-</option>@foreach($type as $option)<option @selected($value($name) === $option)>{{ $option }}</option>@endforeach</select>
                            @else
                                <input type="{{ $type }}" name="{{ $name }}" @required($needed) value="{{ $value($name) }}" class="{{ $field }}">
                            @endif
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="panel">
            <label class="{{ $label }}">Remarks<textarea name="remarks" rows="2" maxlength="2000" class="{{ $field }}">{{ $value('remarks') }}</textarea></label>
        </section>

        <div class="grid grid-cols-2 gap-2 sm:flex">
            <button class="btn btn-primary min-h-11">Save</button>
            <a href="{{ $employee->exists ? route('hr.employees.show', $employee) : route('hr.employees.index') }}" class="btn btn-secondary min-h-11">Cancel</a>
        </div>
    </form>
</div>
@endsection
