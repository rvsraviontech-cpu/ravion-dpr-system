{{-- Window to cancel a requirement. The list links to it with #cancel. --}}
@php
    $errorsHere = $errors->getBag('cancel');
    $mayCancelOrders = auth()->user()->hasPermission('purchase_orders.place_order');
    $together = $mayCancelOrders ? $openOrders->where('can_cancel', true) : collect();
    $staying = $openOrders->reject(fn ($row) => $together->contains('order', $row['order']));
@endphp

<dialog id="cancel-requirement" aria-labelledby="cancel-requirement-title"
        class="w-[min(34rem,calc(100vw-1.5rem))] rounded-xl border border-gray-200 p-0 text-gray-800 shadow-2xl backdrop:bg-gray-900/50">
    <form method="POST" action="{{ route('material-requirements.cancel', $materialRequirement) }}" class="space-y-4 p-5">
        <div>
            @csrf
            @method('PATCH')
            <h2 id="cancel-requirement-title" class="text-lg font-bold text-gray-900">Cancel {{ $materialRequirement->number }}?</h2>
            <p class="mt-1 text-sm text-gray-600">
                It stays in the list as Cancelled, and nothing more can be ordered or dispatched for it. This cannot be undone.
                @if($materialRequirement->total_fulfilled_quantity > 0) Material already received stays on record. @endif
            </p>
        </div>

        @if($errorsHere->any())
            <p class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $errorsHere->first() }}</p>
        @endif

        <label class="block">
            <span class="mb-1 block text-sm font-semibold text-gray-700">Reason <span class="text-red-600">*</span></span>
            <textarea name="reason" rows="2" maxlength="400" required class="w-full rounded-lg border-gray-300 text-sm" placeholder="e.g. Order cancelled by the vendor">{{ old('reason') }}</textarea>
        </label>

        @if($together->isNotEmpty())
            <fieldset>
                <legend class="mb-1 text-sm font-semibold text-gray-700">Also cancel its purchase orders</legend>
                @foreach($together as $row)
                    <label class="flex items-start gap-2 py-1 text-sm">
                        <input type="checkbox" name="purchase_orders[]" value="{{ $row['order']->id }}" class="mt-0.5 rounded border-gray-300"
                               @checked(! $errorsHere->any() || in_array((string) $row['order']->id, old('purchase_orders', []), true))>
                        <span>{{ $row['order']->po_number }}, {{ $row['order']->vendor_name }} <span class="text-gray-500">({{ $row['order']->status }})</span></span>
                    </label>
                @endforeach
                <p class="text-xs text-gray-500">The ERP does not inform the vendor. Please tell them yourself.</p>
            </fieldset>
        @endif

        @if($staying->isNotEmpty() || $openDispatches->isNotEmpty())
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <p class="font-semibold">These stay open:</p>
                <ul class="ml-5 list-disc">
                    @foreach($staying as $row)
                        <li>{{ $row['order']->po_number }}, {{ $row['order']->vendor_name }} ({{ $row['order']->status }}): {{ $row['reason'] ?? 'you do not have permission to cancel orders' }}</li>
                    @endforeach
                    @foreach($openDispatches as $dispatch)
                        <li>{{ $dispatch->dispatch_number }} ({{ $dispatch->status }}){{ $dispatch->status === 'Draft' ? ': remove this material before sending it' : '' }}</li>
                    @endforeach
                </ul>
                <p class="mt-1">Material that is already on its way can still be received.</p>
            </div>
        @endif

        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" class="btn btn-secondary" onclick="this.closest('dialog').close()">Keep it</button>
            <button type="submit" class="btn btn-danger">Cancel MR</button>
        </div>
    </form>
</dialog>
<script>
    if (location.hash === '#cancel' || @js($errorsHere->any())) document.getElementById('cancel-requirement').showModal();
</script>
