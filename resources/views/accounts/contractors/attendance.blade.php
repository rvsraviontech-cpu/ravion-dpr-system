@extends('layouts.app')

@section('content')
@php
    $field = 'mt-1 w-full rounded-lg border-blue-300 text-sm font-normal text-gray-900';
    $label = 'block text-sm font-semibold text-brand';
    $missing = $labour->where('missing', true);
    $chosen = old('labour', $labour->where('missing', false)->pluck('id')->all());
    $date = fn ($value) => date('d M Y', strtotime($value));
@endphp
<div class="bright mx-auto max-w-full space-y-5">
    <div class="page-hero flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <h1>Labour bill of {{ $contractor->contractor_name }}</h1>
            <p class="mt-1 text-sm text-blue-100">From approved attendance, at each person's own rate.</p>
        </div>
        <a href="{{ route('accounts.contractors.show', $contractor) }}" class="btn btn-secondary max-sm:min-h-11">Back</a>
    </div>

    @include('accounts._messages')

    <form method="GET" class="panel grid grid-cols-2 items-end gap-3 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
        <label class="{{ $label }} max-lg:col-span-2">Project
            <select name="project_id" class="{{ $field }}">@foreach($projects as $id => $name)<option value="{{ $id }}" @selected($id == $projectId)>{{ $name }}</option>@endforeach</select>
        </label>
        <label class="{{ $label }}">From<input type="date" name="from" value="{{ $from }}" class="{{ $field }}"></label>
        <label class="{{ $label }}">To<input type="date" name="to" value="{{ $to }}" class="{{ $field }}"></label>
        <button class="btn btn-secondary max-lg:col-span-2 max-sm:min-h-11">Show</button>
    </form>

    @if($changed->isNotEmpty())
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-semibold">Attendance was corrected after it was billed. Use "Correction" below to set it right:</p>
            <ul class="mt-1 list-disc pl-5">@foreach($changed->take(20) as $row)<li>{{ $row['labour']->full_name }}, {{ $date($row['date']) }}: billed {{ formatQuantity($row['billed']->days) }} day and {{ formatQuantity($row['billed']->ot_hours) }} h overtime, now {{ formatQuantity($row['days']) }} and {{ formatQuantity($row['hours']) }} h</li>@endforeach</ul>
        </div>
    @endif
    @if($twice->isNotEmpty())
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900"><span class="font-semibold">Marked present at two projects on the same day, counted once:</span> {{ $twice->take(10)->implode('; ') }}{{ $twice->count() > 10 ? ' and '.($twice->count() - 10).' more' : '' }}.</div>
    @endif
    @if($paidDirectly->isNotEmpty())
        <p class="rounded-lg bg-brand-soft px-4 py-3 text-sm text-brand">{{ $paidDirectly->count() }} {{ $paidDirectly->count() === 1 ? 'day is' : 'days are' }} left out, because the company already paid {{ $paidDirectly->count() === 1 ? 'it' : 'them' }} through a labour register.</p>
    @endif

    @if($missing->isNotEmpty())
        <form method="POST" action="{{ route('accounts.contractors.rates', $contractor) }}" class="panel">
            @csrf @method('PATCH')
            <h2 class="panel-title">Rate missing<p>These people have no day rate in Labour Master. Enter it once, and it is saved there.</p></h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach($missing as $person)
                    <label class="{{ $label }}">{{ $person['name'] }}<input type="number" name="rates[{{ $person['id'] }}]" step="0.01" min="0.01" inputmode="decimal" placeholder="₹ per day" class="{{ $field }}"></label>
                @endforeach
            </div>
            <button class="btn btn-primary mt-3 max-sm:min-h-11">Save rates</button>
        </form>
    @endif

    @if($labour->isEmpty())
        <p class="panel py-8 text-center text-sm text-brand">No approved days to bill between {{ $date($from) }} and {{ $date($to) }}.</p>
    @else
        <form method="POST" action="{{ route('accounts.contractors.attendance.bill', $contractor) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-5 lg:grid-cols-3"
              x-data="{
                  people: @js($labour->mapWithKeys(fn ($person) => [$person['id'] => ['days' => $person['days'], 'wages' => $person['wages'], 'overtime' => $person['overtime']]])),
                  chosen: @js(array_map('strval', $chosen)), commission: @js(old('commission_percent', (float) $contractor->commission_percent)),
                  hold: @js(old('hold_percent', (float) $contractor->hold_percent)), adjustment: @js(old('adjustment', '')), theirs: '',
                  round(value) { return Number(Math.round(Number(value + 'e2')) + 'e-2') || 0 },
                  sum(key) { return this.round(this.chosen.reduce((sum, id) => sum + Number(this.people[id]?.[key] ?? 0), 0)) },
                  get fee() { return this.round(this.round(this.sum('wages') + this.sum('overtime')) * Number(this.commission || 0) / 100) },
                  get total() { return this.round(this.sum('wages') + this.sum('overtime') + this.fee + Number(this.adjustment || 0)) },
                  get held() { return this.round(this.total * Number(this.hold || 0) / 100) },
                  get difference() { return this.round(Number(this.theirs || 0) - this.total) },
                  money(value) { return '₹' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
              }">
            @csrf
            <input type="hidden" name="project_id" value="{{ $projectId }}">
            <input type="hidden" name="from" value="{{ $from }}">
            <input type="hidden" name="to" value="{{ $to }}">
            <input type="hidden" name="total" :value="total">

            <section class="panel min-w-0 lg:col-span-2">
                <h2 class="panel-title">{{ $projects[$projectId] }}, {{ $date($from) }} to {{ $date($to) }}<p>Compare the days with the contractor's list. Open "dates" under a name to find a difference.</p></h2>
                <div class="overflow-x-auto">
                    <table class="sheet">
                        <thead><tr>
                            <th><input type="checkbox" aria-label="Choose all" class="rounded border-blue-300 text-accent" :checked="chosen.length === {{ $labour->where('missing', false)->count() }}" @change="chosen = $event.target.checked ? @js($labour->where('missing', false)->pluck('id')->map(fn ($id) => (string) $id)->values()) : []"></th>
                            <th>Name</th><th class="sheet-num">Days</th><th class="sheet-num">Day rate</th><th class="sheet-num max-sm:hidden">Overtime</th><th class="sheet-num">Amount</th>
                        </tr></thead>
                        <tbody>
                            @foreach($labour as $person)
                                <tr>
                                    <td><input type="checkbox" name="labour[]" value="{{ $person['id'] }}" x-model="chosen" @disabled($person['missing']) aria-label="{{ $person['name'] }}" class="h-5 w-5 rounded border-blue-300 text-accent"></td>
                                    <td>{{ $person['name'] }} @include('accounts.contractors._days', ['rows' => $person['rows']])</td>
                                    <td class="sheet-num">{{ formatQuantity($person['days']) }}</td>
                                    <td class="sheet-num">@if($person['missing'])<span class="font-semibold text-red-700">Missing</span>@else{{ $person['rates'] ? collect($person['rates'])->map(fn ($rate) => rupees($rate))->implode(', ') : '-' }}@endif</td>
                                    <td class="sheet-num max-sm:hidden">@if($person['hours'] > 0 || $person['overtime'] > 0){{ formatQuantity($person['hours']) }} h<div class="whitespace-nowrap text-xs text-gray-600">{{ rupees($person['overtime']) }}</div>@else-@endif</td>
                                    <td class="sheet-num whitespace-nowrap">{{ $person['missing'] ? '-' : rupees($person['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($jobs->isNotEmpty())
                    <p class="mt-4 rounded-lg border border-yellow-300 bg-yellow-50 px-3 py-2 text-sm text-yellow-900">This contractor has a contract on this project. Bill only the days that the contract does not pay for.</p>
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer font-semibold text-accent">These days are already paid by the contract</summary>
                        <div class="mt-2 flex flex-col gap-2 rounded-lg bg-brand-soft p-3 sm:flex-row sm:items-end">
                            <label class="{{ $label }} flex-1">Covered by
                                <select name="job_id" class="{{ $field }}"><option value="">Choose the contract</option>@foreach($jobs as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                            </label>
                            <button class="btn btn-secondary max-sm:min-h-11" formnovalidate formaction="{{ route('accounts.contractors.attendance.cover', $contractor) }}" :disabled="! chosen.length">Do not bill the chosen people</button>
                        </div>
                    </details>
                @endif
            </section>

            <section class="panel space-y-4 self-start">
                <h2 class="panel-title">Bill</h2>
                <dl class="space-y-2 text-sm text-brand">
                    <div class="flex justify-between gap-2"><dt>Wages, <span x-text="sum('days')"></span> days</dt><dd class="font-semibold" x-text="money(sum('wages'))"></dd></div>
                    <div class="flex justify-between gap-2"><dt>Overtime</dt><dd class="font-semibold" x-text="money(sum('overtime'))"></dd></div>
                    <div class="flex justify-between gap-2" x-show="fee"><dt>Commission</dt><dd class="font-semibold" x-text="money(fee)"></dd></div>
                    <div class="flex justify-between gap-2" x-show="Number(adjustment)"><dt>Correction</dt><dd class="font-semibold" x-text="money(adjustment)"></dd></div>
                    <div class="flex items-baseline justify-between gap-2 border-t border-blue-200 pt-2 font-bold"><dt>Total</dt><dd class="text-lg" x-text="money(total)"></dd></div>
                    <div class="flex justify-between gap-2" x-show="held"><dt>Held back</dt><dd class="font-semibold" x-text="money(held)"></dd></div>
                    <div class="flex justify-between gap-2" x-show="held"><dt>Can be paid now</dt><dd class="font-semibold" x-text="money(round(total - held))"></dd></div>
                </dl>

                <label class="{{ $label }}">Total on the contractor's own bill <span class="font-normal text-gray-600">(to compare)</span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" x-model="theirs" class="{{ $field }}">
                </label>
                <p class="rounded-md bg-red-50 px-2 py-1.5 text-sm font-semibold text-red-700" x-show="theirs !== '' && difference !== 0" x-text="'The contractor asks ' + money(Math.abs(difference)) + (difference > 0 ? ' more' : ' less') + ' than the attendance'"></p>
                <p class="rounded-md bg-green-100 px-2 py-1.5 text-sm font-semibold text-green-800" x-show="theirs !== '' && difference === 0">&#10003; Both totals are the same</p>

                <div class="grid grid-cols-2 gap-3">
                    <label class="{{ $label }}">Commission %<input type="number" name="commission_percent" step="0.01" min="0" max="100" x-model="commission" class="{{ $field }}"></label>
                    <label class="{{ $label }}">Hold back %<input type="number" name="hold_percent" step="0.01" min="0" max="100" x-model="hold" class="{{ $field }}"></label>
                    <label class="{{ $label }}">Correction ₹<input type="number" name="adjustment" step="0.01" x-model="adjustment" placeholder="+ or -" class="{{ $field }}"></label>
                    <label class="{{ $label }}">Bill date<input type="date" name="bill_date" required max="{{ today()->format('Y-m-d') }}" value="{{ old('bill_date', today()->format('Y-m-d')) }}" class="{{ $field }}"></label>
                </div>
                <label class="{{ $label }}" x-show="Number(adjustment)">Why is it corrected?<input type="text" name="adjustment_reason" maxlength="200" value="{{ old('adjustment_reason') }}" class="{{ $field }}" :required="Number(adjustment) !== 0"></label>
                <label class="{{ $label }}">Bill number <span class="font-normal text-gray-600">(if there is one)</span><input type="text" name="bill_number" maxlength="100" value="{{ old('bill_number') }}" class="{{ $field }}"></label>
                @include('accounts._upload', ['label' => "Add the contractor's bill"])
                <button class="btn btn-primary w-full min-h-11" :disabled="! chosen.length || total <= 0">Save the bill</button>
            </section>
        </form>
    @endif
</div>
@endsection
