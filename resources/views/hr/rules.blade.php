@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $value = fn (string $name) => (string) old($name, $rules[$name]);
    $choices = [
        'hr_day_base' => ['One day’s salary is the monthly salary divided by', ['month' => 'The days of that month', '30' => '30 days']],
        'hr_weekly_off' => ['Weekly off', ['' => 'None'] + $weekdays],
        'hr_weekly_off_paid' => ['The weekly off is', ['1' => 'Paid', '0' => 'Not paid']],
        'hr_leave_carried' => ['Leave not taken', ['year' => 'Moves to the next month, and starts again in January', 'always' => 'Moves to the next month, also into the next year', 'no' => 'Is lost at the end of the month']],
    ];
@endphp
<div class="bright mx-auto max-w-4xl space-y-5">
    <div class="page-hero">
        <h1>Salary Rules</h1>
        <p class="mt-1 text-sm text-blue-100">How the salary of a month is worked out from the attendance.</p>
    </div>

    @include('accounts._messages')

    <form method="POST" action="{{ route('hr.rules.update') }}" class="panel space-y-4">
        @csrf @method('PATCH')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach($choices as $name => [$text, $options])
                <label class="{{ $label }}">{{ $text }}<select name="{{ $name }}" class="{{ $field }}">@foreach($options as $key => $option)<option value="{{ $key }}" @selected($value($name) === (string) $key)>{{ $option }}</option>@endforeach</select></label>
            @endforeach
            <label class="{{ $label }}">Paid leave days each month<input type="number" name="hr_paid_leave" required step="0.5" min="0" max="31" inputmode="decimal" value="{{ $value('hr_paid_leave') }}" class="{{ $field }}"></label>
        </div>
        <button class="btn btn-primary min-h-11">Save</button>
    </form>

    <section class="panel">
        <h2 class="panel-title">What each mark means</h2>
        <dl class="sheet-details">
            <dt>Present</dt><dd class="sheet-wide">Paid. A day on which the person used the ERP counts as present by itself.</dd>
            <dt>Half day</dt><dd class="sheet-wide">Half is worked. The other half takes half a day of paid leave, and is not paid when none is left.</dd>
            <dt>Absent</dt><dd class="sheet-wide">Takes a day of paid leave as long as some is left. After that it is not paid.</dd>
            <dt>Holiday</dt><dd class="sheet-wide">Paid.</dd>
            <dt>No entry</dt><dd class="sheet-wide">The day has to be marked before the salary can be sent.</dd>
        </dl>
    </section>
</div>
@endsection
