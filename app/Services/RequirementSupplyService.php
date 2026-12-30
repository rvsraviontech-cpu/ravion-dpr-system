<?php

namespace App\Services;

use App\Models\MaterialDispatch;
use App\Models\MaterialRequirementItem;
use App\Models\PurchaseOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a requirement item still needs: required, less what was accepted at site,
 * less what is still on its way through a purchase order or a dispatch.
 *
 * Quantities that came short, damaged or rejected are needed again.
 */
class RequirementSupplyService
{
    /**
     * @param  iterable<MaterialRequirementItem>  $items
     * @return Collection<int, array{ordered: float, dispatched: float, needed: float}> keyed by item id
     */
    public function forItems(iterable $items, ?int $exceptDispatchId = null): Collection
    {
        $items = collect($items)->keyBy('id');
        $ordered = $this->pendingOnOrders($items->keys()->all());
        $dispatched = $this->pendingOnDispatches($items->keys()->all(), $exceptDispatchId);

        return $items->map(function (MaterialRequirementItem $item) use ($ordered, $dispatched): array {
            $onOrder = round((float) $ordered->get($item->id, 0), 3);
            $onTheWay = round((float) $dispatched->get($item->id, 0), 3);

            return [
                'ordered' => $onOrder,
                'dispatched' => $onTheWay,
                'needed' => max(0.0, round(
                    (float) $item->required_quantity - (float) $item->fulfilled_quantity - $onOrder - $onTheWay,
                    3
                )),
            ];
        });
    }

    private function pendingOnOrders(array $itemIds): Collection
    {
        return DB::table('purchase_order_item_allocations as a')
            ->join('purchase_order_items as i', 'i.id', '=', 'a.purchase_order_item_id')
            ->join('purchase_orders as p', 'p.id', '=', 'i.purchase_order_id')
            ->whereIn('a.material_requirement_item_id', $itemIds)
            ->whereNotIn('p.status', [
                PurchaseOrder::STATUS_REJECTED,
                PurchaseOrder::STATUS_CANCELLED,
                PurchaseOrder::STATUS_CLOSED,
            ])
            ->get(['a.material_requirement_item_id as item_id', 'a.allocated_quantity as sent', 'a.received_quantity as received', 'a.short_quantity as short'])
            ->pipe(fn (Collection $rows) => $this->pendingByItem($rows));
    }

    private function pendingOnDispatches(array $itemIds, ?int $exceptDispatchId): Collection
    {
        return DB::table('material_dispatch_item_allocations as a')
            ->join('material_dispatch_items as i', 'i.id', '=', 'a.material_dispatch_item_id')
            ->join('material_dispatches as d', 'd.id', '=', 'i.material_dispatch_id')
            ->whereIn('a.material_requirement_item_id', $itemIds)
            ->whereNotIn('d.status', [MaterialDispatch::STATUS_CANCELLED, MaterialDispatch::STATUS_CLOSED])
            ->when($exceptDispatchId, fn ($query) => $query->where('d.id', '!=', $exceptDispatchId))
            // A dispatch item supplies one requirement item, so its own counts apply.
            ->get(['a.material_requirement_item_id as item_id', 'a.allocated_quantity as sent', 'i.received_quantity as received', 'i.short_quantity as short'])
            ->pipe(fn (Collection $rows) => $this->pendingByItem($rows));
    }

    private function pendingByItem(Collection $rows): Collection
    {
        return $rows->groupBy('item_id')->map(fn (Collection $group): float => $group->sum(
            fn ($row): float => max(0.0, (float) $row->sent - (float) $row->received - (float) $row->short)
        ));
    }
}
