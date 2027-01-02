{{-- One type of monthly expense: its totals, and when it is open its bills and the lines to add. --}}
@php
    // Salaries come from the employees in HR, so none is added by hand.
    $salaries = $row['topic'] === \App\Services\SalaryService::type();
    $staff = $salaries && auth()->user()->hasPermission('employees.view');
    $canAdd = $canAdd && ! $salaries;
    $bills = $staff ? $row['bills']->whereNull('employee_id') : $row['bills'];
    $mine = $canAdd && old('rows') !== null && old('topic') === $row['topic'];
    $line = fn (array $values, bool $offered, bool $on): array => $values + ['name' => '', 'amount' => '', 'project_id' => '', 'due_date' => '', 'note' => '', 'offered' => $offered, 'on' => $on, 'files' => 0];
    $blank = $line([], false, true);
    $entries = collect($row['lines'])->map(fn (array $offer): array => $line(['project_id' => $offer['project_id'] ?? ''] + $offer, true, false));
    // After an error everything that was typed comes back, apart from the photos.
    foreach ($mine ? old('rows') : [] as $typed) {
        $typed = array_map(fn ($value) => $value ?? '', array_intersect_key($typed, array_flip(['name', 'amount', 'project_id', 'due_date'])));
        $at = $entries->search(fn (array $entry): bool => $entry['offered'] && $entry['name'] === ($typed['name'] ?? ''));
        $at === false ? $entries->push($line($typed, false, true)) : $entries->put($at, ['on' => true] + $typed + $entries[$at]);
    }
    $entries = $entries->values()->map(fn (array $entry, int $index): array => ['key' => $index] + $entry);
    $lastDay = $month->endOfMonth()->min(today())->format('Y-m-d');
    $entry = 'w-full rounded-md border-blue-300 text-sm font-normal text-gray-900 disabled:bg-gray-50 disabled:text-gray-500 max-sm:min-h-11';
    $columns = 'sm:grid-cols-[1.25rem_minmax(0,1.6fr)_minmax(0,1.1fr)_8rem_9rem_5.5rem_2rem]';
@endphp
<div x-data="{ open: @js($startOpen) }" class="border-b border-blue-200" @if($startOpen) id="open-type" @endif>
    <button type="button" @click="open = ! open" :aria-expanded="open" class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 px-3 py-2.5 text-left text-sm text-gray-800 hover:bg-brand-soft max-sm:min-h-14 sm:grid-cols-[minmax(0,1.6fr)_4rem_repeat(4,minmax(0,1fr))]" :class="open && 'bg-brand-soft'">
        <span class="flex min-w-0 items-center gap-2 font-semibold text-brand">
            <svg class="h-4 w-4 shrink-0 text-accent transition-transform" :class="open && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
            <span class="min-w-0">{{ $row['topic'] }}<span class="font-normal text-gray-600 sm:hidden"> ({{ $row['count'] }})</span>
                @if($row['lines'])<span class="ml-1 whitespace-nowrap rounded-full bg-amber-200 px-2 py-0.5 text-xs font-semibold text-amber-900">{{ count($row['lines']) }} to add</span>@endif</span>
        </span>
        <span class="text-right max-sm:hidden">{{ $row['count'] ?: '-' }}</span>
        @foreach(['amount', 'paid', 'waiting', 'before'] as $column)<span class="whitespace-nowrap text-right {{ $column === 'amount' ? 'font-semibold' : 'max-sm:hidden' }}">{{ $row[$column] > 0 ? rupees($row[$column]) : '-' }}</span>@endforeach
        <span class="col-span-2 pl-6 text-xs text-gray-600 sm:hidden">{{ collect([rupees($row['paid']).' paid', $row['waiting'] > 0 ? rupees($row['waiting']).' waiting for CEO' : null, $last.' '.rupees($row['before'])])->filter()->implode(' · ') }}</span>
    </button>

    <div x-show="open" @unless($startOpen) x-cloak @endunless class="space-y-4 border-t border-blue-200 bg-white p-3 sm:pl-9">
        @if($staff)@include('hr.salaries._rows')@endif
        @if($bills->isNotEmpty())
            @if($staff)<h3 class="text-sm font-semibold text-brand">Salaries entered without an employee</h3>@endif
            <div class="overflow-x-auto">
                <table class="sheet">
                    <thead><tr><th>Name</th><th class="max-sm:hidden">Details</th><th class="max-sm:hidden">Project</th><th class="max-sm:hidden">Bill date</th><th class="max-sm:hidden">Pay by</th><th class="sheet-num">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            <tr>
                                <td><a href="{{ route('accounts.bills.show', $bill) }}" class="font-semibold text-accent hover:underline">{{ $bill->payee_name }}</a></td>
                                <td class="max-sm:hidden">{{ collect([$bill->bill_number ? 'Bill '.$bill->bill_number : null, $bill->description, $bill->files->isNotEmpty() ? 'Photo added' : null])->filter()->implode(' · ') ?: '-' }}</td>
                                <td class="max-sm:hidden">{{ $bill->place }}</td>
                                <td class="whitespace-nowrap max-sm:hidden">{{ $bill->bill_date->format('d M Y') }}</td>
                                <td class="max-sm:hidden">@include('accounts._pay_by')</td>
                                <td class="sheet-num whitespace-nowrap">{{ rupees($bill->amount) }}</td>
                                <td>@include('accounts._state', ['state' => $bill->state])@if($bill->canBePaid() && auth()->user()->hasPermission('accounts.manage')) <a href="{{ route('accounts.payments.create', ['bill' => $bill->id]) }}" class="ml-1 text-sm font-semibold text-accent hover:underline">Pay</a>@endif @include('accounts._change')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif(! $canAdd && ! $staff)
            <p class="text-sm text-gray-600">No bill in {{ $month->format('F Y') }}.</p>
        @endif

        @if($id = $unused[$row['topic']] ?? null)<x-testing-delete label="Delete this bill type" class="float-right" :url="route('accounts.monthly.remove-type', $id)" :ask="'Delete the bill type '.$row['topic'].'? It has no bills.'" />@endif
        @if($canAdd)
            <form method="POST" action="{{ route('accounts.monthly.add') }}" enctype="multipart/form-data" class="space-y-3"
                  x-data="{ rows: @js($entries->all()), blank: @js($blank), next: 1000,
                            add() { this.rows.push({ ...this.blank, key: this.next++ }); this.$nextTick(() => [...this.$root.querySelectorAll('[data-name]')].pop()?.focus()) },
                            get offered() { return this.rows.filter(row => row.offered) },
                            get all() { return this.offered.length > 0 && this.offered.every(row => row.on) },
                            set all(on) { this.offered.forEach(row => row.on = on) },
                            get chosen() { return this.rows.filter(row => row.on && (row.name || row.amount)) },
                            get total() { return this.chosen.reduce((sum, row) => sum + Number(row.amount || 0), 0) },
                            money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) } }">
                @csrf
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="topic" value="{{ $row['topic'] }}">

                <template x-if="offered.length"><div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <p class="text-gray-700">From the months before, not added in {{ $month->format('F') }} yet. Choose the ones to add and check the amount.</p>
                    <label class="flex items-center gap-2 font-semibold text-brand max-sm:min-h-11"><input type="checkbox" x-model="all" class="h-5 w-5 rounded border-blue-300 text-accent"> Choose all</label>
                </div></template>

                <div x-show="rows.length" class="divide-y divide-blue-200 rounded-lg border border-blue-200">
                    <div class="hidden gap-2 bg-brand-soft px-3 py-1.5 text-xs font-semibold text-brand sm:grid {{ $columns }}"><span></span><span>Name</span><span>Project</span><span>Amount ₹</span><span>Pay by</span><span>Photo</span><span></span></div>
                    <template x-for="(row, index) in rows" :key="row.key">
                        <div class="grid grid-cols-2 items-center gap-2 p-3 sm:py-2 {{ $columns }}" :class="row.offered && ! row.on && 'text-gray-500'">
                            <div class="max-sm:col-span-2 max-sm:-mb-1" :class="! row.offered && 'max-sm:hidden'">
                                <label x-show="row.offered" class="flex items-center gap-2 text-sm font-semibold text-brand max-sm:min-h-11"><input type="checkbox" x-model="row.on" :aria-label="'Add ' + row.name" class="h-5 w-5 rounded border-blue-300 text-accent"><span class="sm:hidden" x-text="row.name"></span></label>
                            </div>
                            <div class="min-w-0 max-sm:col-span-2">
                                <input x-show="! row.offered" data-name type="text" maxlength="255" :name="`rows[${index}][name]`" x-model="row.name" :disabled="! row.on" :required="row.amount !== ''" placeholder="Name, such as {{ $row['topic'] === 'Rent' ? 'Siddipet office' : 'who or what it is for' }}" aria-label="Name" class="{{ $entry }}">
                                <p x-show="row.offered" class="break-words text-sm font-semibold text-brand max-sm:hidden" x-text="row.name"></p>
                                <p x-show="row.note" class="text-xs text-gray-600" x-text="row.note"></p>
                            </div>
                            <label class="min-w-0 text-xs text-gray-600" :class="! row.on && 'max-sm:hidden'"><span class="sm:hidden">Project</span>
                                <select :name="`rows[${index}][project_id]`" x-model="row.project_id" :disabled="! row.on" aria-label="Project" class="{{ $entry }}">
                                    <option value="">Head Office</option>
                                    @foreach($projects as $project)<option value="{{ $project->id }}">{{ $project->project_name }}</option>@endforeach
                                </select></label>
                            <label class="min-w-0 text-xs text-gray-600" :class="! row.on && 'max-sm:hidden'"><span class="sm:hidden">Amount ₹</span>
                                <input type="number" step="0.01" min="0.01" inputmode="decimal" :name="`rows[${index}][amount]`" x-model="row.amount" :disabled="! row.on" :required="row.offered || row.name !== ''" aria-label="Amount" class="text-right {{ $entry }}"></label>
                            <label class="min-w-0 text-xs text-gray-600" :class="! row.on && 'max-sm:hidden'"><span class="sm:hidden">Pay by, if fixed</span>
                                <input type="date" :name="`rows[${index}][due_date]`" x-model="row.due_date" :disabled="! row.on" aria-label="Pay by" class="{{ $entry }}"></label>
                            <label class="min-w-0 self-end text-sm font-semibold sm:self-center" :class="row.on ? 'cursor-pointer text-accent' : 'text-gray-400 max-sm:hidden'"><span class="inline-flex items-center rounded-md px-1 focus-within:ring-2 max-sm:min-h-11" x-text="row.files ? row.files + ' added' : '+ Photo'"></span>
                                <input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" :name="`rows[${index}][files][]`" :disabled="! row.on" aria-label="Photo or PDF of the bill" class="sr-only" @change="row.files = $event.target.files.length"></label>
                            <button x-show="! row.offered" type="button" class="action-icon action-icon-danger max-sm:col-span-2 max-sm:justify-self-end" title="Remove this line" aria-label="Remove this line" @click="rows.splice(index, 1)">&times;</button>
                        </div>
                    </template>
                </div>

                <div class="flex flex-wrap items-end gap-3">
                    <button type="button" class="btn btn-secondary max-sm:min-h-11" @click="add()">+ Add a bill</button>
                    <label x-show="chosen.length" x-cloak class="text-xs font-semibold text-brand">Bill date
                        <input type="date" name="bill_date" required min="{{ $month->format('Y-m-d') }}" max="{{ $lastDay }}" value="{{ $mine ? old('bill_date') : $lastDay }}" class="mt-1 block rounded-md border-blue-300 text-sm font-normal text-gray-900 max-sm:min-h-11"></label>
                    <button x-show="chosen.length" x-cloak class="btn btn-primary max-sm:min-h-11" x-text="'Save ' + (chosen.length === 1 ? '1 bill' : chosen.length + ' bills') + ', ' + money(total)"></button>
                    <span x-show="chosen.length" x-cloak class="text-xs text-gray-600 sm:pb-2">Then the CEO approves.</span>
                    <a x-show="! chosen.length" href="{{ route('accounts.bills.create', ['kind' => 'Monthly expense', 'type' => $row['topic']]) }}" class="py-2 text-sm font-semibold text-accent hover:underline">With bill number and details</a>
                </div>
            </form>
        @endif
    </div>
</div>
