<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\MaterialDispatch;
use App\Models\MaterialReceived;
use App\Models\MaterialRequirement;
use App\Models\MaterialRequirementItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItemAllocation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling a Material Requirement stops everything that has not happened yet: it can no
 * longer be quoted, ordered or dispatched. Received material stays on record, and material
 * that is still on its way can be received as usual.
 */
class MaterialRequirementCancellation
{
    /** Orders and dispatches that are finished or were stopped need no attention. */
    private const FINISHED = ['Received', 'Closed', 'Cancelled', 'Rejected'];

    /** Before approval anyone who may edit it can cancel; afterwards only an approver. */
    public function allowed(MaterialRequirement $requirement, User $user): bool
    {
        $approver = $user->hasPermission('material_required.approve')
            || in_array($user->role?->name, ['Admin', 'PMO', 'DGM'], true);

        return match ($requirement->status) {
            'Draft', 'Submitted' => $approver || $user->hasPermission('material_required.edit'),
            'Approved' => $approver && $requirement->total_pending_quantity > 0,
            default => false,
        };
    }

    /**
     * Unfinished purchase orders with material of this requirement. "can_cancel" is false when
     * the order also covers other requirements or when material was received against it.
     *
     * @return Collection<int, array{order: PurchaseOrder, can_cancel: bool, reason: string|null}>
     */
    public function openOrders(MaterialRequirement $requirement): Collection
    {
        $itemIds = $requirement->items()->pluck('id');

        return PurchaseOrder::query()
            ->whereNotIn('status', self::FINISHED)
            ->whereHas('items.allocations', fn ($query) => $query->whereIn('material_requirement_item_id', $itemIds))
            ->with('items.allocations')
            ->orderBy('id')
            ->get()
            ->map(function (PurchaseOrder $order) use ($itemIds): array {
                $received = $order->items->contains(fn ($item): bool => (float) $item->received_quantity > 0 || (float) $item->short_quantity > 0)
                    || MaterialReceived::query()->where('purchase_order_id', $order->id)->exists();
                $shared = $order->items->contains(fn ($item): bool => $item->allocations->isEmpty()
                    || $item->allocations->contains(fn ($row): bool => ! $itemIds->contains($row->material_requirement_item_id)));

                return [
                    'order' => $order,
                    'can_cancel' => ! $received && ! $shared,
                    'reason' => match (true) {
                        $received => 'a material receipt was already entered for it',
                        $shared => 'it also has material of other requirements',
                        default => null,
                    },
                ];
            });
    }

    /** @return Collection<int, MaterialDispatch> */
    public function openDispatches(MaterialRequirement $requirement): Collection
    {
        return MaterialDispatch::query()
            ->whereNotIn('status', self::FINISHED)
            ->whereHas('items.allocations', fn ($query) => $query->whereIn('material_requirement_item_id', $requirement->items()->select('id')))
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int>  $orderIds  purchase orders to cancel together with the requirement
     * @return Collection<int, PurchaseOrder> the orders that were cancelled
     */
    public function cancel(MaterialRequirement $requirement, string $reason, array $orderIds, User $user): Collection
    {
        return DB::transaction(function () use ($requirement, $reason, $orderIds, $user): Collection {
            PurchaseOrder::query()->whereIn('id', $orderIds)->lockForUpdate()->get();
            // Ordering locks the same rows, so an order cannot slip in while this runs.
            MaterialRequirementItem::query()->where('material_requirement_id', $requirement->id)->lockForUpdate()->get();
            $locked = MaterialRequirement::query()->lockForUpdate()->findOrFail($requirement->id);

            if (! $this->allowed($locked, $user)) {
                throw ValidationException::withMessages(['cancel' => 'This material requirement can no longer be cancelled.']);
            }

            $orders = $this->openOrders($locked)->where('can_cancel', true)->pluck('order')->whereIn('id', $orderIds)->values();

            if ($orders->count() !== count($orderIds)) {
                throw ValidationException::withMessages(['cancel' => 'A purchase order changed in the meantime. Please check the orders below and try again.']);
            }

            $cancelled = [
                'status' => 'Cancelled',
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ];
            $old = ['status' => $locked->status];
            $locked->update($cancelled);
            AuditHelper::log('Material Requirements', 'Cancelled', 'MaterialRequirement', $locked->id,
                "{$locked->number} cancelled: {$reason}", $old, ['status' => 'Cancelled', 'cancellation_reason' => $reason]);

            foreach ($orders as $order) {
                $old = ['status' => $order->status];
                $order->update(['cancellation_reason' => "{$locked->number} cancelled: {$reason}"] + $cancelled);
                AuditHelper::log('Purchase Orders', 'Cancelled', 'PurchaseOrder', $order->id,
                    "{$order->po_number} cancelled with {$locked->number}", $old, ['status' => 'Cancelled', 'cancellation_reason' => $reason]);
            }

            return $orders;
        });
    }

    /** Numbers of cancelled requirements among these requirement items, e.g. "MR-0012". */
    public static function cancelledAmong(iterable $requirementItemIds): string
    {
        return MaterialRequirement::acrossProjects()
            ->where('status', 'Cancelled')
            ->whereHas('items', fn ($query) => $query->whereIn('id', collect($requirementItemIds)->filter()))
            ->orderBy('id')
            ->get()
            ->map->number
            ->implode(', ');
    }

    /** A draft order must not go to the vendor for a requirement that was cancelled. */
    public static function cancelledInOrder(PurchaseOrder $order): string
    {
        return self::cancelledAmong(PurchaseOrderItemAllocation::query()
            ->whereIn('purchase_order_item_id', $order->items()->select('id'))
            ->pluck('material_requirement_item_id'));
    }
}
