{{-- The accountant copies the vendor's bill here, with its photo beside the items. --}}
@php
    $billed = $materialReceived->grand_total !== null;
    $money = fn ($value) => '₹ '.number_format((float) $value, 2);
    $rows = $billRows;
    foreach (old('items', []) as $index => $typed) {
        if (isset($rows[$index])) {
            $rows[$index] = array_merge($rows[$index], collect($typed)->only(['rate', 'discount', 'amount', 'tax'])->map(fn ($value) => $value ?? '')->all());
        }
    }
    $billPhotos = $materialReceived->photos->where('photo_type', 'Bill / Invoice');
    $billPdfs = $billPhotos->where('mime_type', 'application/pdf');
    $billImages = $billPhotos->diff($billPdfs);
    $billErrors = collect(['items', 'items.*', 'vendor_id', 'bill_number', 'bill_total', 'bill_date', 'charges', 'charges.*', 'separate', 'separate.*', 'same_bill', 'bill_photos', 'bill_photos.*', 'payment', 'part_amount', 'pay_by'])
        ->flatMap(fn ($key) => \Illuminate\Support\Arr::flatten($errors->get($key)))->unique();
    $charges = $materialReceived->charges;
    $separate = $charges->where('paid_separately', true);
    $keyed = fn ($rows) => collect($rows)->values()->map(fn ($row, $key) => ['key' => $key] + $row)->all();
    // What was typed comes back after an error; an empty field comes back as null.
    $chargeRows = $keyed(old('charges')
        ? array_map(fn ($row) => ['name' => $row['name'] ?? '', 'fixed' => in_array($row['name'] ?? '', [...\App\Models\MaterialReceivedCharge::USUAL, \App\Models\MaterialReceivedCharge::ROUND_OFF], true), 'amount' => $row['amount'] ?? '', 'tax' => $row['tax'] ?? ''], old('charges'))
        : $billCharges);
    $separateRows = $keyed(old('bill_total') !== null
        ? array_map(fn ($row) => array_map(fn ($value) => $value ?? '', $row), old('separate', []))
        : $separate->map(fn ($charge) => ['id' => $charge->id, 'name' => $charge->name, 'amount' => (float) $charge->amount, 'paid_to' => $charge->paid_to ?? '', 'paid_by' => $charge->paid_by ?? '']));
    $accountBill = $materialReceived->accountBill;
    $paidBefore = $accountBill?->paid_amount ?? 0;
    $input = 'w-full rounded-md border border-blue-300 bg-white px-1.5 py-1 text-sm font-normal text-gray-900';
@endphp

<section id="bill" class="panel scroll-mt-20">
    <h2 class="panel-title">Vendor Bill</h2>

    @if($materialReceived->accountBill && auth()->user()->hasPermission('accounts.view'))
        <p class="mb-3 rounded-lg bg-brand-soft px-3 py-2 text-sm text-brand">
            In Accounts as <a href="{{ route('accounts.bills.show', $materialReceived->accountBill) }}" class="font-semibold text-accent hover:underline">{{ $materialReceived->accountBill->number }}</a>.
            {{ $accountBill->balance > 0 ? rupees($accountBill->balance).' left to pay, by '.$accountBill->due_date->format('d M Y') : 'Paid in full' }}.
        </p>
    @endif

    @if($billed)
        <div class="overflow-x-auto">
            <table class="sheet">
                <thead><tr><th>Material</th><th class="sheet-num">Quantity</th><th class="sheet-num">Rate</th><th class="sheet-num">Discount</th><th class="sheet-num">GST %</th><th class="sheet-num">GST</th><th class="sheet-num">Total</th></tr></thead>
                <tbody>
                    @foreach($materialReceived->items as $item)
                        <tr>
                            <td>{{ $item->display_name }}</td>
                            <td class="sheet-num">{{ formatQuantity($item->accepted_quantity) }} {{ $item->unit?->unit_code }}</td>
                            <td class="sheet-num">{{ $item->rate === null ? '-' : $money($item->rate) }}</td>
                            <td class="sheet-num">{{ $money($item->discount_amount) }}</td>
                            <td class="sheet-num">{{ (float) $item->tax_percent }}</td>
                            <td class="sheet-num">{{ $money($item->tax_amount) }}</td>
                            <td class="sheet-num">{{ $money($item->line_amount) }}</td>
                        </tr>
                    @endforeach
                    @foreach($charges->where('paid_separately', false) as $charge)
                        <tr>
                            <td colspan="4">{{ $charge->name }}</td>
                            <td class="sheet-num">{{ (float) $charge->tax_percent }}</td>
                            <td class="sheet-num">{{ $money($charge->tax_amount) }}</td>
                            <td class="sheet-num">{{ $money($charge->amount + $charge->tax_amount) }}</td>
                        </tr>
                    @endforeach
                    <tr><td colspan="6" class="font-semibold">Bill {{ $materialReceived->bill_number }}, total</td><td class="sheet-num font-semibold">{{ $money($materialReceived->grand_total) }}</td></tr>
                    @if($separate->isNotEmpty())
                        @foreach($separate as $charge)
                            <tr>
                                <td colspan="6">{{ $charge->name }}
                                    <span class="text-xs text-gray-600">{{ collect(["Not on the vendor's bill", $charge->paid_to ? 'Paid to: '.$charge->paid_to : null, $charge->accountBill ? ($charge->accountBill->balance <= 0 ? 'Paid' : ($charge->accountBill->saidPaid() ? 'Accounts paid it by UPI, payment not entered yet' : ($charge->paid_by === \App\Models\MaterialReceivedCharge::BY_ENGINEER ? $charge->paid_by : 'Not paid yet'))) : (\App\Models\MaterialReceivedCharge::PAYER_LABELS[$charge->paid_by] ?? null)])->filter()->implode('. ') }}</span></td>
                                <td class="sheet-num">{{ $money($charge->amount) }}</td>
                            </tr>
                        @endforeach
                        <tr><td colspan="6" class="font-semibold">Total cost of this delivery</td><td class="sheet-num font-semibold">{{ $money($materialReceived->grand_total + $separate->sum('amount')) }}</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    @endif

    @if($canVerifyAccounts)
        <details class="mt-3 print:hidden" @if(! $billed || $billErrors->isNotEmpty()) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-accent">{{ $billed ? 'Correct the amounts' : 'Enter the amounts from the bill' }}</summary>

            @foreach($billPdfs as $pdf)
                <a href="{{ $pdf->file_url }}" target="_blank" rel="noopener noreferrer" class="mt-3 block text-sm font-semibold text-accent hover:underline">Open bill PDF: {{ $pdf->original_name }}</a>
            @endforeach

            @if($billErrors->isNotEmpty())
                <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    @foreach($billErrors as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @endif

            <div class="mt-3 grid grid-cols-1 gap-5 {{ $billImages->isNotEmpty() ? 'xl:grid-cols-[17rem_minmax(0,1fr)]' : '' }}">
                @if($billImages->isNotEmpty())
                    <div>
                        @foreach($billImages as $photo)
                            <a href="{{ $photo->file_url }}" target="_blank" rel="noopener noreferrer" class="mb-3 block">
                                <img src="{{ $photo->file_url }}" alt="Bill" class="w-full rounded-lg border border-blue-200">
                            </a>
                        @endforeach
                    </div>
                @endif

                <form method="POST" enctype="multipart/form-data" class="min-w-0"
                      action="{{ route('material-received.accountant-verify', $materialReceived) }}"
                      x-data="{
                          rows: @js($rows),
                          charges: @js($chargeRows),
                          separate: @js($separateRows),
                          next: 1000,
                          blank(name = '') { return { key: this.next++, id: '', name: name, fixed: false, amount: '', tax: '', paid_to: '', paid_by: '' } },
                          total: @js(old('bill_total', $billed ? (float) $materialReceived->grand_total : '')),
                          files: [],
                          payment: @js(old('payment', 'unpaid')),
                          part: @js(old('part_amount', '')),
                          paidBefore: {{ (float) $paidBefore }},
                          round(value, places = 2) { return Number(Math.round(Number(value + 'e' + places)) + 'e-' + places) || 0 },
                          fromRate(row) { row.amount = row.rate === '' ? '' : this.round(row.quantity * row.rate - Number(row.discount || 0)) },
                          fromAmount(row) { row.rate = row.amount === '' || ! row.quantity ? '' : this.round((Number(row.amount) + Number(row.discount || 0)) / row.quantity, 4) },
                          line(row) { return this.round(Number(row.amount || 0) + this.round(Number(row.amount || 0) * Number(row.tax || 0) / 100)) },
                          get sum() { return this.round([...this.rows, ...this.charges].reduce((sum, row) => sum + this.line(row), 0)) },
                          get separateSum() { return this.round(this.separate.reduce((sum, row) => sum + Number(row.amount || 0), 0)) },
                          get difference() { return this.round(Number(this.total || 0) - this.sum) },
                          money(value) { return '₹ ' + Number(value).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
                      }">
                    @csrf
                    @method('PATCH')

                    <div class="overflow-x-auto">
                        <table class="sheet">
                            <thead><tr><th>Material</th><th class="sheet-num">Accepted</th><th class="sheet-num">Rate</th><th class="sheet-num">Discount</th><th class="sheet-num">Before GST</th><th class="sheet-num">GST %</th><th class="sheet-num">Total</th></tr></thead>
                            <tbody>
                                <template x-for="(row, index) in rows" :key="row.id">
                                    <tr>
                                        <td style="min-width:8rem">
                                            <input type="hidden" :name="`items[${index}][id]`" :value="row.id">
                                            <span x-text="row.name"></span>
                                            <div class="text-xs text-gray-500" x-show="row.hint" x-text="row.hint"></div>
                                            <div class="text-xs font-semibold text-amber-800" x-show="row.last_rate && Number(row.rate) > row.last_rate" x-text="'Higher than the last bill, ' + money(row.last_rate)"></div>
                                        </td>
                                        <td class="sheet-num"><span x-text="row.quantity"></span> <span x-text="row.unit"></span></td>
                                        <td><input type="number" step="any" min="0" style="min-width:5rem" class="{{ $input }}" aria-label="Rate" :name="`items[${index}][rate]`" x-model="row.rate" @input="fromRate(row)"></td>
                                        <td><input type="number" step="0.01" min="0" style="min-width:4rem" class="{{ $input }}" aria-label="Discount" :name="`items[${index}][discount]`" x-model="row.discount" @input="fromRate(row)"></td>
                                        <td><input type="number" step="0.01" min="0" required style="min-width:5.5rem" class="{{ $input }}" aria-label="Amount before GST" :name="`items[${index}][amount]`" x-model="row.amount" @input="fromAmount(row)"></td>
                                        <td><input type="number" step="any" min="0" max="100" style="min-width:3.5rem" class="{{ $input }}" aria-label="GST percent" :name="`items[${index}][tax]`" x-model="row.tax"></td>
                                        <td class="sheet-num" x-text="money(line(row))"></td>
                                    </tr>
                                </template>
                                <template x-for="(charge, index) in charges" :key="charge.key">
                                    <tr>
                                        <td colspan="4">
                                            <template x-if="charge.fixed">
                                                <span><input type="hidden" :name="`charges[${index}][name]`" :value="charge.name"><span x-text="charge.name"></span><span class="text-xs text-gray-600" x-show="charge.name === 'Round-off'"> (use minus to reduce)</span></span>
                                            </template>
                                            <template x-if="! charge.fixed">
                                                <span class="flex items-center gap-2">
                                                    <input type="text" maxlength="100" placeholder="Name of the charge" list="charge-names" class="max-w-xs {{ $input }}" aria-label="Name of the charge" :name="`charges[${index}][name]`" x-model="charge.name">
                                                    <button type="button" class="text-xs font-semibold text-red-700 hover:underline" @click="charges.splice(index, 1)">Remove</button>
                                                </span>
                                            </template>
                                        </td>
                                        <td><input type="number" step="0.01" style="min-width:5.5rem" class="{{ $input }}" :aria-label="charge.name + ' before GST'" :name="`charges[${index}][amount]`" x-model="charge.amount"></td>
                                        <td><input type="number" step="any" min="0" max="100" style="min-width:3.5rem" class="{{ $input }}" :aria-label="charge.name + ' GST percent'" :name="`charges[${index}][tax]`" x-model="charge.tax"></td>
                                        <td class="sheet-num" x-text="money(line(charge))"></td>
                                    </tr>
                                </template>
                                <tr>
                                    <td colspan="7"><button type="button" class="text-sm font-semibold text-accent hover:underline" @click="charges.splice(charges.length - 1, 0, blank())">+ Add another charge on this bill</button></td>
                                </tr>
                                <tr><td colspan="6" class="font-semibold">Vendor bill, total entered</td><td class="sheet-num font-semibold" x-text="money(sum)"></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-4 {{ $billImages->isEmpty() ? 'lg:grid-cols-3' : '' }}">
                        <div class="min-w-0 space-y-4 {{ $billImages->isEmpty() ? 'lg:col-span-2' : '' }}">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                @if($billVendors->isNotEmpty())
                                    <label class="text-sm font-semibold text-brand sm:col-span-3">Vendor printed on the bill
                                        <select name="vendor_id" @required(! $materialReceived->vendor_name) class="mt-1 {{ $input }} pr-8">
                                            <option value="">{{ $materialReceived->vendor_name ?: 'Choose the vendor' }}</option>
                                            @foreach($billVendors as $id => $name)<option value="{{ $id }}" @selected(old('vendor_id') == $id)>{{ $name }}</option>@endforeach
                                        </select>
                                    </label>
                                @endif
                                <label class="text-sm font-semibold text-brand">Bill number
                                    <input type="text" name="bill_number" maxlength="100" required class="mt-1 {{ $input }}" value="{{ old('bill_number', $materialReceived->bill_number) }}">
                                </label>
                                <label class="text-sm font-semibold text-brand">Bill date
                                    <input type="date" name="bill_date" max="{{ today()->format('Y-m-d') }}" class="mt-1 {{ $input }}" value="{{ old('bill_date', ($materialReceived->bill_date ?? $materialReceived->received_date)?->format('Y-m-d')) }}">
                                </label>
                                <label class="text-sm font-semibold text-brand">Total on the bill ₹
                                    <input type="number" step="0.01" min="0" name="bill_total" required class="mt-1 {{ $input }}" x-model="total">
                                </label>
                            </div>

                            <fieldset class="rounded-lg border border-gold bg-gold-soft px-3 pb-3 pt-1">
                                <legend class="px-1 text-sm font-semibold text-brand">Paid separately, not on the vendor's bill</legend>
                                <p class="mb-2 text-xs text-gray-700">Auto, hamali or loading that we paid ourselves. It counts in the project's cost, not in what the vendor is owed.</p>
                                <div class="space-y-2">
                                    <template x-for="(charge, index) in separate" :key="charge.key">
                                        <div class="grid grid-cols-2 items-end gap-2 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,.7fr)_minmax(0,.9fr)_minmax(0,1.6fr)_2rem]">
                                            <label class="text-xs font-semibold text-brand">Charge
                                                <input type="hidden" :name="`separate[${index}][id]`" :value="charge.id">
                                                <input type="text" maxlength="100" list="charge-names" class="mt-0.5 {{ $input }}" :name="`separate[${index}][name]`" x-model="charge.name">
                                            </label>
                                            <label class="text-xs font-semibold text-brand">Amount ₹
                                                <input type="number" step="0.01" min="0" class="mt-0.5 {{ $input }}" :name="`separate[${index}][amount]`" x-model="charge.amount">
                                            </label>
                                            <label class="text-xs font-semibold text-brand">Paid to
                                                <input type="text" maxlength="255" class="mt-0.5 {{ $input }}" :name="`separate[${index}][paid_to]`" x-model="charge.paid_to">
                                            </label>
                                            <label class="text-xs font-semibold text-brand">Paid by
                                                <select class="mt-0.5 {{ $input }} pr-8" :name="`separate[${index}][paid_by]`" x-model="charge.paid_by">
                                                    <option value="">Choose</option>
                                                    @foreach(\App\Models\MaterialReceivedCharge::PAYER_LABELS as $payer => $payerLabel)<option value="{{ $payer }}">{{ $payerLabel }}</option>@endforeach
                                                </select>
                                            </label>
                                            <button type="button" class="action-icon action-icon-danger" title="Remove this charge" aria-label="Remove this charge" @click="separate.splice(index, 1)">&times;</button>
                                        </div>
                                    </template>
                                </div>
                                <datalist id="charge-names">@foreach(\App\Models\MaterialReceivedCharge::SUGGESTED as $name)<option value="{{ $name }}">@endforeach</datalist>
                                <button type="button" class="mt-2 text-sm font-semibold text-accent hover:underline" @click="separate.push(blank())">+ Add a charge paid separately</button>
                            </fieldset>

                            <label class="flex cursor-pointer items-center gap-3 rounded-lg border-2 border-dashed border-blue-300 bg-brand-soft/50 px-4 py-3 text-sm hover:border-accent hover:bg-brand-soft focus-within:border-accent">
                                <svg class="h-7 w-7 shrink-0 text-accent" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 16v2.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V16"/></svg>
                                <span class="min-w-0">
                                    <span class="block font-semibold text-brand">{{ $billPhotos->isEmpty() ? 'Add the bill photo or PDF' : 'Add another bill photo or PDF' }}</span>
                                    <span class="block break-words text-xs text-gray-600" x-text="files.length ? files.join(', ') : 'Click to choose. Photo or PDF, up to 10 MB each'"></span>
                                </span>
                                <input type="file" name="bill_photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" @change="files = Array.from($event.target.files, file => file.name)">
                            </label>
                        </div>

                        <div class="flex flex-col rounded-lg border border-blue-200 bg-brand-soft p-4 text-sm text-brand">
                            <dl class="space-y-2">
                                <div class="flex justify-between gap-2"><dt>Vendor bill</dt><dd class="whitespace-nowrap font-semibold" x-text="money(sum)"></dd></div>
                                <template x-for="charge in separate.filter(row => Number(row.amount))" :key="charge.key">
                                    <div class="flex justify-between gap-2"><dt class="min-w-0 break-words" x-text="charge.name || 'Charge without a name'"></dt><dd class="whitespace-nowrap font-semibold" x-text="money(charge.amount)"></dd></div>
                                </template>
                                <div class="flex items-baseline justify-between gap-2 border-t border-blue-200 pt-2 font-bold"><dt>Total cost of this delivery</dt><dd class="whitespace-nowrap text-lg" x-text="money(round(sum + separateSum))"></dd></div>
                            </dl>
                            <p class="mt-3 rounded-md bg-red-50 px-2 py-1.5 font-semibold text-red-700" x-show="total !== '' && difference !== 0" x-text="'Difference from the bill: ' + money(difference)"></p>
                            <p class="mt-3 rounded-md bg-green-100 px-2 py-1.5 font-semibold text-green-800" x-show="total !== '' && difference === 0">&#10003; Matches the bill total</p>
                            @if($errors->has('same_bill'))
                                <label class="mt-3 flex items-start gap-2 font-semibold text-amber-800">
                                    <input type="checkbox" name="same_bill" value="1" class="mt-0.5"> Yes, this bill covers both deliveries. I entered only this delivery's part.
                                </label>
                            @endif
                            @if((! $billed || ($accountBill?->balance ?? 0) > 0) && auth()->user()->hasPermission('accounts.manage'))
                                <fieldset class="mt-4">
                                    <legend class="font-semibold">{{ $paidBefore > 0 ? 'Is the rest paid?' : 'Is this bill paid?' }}</legend>
                                    @if($paidBefore > 0)<p class="text-xs">{{ rupees($paidBefore) }} is paid already.</p>@endif
                                    @foreach(['unpaid' => 'Unpaid', 'partly' => 'Partly paid', 'paid' => 'Paid in full'] as $answer => $answerLabel)
                                        <label class="mt-1 flex items-center gap-2 max-sm:min-h-10"><input type="radio" name="payment" value="{{ $answer }}" x-model="payment" class="border-blue-300 text-accent"> {{ $answerLabel }}</label>
                                    @endforeach
                                    <label class="mt-2 block font-semibold" x-show="payment === 'partly'" x-cloak>{{ $paidBefore > 0 ? 'Amount paid now ₹' : 'Amount paid ₹' }}
                                        <input type="number" name="part_amount" step="0.01" min="0.01" inputmode="decimal" class="mt-1 {{ $input }}" x-model="part" :required="payment === 'partly'" :disabled="payment !== 'partly'">
                                        {{-- A bill shared by two deliveries has more in it than this page shows. --}}
                                        @unless($errors->has('same_bill') || ($accountBill?->receipts()->count() ?? 1) > 1)<span class="block text-xs font-normal" x-show="Number(part) > 0 && round(sum - paidBefore - part) >= 0" x-text="money(round(sum - paidBefore - part)) + ' stays to be paid'"></span>@endunless
                                    </label>
                                    <p class="mt-1 text-xs" x-show="payment !== 'unpaid'" x-cloak>After saving you enter how it was paid.</p>
                                    <label class="mt-3 block font-semibold" x-show="payment !== 'paid'">Pay by
                                        <input type="date" name="pay_by" class="mt-1 {{ $input }}" value="{{ old('pay_by', $accountBill?->pay_by_chosen ? $accountBill->due_date->format('Y-m-d') : '') }}">
                                        <span class="block text-xs font-normal">The latest day the vendor waits. Empty: {{ $materialReceived->vendor?->credit_days ?: config('accounts.days_to_pay') }} days after the bill date.</span>
                                    </label>
                                </fieldset>
                            @endif
                            <div class="mt-auto pt-4">
                                <button type="submit" class="btn btn-primary w-full max-sm:min-h-11">{{ $billed ? 'Save amounts' : 'Save and verify bill' }}</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </details>
    @endif
</section>
