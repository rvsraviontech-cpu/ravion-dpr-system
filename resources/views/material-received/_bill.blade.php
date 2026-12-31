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
    $billErrors = collect(['items', 'items.*', 'bill_number', 'bill_total', 'other_charges', 'same_bill', 'bill_photos', 'bill_photos.*'])
        ->flatMap(fn ($key) => \Illuminate\Support\Arr::flatten($errors->get($key)))->unique();
    $input = 'w-full rounded-md border border-gray-300 px-1.5 py-1 text-sm';
@endphp

<div id="bill" class="mb-6">
    <h2 class="sheet-title">Vendor Bill</h2>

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
                </tbody>
            </table>
        </div>
    @endif

    @if($canVerifyAccounts)
        <details class="mt-3 print:hidden" @if(! $billed || $billErrors->isNotEmpty()) open @endif>
            <summary class="cursor-pointer text-sm font-semibold text-accent">{{ $billed ? 'Correct the amounts' : 'Enter the amounts from the bill' }}</summary>

            @if($billErrors->isNotEmpty())
                <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    @foreach($billErrors as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @endif

            <div class="mt-3 grid grid-cols-1 gap-6 xl:grid-cols-3">
                <div>
                    @forelse($billPhotos as $photo)
                        <a href="{{ $photo->file_url }}" target="_blank" rel="noopener noreferrer" class="mb-3 block">
                            @if($photo->mime_type === 'application/pdf')
                                <span class="font-semibold text-accent hover:underline">Open bill PDF: {{ $photo->original_name }}</span>
                            @else
                                <img src="{{ $photo->file_url }}" alt="Bill" class="w-full rounded-lg border border-gray-200">
                            @endif
                        </a>
                    @empty
                        <p class="text-sm text-gray-500">No bill photo yet. Add the one the vendor sent.</p>
                    @endforelse
                </div>

                <form method="POST" enctype="multipart/form-data" class="xl:col-span-2"
                      action="{{ route('material-received.accountant-verify', $materialReceived) }}"
                      x-data="{
                          rows: @js($rows),
                          other: @js(old('other_charges', $materialReceived->other_charges === null ? '' : (float) $materialReceived->other_charges)),
                          total: @js(old('bill_total', $billed ? (float) $materialReceived->grand_total : '')),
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
                                    <td colspan="6">Other charges: transport, loading, round-off (use minus to reduce)</td>
                                    <td><input type="number" step="0.01" style="min-width:5.5rem" class="{{ $input }}" aria-label="Other charges" name="other_charges" x-model="other"></td>
                                </tr>
                                <tr><td colspan="6" class="font-semibold">Total entered</td><td class="sheet-num font-semibold" x-text="money(sum)"></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <label class="text-sm font-semibold text-gray-700">Bill number
                            <input type="text" name="bill_number" maxlength="255" required class="{{ $input }}" value="{{ old('bill_number', $materialReceived->bill_number) }}">
                        </label>
                        <label class="text-sm font-semibold text-gray-700">Total on the bill ₹
                            <input type="number" step="0.01" min="0" name="bill_total" required class="{{ $input }}" x-model="total">
                        </label>
                        <label class="text-sm font-semibold text-gray-700">Add bill photo or PDF
                            <input type="file" name="bill_photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="{{ $input }}">
                        </label>
                    </div>

                    @if($errors->has('same_bill'))
                        <label class="mt-3 flex items-center gap-2 text-sm font-semibold text-amber-800">
                            <input type="checkbox" name="same_bill" value="1"> Yes, this bill covers both deliveries. I entered only this delivery's part.
                        </label>
                    @endif

                    <p class="mt-3 text-sm font-semibold text-red-700" x-show="total !== '' && difference !== 0" x-text="'Difference from the bill: ' + money(difference)"></p>
                    <button type="submit" class="btn btn-primary mt-3 max-sm:min-h-11">{{ $billed ? 'Save amounts' : 'Save and verify bill' }}</button>
                </form>
            </div>
        </details>
    @endif
</div>
