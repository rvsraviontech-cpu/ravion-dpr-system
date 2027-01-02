@extends('layouts.app')

@section('content')
@php
    use App\Models\EmployeeAttendance as Day;
    use App\Services\SalaryService as Salary;
    $manage = auth()->user()->hasPermission('employees.manage');
    $letters = Day::STATUSES + [Salary::OFF => 'W', Salary::EMPTY => '?', Salary::TO_COME => '', Salary::NOT_EMPLOYED => '-'];
    $tones = [
        'P' => 'bg-green-100 text-green-900', 'H' => 'bg-yellow-100 text-yellow-900', 'A' => 'bg-red-100 text-red-900',
        'O' => 'bg-purple-100 text-purple-900', 'W' => 'bg-slate-200 text-gray-600', '?' => 'bg-white text-red-700', '' => 'bg-white', '-' => 'bg-slate-50 text-gray-400',
    ];
    $meaning = ['P' => 'Present', 'H' => 'Half day', 'A' => 'Absent', 'O' => 'Holiday', 'W' => 'Weekly off', '?' => 'No entry yet'];
    $today = today()->toDateString();
    $markOf = fn ($day) => $day['state'] === Salary::TO_COME && $day['off'] ? 'W' : $letters[$day['state']];
    $cells = $rows->map(fn ($row) => collect($row['days'])->map($markOf));
    $empty = $rows->sum(fn ($row) => $row['counts'][Salary::EMPTY] ?? 0);
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Employee Attendance</h1>
            <p class="mt-1 text-sm text-blue-100">A day on which someone used the ERP counts as present. A day marked by hand counts first.</p>
        </div>
        @include('hr._month', ['route' => 'hr.attendance.index'])
    </div>

    @include('accounts._messages')

    @if($keptFrom && $month->lte($keptFrom))
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">The ERP notes every day of use from {{ $keptFrom->format('d M Y') }}. Before that it knows only the days on which someone saved something, so please check the earlier days.</div>
    @endif

    @if($rows->isEmpty())
        <p class="panel py-10 text-center text-sm text-brand">No employees in this month. @if($manage)<a href="{{ route('hr.employees.create') }}" class="font-semibold text-accent hover:underline">Add an employee</a>@endif</p>
    @else
    <section class="panel" x-data="{
            cells: @js($cells), marks: {}, tool: 'P', today: @js($today), names: @js(array_flip(Day::STATUSES)), tones: @js($tones), shown: @js($cells),
            put(id, date) {
                if (this.shown[id][date] === '-') return;
                this.shown[id][date] = this.tool || '?';
                (this.marks[id] ??= {})[date] = this.tool ? this.names[this.tool] : '';
            },
            fill(id) { Object.keys(this.shown[id]).filter(date => date <= this.today && this.shown[id][date] === '?').forEach(date => this.put(id, date)) },
            everyone(date) { Object.keys(this.shown).forEach(id => this.put(id, date)) },
            get count() { return Object.values(this.marks).reduce((sum, days) => sum + Object.keys(days).length, 0) },
        }" @beforeunload.window="if (count && !$refs.form.sending) $event.preventDefault()">
        @if($manage)
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-brand max-sm:w-full">Choose a mark, then press the days:</span>
                @foreach(Day::STATUSES + ['Take the mark away' => ''] as $name => $letter)
                    <button type="button" @click="tool = @js($letter)" :aria-pressed="tool === @js($letter)" :class="tool === @js($letter) ? 'ring-2 ring-accent border-accent' : 'border-blue-200'" class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 font-semibold text-gray-800 max-sm:min-h-11">@if($letter)<span class="inline-block w-5 rounded text-center text-xs leading-5 {{ $tones[$letter] }}">{{ $letter }}</span>@endif {{ $name }}</button>
                @endforeach
            </div>
            <p class="mb-3 text-xs text-gray-600">Press a date on top to mark that day for everyone, such as a holiday. "Fill" beside a name puts the chosen mark on every day without an entry up to today.</p>
        @endif

        <div class="overflow-x-auto">
            <table class="sheet !w-auto">
                <thead><tr>
                    <th class="sticky left-0 z-10 min-w-28">Employee</th>
                    @foreach(array_keys($rows->first()['days']) as $date)
                        @php $day = \Carbon\CarbonImmutable::parse($date); @endphp
                        <th class="!p-0 text-center"><button type="button" @if($manage) @click="everyone('{{ $date }}')" @else disabled @endif aria-label="{{ $day->format('d M') }} for everyone" @class(['w-8 py-1 sm:w-6 text-center leading-4', 'bg-gold text-brand' => $date === $today])>{{ $day->day }}<span class="block text-[10px] font-normal">{{ substr($day->format('D'), 0, 2) }}</span></button></th>
                    @endforeach
                    <th class="sheet-num">Paid<br>days</th><th class="sheet-num">Leave<br>left</th>
                </tr></thead>
                <tbody>
                    @foreach($rows as $id => $row)
                        <tr>
                            <td class="sticky left-0 z-10 bg-white">
                                <a href="{{ route('hr.employees.show', $id) }}" class="font-semibold text-accent hover:underline">{{ $row['employee']->name }}</a>
                                @if($manage)<button type="button" @click="fill({{ $id }})" x-show="Object.entries(shown[{{ $id }}]).some(([date, mark]) => date <= today && mark === '?')" class="ml-1 text-xs font-semibold text-gray-600 underline">Fill</button>@endif
                            </td>
                            @foreach($row['days'] as $date => $day)
                                @php
                                    $mark = $markOf($day);
                                    $used = $day['used'] ? 'used the ERP '.$day['used']->first_used_at->format('h:i A').' to '.$day['used']->last_used_at->format('h:i A') : null;
                                    $title = collect([\Carbon\CarbonImmutable::parse($date)->format('d M'), $day['state'], $day['hand'] ? 'marked by hand' : null, $used])->filter()->implode(', ');
                                @endphp
                                <td class="!p-0 text-center !align-middle">
                                    <button type="button" title="{{ $title }}" aria-label="{{ $row['employee']->name }}, {{ $title }}" @if($manage) @click="put({{ $id }}, '{{ $date }}')" @endif @disabled(! $manage || $mark === '-')
                                            class="h-8 w-8 text-xs sm:w-6 {{ $day['hand'] ? 'font-bold underline' : '' }} {{ $manage ? '' : $tones[$mark] }}"
                                            @if($manage) :class="tones[shown[{{ $id }}]['{{ $date }}']] + (marks[{{ $id }}]?.['{{ $date }}'] !== undefined ? ' !font-bold ring-2 ring-inset ring-accent' : '')" x-text="shown[{{ $id }}]['{{ $date }}']" @endif>{{ $mark }}</button>
                                </td>
                            @endforeach
                            <td class="sheet-num font-semibold">{{ formatQuantity($row['paid']) }}</td>
                            <td class="sheet-num">{{ formatQuantity($row['leave_left']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-700">
            @foreach($meaning as $letter => $text)<span class="inline-flex items-center gap-1.5"><span class="inline-block w-5 rounded border border-blue-200 text-center leading-5 {{ $tones[$letter] }}">{{ $letter }}</span>{{ $text }}</span>@endforeach
            <span><span class="font-bold underline">Underlined</span> marked by hand</span>
        </div>
        @if($empty > 0)<p x-show="! count" class="mt-3 text-sm text-red-700">{{ $empty }} {{ $empty === 1 ? 'day has' : 'days have' }} no entry yet. Mark {{ $empty === 1 ? 'it' : 'them' }} before the salaries are sent.</p>@endif

        @if($manage)
            <form x-ref="form" method="POST" action="{{ route('hr.attendance.store') }}" @submit="$el.sending = true" x-show="count" x-cloak class="fixed inset-x-4 bottom-20 z-30 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-brand px-4 py-3 text-white shadow-lg sm:left-auto sm:right-6 lg:bottom-4">
                @csrf
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="marks" :value="JSON.stringify(marks)">
                <span class="text-sm"><span x-text="count"></span> <span x-text="count === 1 ? 'day' : 'days'"></span> marked</span>
                <span class="flex gap-2"><button type="button" @click="marks = {}; shown = JSON.parse(JSON.stringify(cells))" class="btn btn-secondary max-sm:min-h-11">Undo</button><button class="btn btn-success max-sm:min-h-11">Save</button></span>
            </form>
        @endif
    </section>
    @endif

    @if(auth()->user()->hasPermission('accounts.view'))
        <p class="text-sm text-gray-700">When the month is complete, send the salaries to the CEO in <a href="{{ route('accounts.monthly.index', ['month' => $month->format('Y-m'), 'topic' => Salary::type()]) }}" class="font-semibold text-accent hover:underline">Monthly Expenses, {{ Salary::type() }}</a>.</p>
    @endif
</div>
@endsection
