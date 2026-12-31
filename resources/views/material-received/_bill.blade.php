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
    $billErrors = collect(['items', 'items.*', 'bill_number', 'bill_total', 'other_charges', 'transport_amount', 'transport_paid_to', 'transport_paid_by', 'same_bill', 'bill_photos', 'bill_photos.*'])
        ->flatMap(fn ($key) => \Illuminate\Support\Arr::flatten($errors->get($key)))->unique();
    $transport = (float) $materialReceived->transport_amount;
    $input = 'w-full rounded-md border border-blue-300 bg-white px-1.5 py-1 text-sm font-normal text-gray-900';
@endphp

<section id="bill" class="panel scroll-mt-20">
    <h2 class="panel-title">Vendor Bill</h2>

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
                    @if((float) $materialReceived->other_charges != 0)
                        <tr><td colspan="6">Other charges</td><td class="sheet-num">{{ $money($materialReceived->other_charges) }}</td></tr>
                    @endif
                    <tr><td colspan="6" class="font-semibold">Bill {{ $materialReceived->bill_number }}, total</td><td class="sheet-num font-semibold">{{ $money($materialReceived->grand_total) }}</td></tr>
                    @if($transport > 0)
                        <tr>
                            <td colspan="6">Transport paid separately{{ $materialReceived->transport_paid_to ? ' to '.$materialReceived->transport_paid_to : '' }} (not on the vendor's bill){{ $materialReceived->transport_paid_by ? '. '.($materialReceived->transport_paid_by === 'Not paid yet' ? 'Not paid yet' : 'Paid by: '.$materialReceived->transport_paid_by) : '' }}</td>
                            <td class="sheet-num">{{ $money($transport) }}</td>
                        </tr>
                        <tr><td colspan="6" class="font-semibold">Total cost of this delivery</td><td class="sheet-num font-semibold">{{ $money($materialReceived->grand_total + $transport) }}</td></tr>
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
                          other: @js(old('other_charges', $materialReceived->other_charges === null ? '' : (float) $materialReceived->other_charges)),
                          total: @js(old('bill_total', $billed ? (float) $materialReceived->grand_total : '')),
                          transport: @js(old('transport_amount', $transport ?: '')),
                          files: [],
                          round(value, places = 2) { return Number(Math.round(Number(value + 'e' + places)) + 'e-' + places) || 0 },
                          fromRate(row) { row.amount = row.rate === '' ? '' : this.round(row.quantity * row.rate - Number(row.discount || 0)) },
                          fromAmount(row) { row.rate = row.amount === '' || ! row.quantity ? '' : this.round((Number(row.amount) + Number(row.discount || 0)) / row.quantity, 4) },
                          line(row) { return this.round(Number(row.amount || 0) + this.round(Number(row.amount || 0) * Number(row.tax || 0) / 100)) },
                          get sum() { return this.round(this.rows.reduce((sum, row) => sum + this.line(row), 0) + Number(this.other || 0)) },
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
                                <tr>
                                    <td colspan="6">Other charges on this bill: loading, round-off (use minus to reduce)</td>
                                    <td><input type="number" step="0.01" style="min-width:5.5rem" class="{{ $input }}" aria-label="Other charges" name="other_charges" x-model="other"></td>
                                </tr>
                                <tr><td colspan="6" class="font-semibold">Vendor bill, total entered</td><td class="sheet-num font-semibold" x-text="money(sum)"></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-4 {{ $billImages->isEmpty() ? 'lg:grid-cols-3' : '' }}">
                        <div class="min-w-0 space-y-4 {{ $billImages->isEmpty() ? 'lg:col-span-2' : '' }}">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label class="text-sm font-semibold text-brand">Bill number
                                    <input type="text" name="bill_number" maxlength="255" required class="mt-1 {{ $input }}" value="{{ old('bill_number', $materialReceived->bill_number) }}">
                                </label>
                                <label class="text-sm font-semibold text-brand">Total on the bill ₹
                                    <input type="number" step="0.01" min="0" name="bill_total" required class="mt-1 {{ $input }}" x-model="total">
                                </label>
                            </div>

                            <fieldset class="rounded-lg border border-gold bg-gold-soft px-3 pb-3 pt-1">
                                <legend class="px-1 text-sm font-semibold text-brand">Transport paid separately</legend>
                                <p class="mb-2 text-xs text-gray-700">Auto or lorry that we paid, not on the vendor's bill. It counts in the project's cost, not in what the vendor is owed.</p>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <label class="text-sm font-semibold text-brand">Amount ₹
                                        <input type="number" step="0.01" min="0" name="transport_amount" class="mt-1 {{ $input }}" x-model="transport">
                                    </label>
                                    <label class="text-sm font-semibold text-brand">Paid to
                                        <input type="text" name="transport_paid_to" maxlength="255" placeholder="Auto driver" class="mt-1 {{ $input }}" value="{{ old('transport_paid_to', $materialReceived->transport_paid_to) }}">
                                    </label>
                                    <label class="text-sm font-semibold text-brand">Paid by
                                        <select name="transport_paid_by" class="mt-1 {{ $input }}">
                                            <option value="">Choose</option>
                                            @foreach(\App\Models\MaterialReceived::TRANSPORT_PAYERS as $payer)
                                                <option @selected(old('transport_paid_by', $materialReceived->transport_paid_by) === $payer)>{{ $payer }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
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
                                <div class="flex justify-between gap-2"><dt>Transport paid separately</dt><dd class="whitespace-nowrap font-semibold" x-text="money(transport || 0)"></dd></div>
                                <div class="flex items-baseline justify-between gap-2 border-t border-blue-200 pt-2 font-bold"><dt>Total cost of this delivery</dt><dd class="whitespace-nowrap text-lg" x-text="money(round(sum + Number(transport || 0)))"></dd></div>
                            </dl>
                            <p class="mt-3 rounded-md bg-red-50 px-2 py-1.5 font-semibold text-red-700" x-show="total !== '' && difference !== 0" x-text="'Difference from the bill: ' + money(difference)"></p>
                            <p class="mt-3 rounded-md bg-green-100 px-2 py-1.5 font-semibold text-green-800" x-show="total !== '' && difference === 0">&#10003; Matches the bill total</p>
                            @if($errors->has('same_bill'))
                                <label class="mt-3 flex items-start gap-2 font-semibold text-amber-800">
                                    <input type="checkbox" name="same_bill" value="1" class="mt-0.5"> Yes, this bill covers both deliveries. I entered only this delivery's part.
                                </label>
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
