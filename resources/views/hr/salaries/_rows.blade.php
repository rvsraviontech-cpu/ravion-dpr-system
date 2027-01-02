{{-- The employees under Salaries in Monthly Expenses. $month is the first day of the month. --}}
@php
    use App\Services\SalaryService as Salary;
    $people = app(Salary::class)->month($month);
    $canSend = auth()->user()->hasPermission('employees.manage');
    // One that seems to be entered already is chosen only on purpose.
    $ready = fn ($row) => $canSend && ! $row['bill'] && $row['salary'] > 0 && ! ($row['counts'][Salary::TO_COME] ?? 0) && ! ($row['counts'][Salary::EMPTY] ?? 0);
    $state = $people->filter($ready)->map(fn ($row, $id) => [
        'on' => old('employees') !== null ? in_array($id, old('employees')) : ! $row['same'] && $row['amount'] > 0,
        'amount' => $row['amount'], 'extra' => old('extra.'.$id, ''), 'open' => filled(old('extra.'.$id)),
    ]);
    $toCome = $people->contains(fn ($row) => ! $row['bill'] && ($row['counts'][Salary::TO_COME] ?? 0) > 0);
    $attendance = route('hr.attendance.index', ['month' => $month->format('Y-m')]);
@endphp
@if($people->isEmpty())
    <p class="text-sm text-gray-600">No employees yet. @if($canSend)<a href="{{ route('hr.employees.create') }}" class="font-semibold text-accent hover:underline">Add an employee</a>@endif</p>
@else
<form method="POST" action="{{ route('hr.salaries.store') }}" class="space-y-3"
      x-data="{ rows: @js((object) $state->all()),
                get chosen() { return Object.values(this.rows).filter(row => row.on) },
                pay(row) { return Number(row.amount) + Number(row.extra || 0) },
                get total() { return this.chosen.reduce((sum, row) => sum + this.pay(row), 0) },
                money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
    @csrf
    <input type="hidden" name="topic" value="{{ Salary::type() }}">
    <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
    @if($toCome)<p class="rounded-lg bg-brand-soft px-3 py-2 text-sm text-brand">{{ $month->format('F') }} is not over, so this is the salary so far. It can be sent on the last day, or earlier when the days to come are marked in the <a href="{{ $attendance }}" class="font-semibold text-accent hover:underline">attendance</a>.</p>@endif
    <div class="divide-y divide-blue-200 rounded-lg border border-blue-200 bg-white text-sm">
        @foreach($people as $id => $row)
            @php $open = $state->has($id); $empty = $row['counts'][Salary::EMPTY] ?? 0; @endphp
            <div class="grid grid-cols-[1.25rem_minmax(0,1fr)] gap-x-3 gap-y-2 p-3 lg:grid-cols-[1.25rem_minmax(0,1fr)_9rem_9rem]">
                <div>@if($open)<input type="checkbox" name="employees[]" value="{{ $id }}" x-model="rows[{{ $id }}].on" aria-label="Choose {{ $row['employee']->name }}" class="h-5 w-5 rounded border-blue-300 text-accent"><input type="hidden" name="seen[{{ $id }}]" value="{{ $row['amount'] }}">@endif</div>
                <div class="min-w-0 space-y-1">
                    <p><a href="{{ route('hr.employees.show', $id) }}" class="font-semibold text-accent hover:underline">{{ $row['employee']->name }}</a> <span class="text-gray-600">{{ $row['employee']->designation?->name }}</span></p>
                    <p class="text-xs text-gray-700">{{ Salary::inWords($row['counts']) }}. {{ formatQuantity($row['paid']) }} of {{ $month->daysInMonth }} days paid.@if($row['leave_paid'] > 0) {{ formatQuantity($row['leave_paid']) }} paid leave used.@endif {{ formatQuantity($row['leave_left']) }} leave left.</p>
                    @if($empty && ! $row['bill'])<p class="text-xs font-semibold text-red-700">{{ $empty }} {{ $empty === 1 ? 'day has' : 'days have' }} no entry. <a href="{{ $attendance }}" class="underline">Mark {{ $empty === 1 ? 'it' : 'them' }}</a></p>@endif
                    @if($row['same'])<p class="text-xs font-semibold text-red-700">Already entered as <a href="{{ route('accounts.bills.show', $row['same']) }}" class="underline">{{ $row['same']->number }}</a>, {{ rupees($row['same']->amount) }}. @if($canSend)<button formaction="{{ route('hr.salaries.link', $id) }}" formnovalidate class="underline">It is this salary</button>@endif</p>@endif
                    @if($row['changed'])<p class="text-xs font-semibold text-red-700">The days or the salary changed after this was sent. It now comes to {{ rupees($row['amount']) }}. To correct it, cancel {{ $row['bill']->number }} and send it again.</p>@endif
                    @if($row['slip'] && $row['slip']->extra != 0)<p class="text-xs text-gray-700">{{ $row['slip']->extra > 0 ? 'Added' : 'Taken off' }}: {{ rupees(abs($row['slip']->extra)) }}, {{ $row['slip']->extra_note }}</p>@endif
                    @if($open)
                        <button type="button" x-show="!rows[{{ $id }}].open" @click="rows[{{ $id }}].open = true" class="text-xs font-semibold text-accent hover:underline max-sm:min-h-11">Add or take off an amount</button>
                        <div x-show="rows[{{ $id }}].open" x-cloak class="grid max-w-md grid-cols-[7rem_minmax(0,1fr)] gap-2">
                            <label class="text-xs font-semibold text-brand">₹, minus to take off<input type="number" step="0.01" name="extra[{{ $id }}]" x-model="rows[{{ $id }}].extra" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
                            <label class="text-xs font-semibold text-brand">What for<input type="text" maxlength="200" name="note[{{ $id }}]" value="{{ old('note.'.$id) }}" :required="rows[{{ $id }}].on && Number(rows[{{ $id }}].extra || 0) !== 0" placeholder="Advance, bonus" class="mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900"></label>
                        </div>
                    @endif
                </div>
                <div class="col-start-2 text-xs text-gray-600 lg:col-start-auto lg:text-right">Monthly salary<span class="ml-1 text-gray-900 lg:ml-0 lg:block lg:text-sm">{{ rupees($row['salary']) }}</span></div>
                <div class="col-start-2 flex flex-wrap items-center gap-2 lg:col-start-auto lg:block lg:text-right">
                    <span class="font-bold text-brand" @if($open) x-text="money(pay(rows[{{ $id }}]))" @endif>{{ rupees($row['bill']?->amount ?? $row['amount']) }}</span>
                    @if($row['bill'])<a href="{{ route('accounts.bills.show', $row['bill']) }}" class="lg:mt-1 lg:block">@include('accounts._state', ['state' => $row['bill']->state])</a>@if($row['bill']->canBePaid() && auth()->user()->hasPermission('accounts.manage')) <a href="{{ route('accounts.payments.create', ['bill' => $row['bill']->id]) }}" class="font-semibold text-accent hover:underline">Pay</a>@endif @include('accounts._change', ['bill' => $row['bill']]) @endif
                </div>
            </div>
        @endforeach
    </div>
    @if($state->isNotEmpty())
        <button class="btn btn-primary max-sm:min-h-11 max-sm:w-full" :disabled="!chosen.length"><span x-text="chosen.length ? 'Send ' + chosen.length + (chosen.length === 1 ? ' salary, ' : ' salaries, ') + money(total) + ', to the CEO' : 'Choose the salaries to send'"></span></button>
    @endif
    @if($canSend)<a href="{{ route('hr.employees.create') }}" class="ml-2 text-sm font-semibold text-accent hover:underline">+ Add an employee</a>@endif
</form>
@endif
