<?php

namespace App\Services;

use App\Models\BrandMaster;
use App\Models\MaterialDispatch;
use App\Models\MaterialDispatchItem;
use App\Models\MaterialDispatchItemAllocation;
use App\Models\MaterialDispatchReceipt;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedItem;
use App\Models\MaterialRequirement;
use App\Models\MaterialRequirementItem;
use App\Models\MaterialType;
use App\Models\MaterialVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderItemAllocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receiving material at site, whichever way it came.
 *
 * Every way ends in one Material Received record, which is what the stock counts.
 * Submitting it moves the quantities of the order, dispatch or requirement behind it;
 * sending it back moves them out again.
 */
class MaterialReceiptService
{
    private const TOLERANCE = 0.0005;

    /** Column of a receipt item that points at the line it was received against. */
    private const LINE_COLUMNS = [
        MaterialReceived::SOURCE_PURCHASE_ORDER => 'purchase_order_item_allocation_id',
        MaterialReceived::SOURCE_REQUIREMENT => 'material_requirement_item_id',
        MaterialReceived::SOURCE_DISPATCH => 'material_dispatch_item_id',
    ];

    public function __construct(private RequirementSupplyService $supply) {}

    /*
    |--------------------------------------------------------------------------
    | What is expected
    |--------------------------------------------------------------------------
    */

    /** The order, requirement or dispatch, or null for a direct receipt. */
    public function findSource(string $type, ?int $id): PurchaseOrder|MaterialRequirement|MaterialDispatch|null
    {
        if ($type === MaterialReceived::SOURCE_DIRECT || ! $id) {
            return null;
        }

        return match ($type) {
            MaterialReceived::SOURCE_PURCHASE_ORDER => PurchaseOrder::query()->find($id),
            MaterialReceived::SOURCE_REQUIREMENT => MaterialRequirement::query()->find($id),
            MaterialReceived::SOURCE_DISPATCH => MaterialDispatch::query()->find($id),
            default => null,
        };
    }

    public function isOpen(PurchaseOrder|MaterialRequirement|MaterialDispatch $source): bool
    {
        return in_array($source->status, match (true) {
            $source instanceof PurchaseOrder => [PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED],
            $source instanceof MaterialDispatch => MaterialDispatch::RECEIVABLE_STATUSES,
            $source instanceof MaterialRequirement => ['Approved'],
        }, true);
    }

    /**
     * Lines still to be received. The receipt being edited keeps its own lines.
     *
     * @return Collection<int, array<string, mixed>> keyed by line id
     */
    public function expectedLines(PurchaseOrder|MaterialRequirement|MaterialDispatch $source, array $keepLineIds = []): Collection
    {
        $lines = match (true) {
            $source instanceof PurchaseOrder => $this->orderLines($source),
            $source instanceof MaterialRequirement => $this->requirementLines($source),
            $source instanceof MaterialDispatch => $this->dispatchLines($source),
        };

        return $lines
            ->filter(fn (array $line): bool => $line['expected'] > self::TOLERANCE || in_array($line['id'], $keepLineIds, true))
            ->keyBy('id');
    }

    private function orderLines(PurchaseOrder $order): Collection
    {
        $order->loadMissing([
            'items.materialType', 'items.materialVariant', 'items.materialGrade', 'items.brand', 'items.unit',
            'items.allocations.materialRequirementItem',
        ]);

        return $order->items->toBase()->flatMap(fn (PurchaseOrderItem $item) => $item->allocations->toBase()->map(
            fn (PurchaseOrderItemAllocation $allocation): array => $this->describe($item, [
                'id' => $allocation->id,
                'total' => (float) $allocation->allocated_quantity,
                'expected' => $allocation->pending_quantity,
                'requirement_id' => $allocation->materialRequirementItem?->material_requirement_id,
                'columns' => [
                    'purchase_order_item_id' => $item->id,
                    'purchase_order_item_allocation_id' => $allocation->id,
                    'material_requirement_item_id' => $allocation->material_requirement_item_id,
                ],
            ])
        ));
    }

    private function requirementLines(MaterialRequirement $requirement): Collection
    {
        $requirement->loadMissing([
            'items.materialType', 'items.materialVariant', 'items.grade', 'items.brand', 'items.unit', 'items.specification',
        ]);
        $supply = $this->supply->forItems($requirement->items);

        return $requirement->items->toBase()->map(fn (MaterialRequirementItem $item): array => $this->describe($item, [
            'id' => $item->id,
            'total' => (float) $item->required_quantity,
            'expected' => $supply[$item->id]['needed'],
            'requirement_id' => $requirement->id,
            'columns' => ['material_requirement_item_id' => $item->id],
        ]));
    }

    private function dispatchLines(MaterialDispatch $dispatch): Collection
    {
        $dispatch->loadMissing([
            'items.materialType', 'items.materialVariant', 'items.grade', 'items.brand', 'items.unit',
            'items.allocations.materialRequirementItem',
        ]);

        return $dispatch->items->toBase()->map(function (MaterialDispatchItem $item): array {
            $requirementItem = $item->allocations->first()?->materialRequirementItem;

            return $this->describe($item, [
                'id' => $item->id,
                'total' => (float) $item->dispatched_quantity,
                'expected' => max(0.0, round(
                    (float) $item->dispatched_quantity - (float) $item->received_quantity - (float) $item->short_quantity,
                    3
                )),
                'requirement_id' => $requirementItem?->material_requirement_id,
                'columns' => [
                    'material_dispatch_item_id' => $item->id,
                    'material_requirement_item_id' => $requirementItem?->id,
                ],
            ]);
        });
    }

    /** Name, details and unit of a line, and the identity that its receipt item takes over. */
    private function describe(PurchaseOrderItem|MaterialRequirementItem|MaterialDispatchItem $item, array $line): array
    {
        $grade = $item instanceof PurchaseOrderItem ? $item->materialGrade : $item->grade;

        return $line + [
            'product_name' => $item->materialType?->material_type_name ?? $item->product_name ?? 'Product',
            'details' => collect([
                $item->materialVariant?->variant_name,
                $item->specification_text,
                $grade?->grade_name,
            ])->map(fn ($part) => trim((string) $part))->filter()
                ->unique(fn (string $part) => mb_strtolower($part))->implode(' · '),
            'brand_name' => $item->brand?->brand_name,
            'unit_name' => $item->unit?->unit_code ?: ($item->unit?->symbol ?: $item->unit?->unit_name),
            'identity' => [
                'material_type_id' => $item->material_type_id,
                'material_variant_id' => $item->material_variant_id,
                'material_specification_id' => $item->material_specification_id,
                'material_grade_id' => $item->material_grade_id,
                'brand_master_id' => $item->brand_master_id,
                'unit_master_id' => $item->unit_master_id,
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Saving the rows
    |--------------------------------------------------------------------------
    */

    /**
     * Turn the entered rows into receipt item attributes, or explain what is wrong with them.
     *
     * @return array<int, array<string, mixed>> keyed by the row's place in the form
     */
    public function prepareRows(
        string $type,
        PurchaseOrder|MaterialRequirement|MaterialDispatch|null $source,
        array $rows,
        ?MaterialReceived $receipt = null
    ): array {
        $existing = $receipt?->items()->get()->keyBy('id') ?? collect();
        $lineColumn = self::LINE_COLUMNS[$type] ?? null;
        $lines = $source
            ? $this->expectedLines($source, $existing->pluck($lineColumn)->filter()->map(fn ($id) => (int) $id)->all())
            : collect();

        $prepared = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $received = round((float) ($row['quantity_received'] ?? 0), 3);
            $short = round((float) ($row['short_quantity'] ?? 0), 3);
            $damaged = round((float) ($row['damaged_quantity'] ?? 0), 3);
            $rejected = round((float) ($row['rejected_quantity'] ?? 0), 3);

            // Lines of an order that did not come today are simply left empty.
            if ($source && $received + $short + $damaged + $rejected <= 0) {
                continue;
            }

            $current = $existing->get((int) ($row['id'] ?? 0));
            $line = $source ? $lines->get((int) ($row['source_line_id'] ?? 0)) : null;
            $name = $line['product_name'] ?? $this->directName($row, $current);

            if ($source && ! $line) {
                $errors["items.{$index}.source_line_id"][] = 'A material in this list is no longer pending. Open the page again to see what is left.';
                continue;
            }

            if (! $source && $received <= 0) {
                $errors["items.{$index}.quantity_received"][] = "{$name}: enter the quantity received.";
                continue;
            }

            if ($damaged + $rejected - $received > self::TOLERANCE) {
                $errors["items.{$index}.quantity_received"][] = "{$name}: damaged and rejected cannot be more than what was received.";
                continue;
            }

            // A vendor can bring more than was ordered, which is marked for PMO. A dispatch cannot
            // grow on the way, and a requirement is only an estimate.
            $excess = $line ? $this->aboveExpected($received + $short, $line['expected']) : 0.0;
            if ($excess > 0 && $type === MaterialReceived::SOURCE_PURCHASE_ORDER && $short > 0) {
                $errors["items.{$index}.quantity_received"][] = "{$name}: only ".formatQuantity($line['expected'])." {$line['unit_name']} is pending, so it cannot be short as well. Correct the received or the short quantity.";
                continue;
            }
            if ($excess > 0 && $type === MaterialReceived::SOURCE_DISPATCH) {
                $errors["items.{$index}.quantity_received"][] = "{$name}: only ".formatQuantity($line['expected'])." {$line['unit_name']} is pending. Enter anything extra as a separate direct receipt.";
                continue;
            }

            if (! $source) {
                $problem = $this->directProblem($row, $current);
                if ($problem) {
                    $errors["items.{$index}.material_type_id"][] = "{$name}: {$problem}";
                    continue;
                }
            }

            $identity = $line ? $line['identity'] : $this->directIdentity($row, $current);

            // A requirement often leaves the brand open; the site says what came.
            if ($line && $type === MaterialReceived::SOURCE_REQUIREMENT && ! empty($row['brand_master_id'])) {
                if (! $this->brandFits((int) $identity['material_type_id'], $identity['material_variant_id'], (int) $row['brand_master_id'])) {
                    $errors["items.{$index}.brand_master_id"][] = "{$name}: this brand is not listed for the product.";
                    continue;
                }
                $identity['brand_master_id'] = (int) $row['brand_master_id'];
            }

            $prepared[$index] = [
                'id' => $current?->id,
                ...($line['columns'] ?? []),
                ...$identity,
                'quantity_received' => $received,
                'excess_quantity' => $type === MaterialReceived::SOURCE_PURCHASE_ORDER ? $excess : 0,
                'accepted_quantity' => round($received - $damaged - $rejected, 3),
                'short_quantity' => $short,
                'damaged_quantity' => $damaged,
                'rejected_quantity' => $rejected,
                'remarks' => trim((string) ($row['remarks'] ?? '')) ?: null,
            ];
        }

        $errors += $this->extraOnTheWrongLine($prepared, $lines);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($prepared === []) {
            throw ValidationException::withMessages([
                'items' => $source ? 'Enter the quantity received for at least one material.' : 'Add at least one material.',
            ]);
        }

        return $prepared;
    }

    /**
     * One ordered material can be split between requirements. It is only extra once
     * every part of it has come.
     *
     * @return array<string, array<int, string>>
     */
    private function extraOnTheWrongLine(array $prepared, Collection $lines): array
    {
        $entered = collect($prepared)->keyBy('purchase_order_item_allocation_id');
        $errors = [];

        foreach ($prepared as $index => $row) {
            if ($row['excess_quantity'] <= 0) {
                continue;
            }

            $open = $lines->first(function (array $line) use ($row, $entered): bool {
                $other = $entered->get($line['id']);

                return $line['columns']['purchase_order_item_id'] === $row['purchase_order_item_id']
                    && $line['id'] !== $row['purchase_order_item_allocation_id']
                    && $line['expected'] - ($other ? $other['quantity_received'] + $other['short_quantity'] : 0) > self::TOLERANCE;
            });

            if ($open) {
                $errors["items.{$index}.quantity_received"][] = "{$open['product_name']}: "
                    .formatQuantity($open['expected'])." {$open['unit_name']} of it is still pending"
                    .($open['requirement_id'] ? ' for MR-'.str_pad((string) $open['requirement_id'], 4, '0', STR_PAD_LEFT) : ' on another line')
                    .'. Fill that line first, then enter what is extra.';
            }
        }

        return $errors;
    }

    /** How much more came than was pending, ignoring rounding. */
    private function aboveExpected(float $quantity, float $expected): float
    {
        $excess = round($quantity - max(0.0, $expected), 3);

        return $excess > self::TOLERANCE ? $excess : 0.0;
    }

    /**
     * Save the rows. Items that stay keep their id, so their photos stay with them.
     *
     * @return array<int, MaterialReceivedItem> keyed like the rows
     */
    public function saveItems(MaterialReceived $receipt, array $prepared): array
    {
        $kept = collect($prepared)->pluck('id')->filter()->all();
        $receipt->items()->whereNotIn('id', $kept)->get()->each(function (MaterialReceivedItem $item): void {
            $pending = $item->pendingClassification;
            $item->delete();
            if ($pending?->status === 'Pending') {
                $pending->delete();
            }
        });

        $rates = $this->orderRates($prepared);
        $saved = [];
        $order = 0;

        foreach ($prepared as $index => $attributes) {
            $item = ($attributes['id'] ? $receipt->items()->find($attributes['id']) : null)
                ?? new MaterialReceivedItem(['material_condition' => 'Pending Verification']);
            $item->material_received_id = $receipt->id;
            $item->fill(collect($attributes)->except('id')->all() + ['sort_order' => ++$order]);
            $item->fill($rates->get($attributes['purchase_order_item_id'] ?? 0, []));
            $item->save();
            $saved[$index] = $item;
        }

        $receipt->unsetRelation('items');
        $receipt->update(collect(['quantity_received', 'accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity'])
            ->mapWithKeys(fn (string $column): array => [$column => round((float) $receipt->items()->sum($column), 3)])
            ->all());

        return $saved;
    }

    /** Rates come from the purchase order, never from the form. */
    private function orderRates(array $prepared): Collection
    {
        return PurchaseOrderItem::query()
            ->whereIn('id', collect($prepared)->pluck('purchase_order_item_id')->filter()->unique())
            ->get(['id', 'rate', 'tax_percent'])
            ->keyBy('id')
            ->map(fn (PurchaseOrderItem $item): array => $item->only(['rate', 'tax_percent']));
    }

    private function directName(array $row, ?MaterialReceivedItem $current): string
    {
        return MaterialType::query()->whereKey($row['material_type_id'] ?? null)->value('material_type_name')
            ?? $current?->display_name
            ?? 'Material';
    }

    private function directIdentity(array $row, ?MaterialReceivedItem $current): array
    {
        // Typed in by hand in the older form and still waiting to be classified.
        if ($current?->pending_material_classification_id && empty($row['material_type_id'])) {
            return ['unit_master_id' => (int) ($row['unit_master_id'] ?? $current->unit_master_id)];
        }

        $id = fn (string $key): ?int => empty($row[$key]) ? null : (int) $row[$key];

        return [
            'material_type_id' => $id('material_type_id'),
            'material_variant_id' => $id('material_variant_id'),
            'material_specification_id' => $id('material_specification_id'),
            'material_grade_id' => $id('material_grade_id'),
            'brand_master_id' => $id('brand_master_id'),
            'unit_master_id' => $id('unit_master_id'),
        ];
    }

    private function directProblem(array $row, ?MaterialReceivedItem $current): ?string
    {
        if ($current?->pending_material_classification_id && empty($row['material_type_id'])) {
            return null;
        }

        return $this->identityProblem($row, $current);
    }

    /** Why a product, size, grade or brand cannot be used. Choices saved earlier stay valid. */
    public function identityProblem(array $row, ?Model $current = null): ?string
    {
        $productId = (int) ($row['material_type_id'] ?? 0);
        $product = MaterialType::query()->find($productId);
        $sameProduct = $current && (int) $current->material_type_id === $productId;

        if (! $product || (! $product->isUsable() && ! $sameProduct)) {
            return 'choose a product that is in use.';
        }

        if (empty($row['unit_master_id'])) {
            return 'select the unit.';
        }

        $changed = fn (string $column): bool => ! empty($row[$column])
            && ! ($sameProduct && (int) $current->{$column} === (int) $row[$column]);

        if ($changed('material_variant_id') && ! MaterialVariant::query()->whereKey($row['material_variant_id'])
            ->where('material_type_id', $productId)->where('is_active', true)->exists()) {
            return 'this size does not belong to the product.';
        }

        foreach (['material_specification_id' => 'specification', 'material_grade_id' => 'grade'] as $column => $label) {
            $table = $label === 'grade' ? 'material_grades' : 'material_specifications';
            if ($changed($column) && ! DB::table($table)->where('id', $row[$column])
                ->where('material_type_id', $productId)->where('is_active', true)->exists()) {
                return "this {$label} does not belong to the product.";
            }
        }

        if ($changed('brand_master_id') && ! $this->brandFits($productId, $row['material_variant_id'] ?? null, (int) $row['brand_master_id'])) {
            return 'this brand is not listed for the product.';
        }

        return null;
    }

    private function brandFits(int $productId, mixed $variantId, int $brandId): bool
    {
        return DB::table('material_product_brand')->where('material_type_id', $productId)
            ->where('brand_master_id', $brandId)->where('is_active', true)->exists()
            || ($variantId && DB::table('material_variant_brands')->where('material_variant_id', $variantId)
                ->where('brand_master_id', $brandId)->where('is_active', true)->exists())
            || BrandMaster::query()->whereKey($brandId)->where('material_type_id', $productId)->where('is_active', true)->exists();
    }

    /** Brands offered for the lines of a requirement, by product. */
    public function brandsFor(Collection $lines): Collection
    {
        return DB::table('material_product_brand as m')
            ->join('brand_masters as b', 'b.id', '=', 'm.brand_master_id')
            ->whereIn('m.material_type_id', $lines->pluck('identity.material_type_id')->unique())
            ->where('m.is_active', true)
            ->where('b.is_active', true)
            ->orderBy('b.brand_name')
            ->get(['m.material_type_id', 'b.id', 'b.brand_name as name'])
            ->groupBy('material_type_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Moving the quantities
    |--------------------------------------------------------------------------
    */

    /** Count a submitted receipt on the order, dispatch and requirement behind it. */
    public function post(MaterialReceived $receipt): void
    {
        $this->move($receipt, 1);
    }

    /** Take a receipt that is sent back off them again. */
    public function unpost(MaterialReceived $receipt): void
    {
        $this->move($receipt, -1);
    }

    /**
     * A dispatch receipt confirmed on the older screen was counted on the dispatch, but it never
     * reached the stock or the requirement. Make it a submitted Material Received record.
     */
    public function bringInOldDispatchReceipt(MaterialDispatchReceipt $old): MaterialReceived
    {
        return DB::transaction(function () use ($old): MaterialReceived {
            $receipt = MaterialReceived::create([
                'receipt_number' => MaterialReceived::nextNumber(),
                'project_id' => $old->project_id,
                'user_id' => $old->received_by ?? $old->created_by,
                'receipt_source' => MaterialReceived::SOURCE_DISPATCH,
                'material_dispatch_id' => $old->material_dispatch_id,
                'material_dispatch_receipt_id' => $old->id,
                'source_reference' => $old->dispatch_number,
                'challan_number' => $old->challan_number,
                'vehicle_number' => $old->vehicle_number,
                'driver_name' => $old->driver_name,
                'received_date' => $old->receipt_date,
                'received_time' => $old->received_at?->format('H:i:s'),
                'remarks' => $old->receipt_remarks,
                'material_condition' => 'Pending Verification',
                'site_engineer_verification_status' => 'Verified',
                'pmo_verification_status' => 'Pending',
                'accountant_verification_status' => 'Pending',
                'status' => 'Submitted',
                'submitted_at' => $old->received_at ?? now(),
            ]);

            $rows = [];
            foreach ($old->items as $item) {
                $sent = MaterialDispatchItem::query()->with('allocations')->findOrFail($item->material_dispatch_item_id);
                $allocation = $sent->allocations->first();
                $rows[] = [
                    'id' => null,
                    'material_dispatch_item_id' => $sent->id,
                    'material_requirement_item_id' => $allocation?->material_requirement_item_id,
                    ...$sent->only(['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id']),
                    'quantity_received' => $item->received_quantity,
                    ...$item->only(['accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity', 'remarks']),
                ];
            }

            foreach ($this->saveItems($receipt, $rows) as $item) {
                $allocation = MaterialDispatchItemAllocation::query()->where('material_dispatch_item_id', $item->material_dispatch_item_id)->first();
                $allocation?->update(['received_quantity' => $this->added($allocation->received_quantity, $item->quantity_received, 1)]);
                $this->supplyRequirement($item->material_requirement_item_id, $item, 1);
            }

            return $receipt;
        });
    }

    private function move(MaterialReceived $receipt, int $sign): void
    {
        $receipt->load('items');

        match ($receipt->receipt_source) {
            MaterialReceived::SOURCE_PURCHASE_ORDER => $this->moveOrder($receipt, $sign),
            MaterialReceived::SOURCE_DISPATCH => $this->moveDispatch($receipt, $sign),
            MaterialReceived::SOURCE_REQUIREMENT => $this->moveRequirement($receipt, $sign),
            default => null,
        };
    }

    private function moveOrder(MaterialReceived $receipt, int $sign): void
    {
        $order = PurchaseOrder::acrossProjects()->lockForUpdate()->findOrFail($receipt->purchase_order_id);

        if ($sign > 0 && ! $this->isOpen($order)) {
            $this->fail('This Purchase Order is no longer open for receiving.');
        }

        foreach ($receipt->items as $item) {
            $orderItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id);
            $allocation = PurchaseOrderItemAllocation::query()->lockForUpdate()->find($item->purchase_order_item_allocation_id);

            if (! $orderItem || (int) $orderItem->purchase_order_id !== (int) $order->id
                || ! $allocation || (int) $allocation->purchase_order_item_id !== (int) $orderItem->id) {
                $this->fail('A material is not linked to this Purchase Order any more. Nothing was changed.');
            }

            if ($sign > 0) {
                // The engineer saw how much was extra when saving. More than that means another
                // receipt was entered since, perhaps for the same delivery.
                $this->requirePending($item, $allocation->pending_quantity, (float) $item->excess_quantity);
                $item->update(['excess_quantity' => $this->aboveExpected(
                    (float) $item->quantity_received + (float) $item->short_quantity,
                    $allocation->pending_quantity
                )]);
            }

            $this->addQuantities($allocation, $item, $sign);
            $this->addQuantities($orderItem, $item, $sign);
            $this->supplyRequirement($allocation->material_requirement_item_id, $item, $sign);
        }

        if (in_array($order->status, [PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED, PurchaseOrder::STATUS_RECEIVED], true)) {
            $items = PurchaseOrderItem::query()->where('purchase_order_id', $order->id)->lockForUpdate()->get();
            $status = $this->progress($items, 'ordered_quantity',
                [PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED, PurchaseOrder::STATUS_RECEIVED]);

            // Extra on one requirement's share does not deliver the share of another.
            if ($status === PurchaseOrder::STATUS_RECEIVED && PurchaseOrderItemAllocation::query()
                ->whereIn('purchase_order_item_id', $items->modelKeys())->get()
                ->contains(fn (PurchaseOrderItemAllocation $allocation): bool => ! $allocation->is_fully_accounted)) {
                $status = PurchaseOrder::STATUS_PARTIALLY_RECEIVED;
            }

            $order->update(['status' => $status]);
        }
    }

    private function moveDispatch(MaterialReceived $receipt, int $sign): void
    {
        $dispatch = MaterialDispatch::acrossProjects()->lockForUpdate()->findOrFail($receipt->material_dispatch_id);

        if ($sign > 0 && ! $this->isOpen($dispatch)) {
            $this->fail('This dispatch is no longer open for receiving.');
        }

        foreach ($receipt->items as $item) {
            $sent = MaterialDispatchItem::query()->where('material_dispatch_id', $dispatch->id)
                ->lockForUpdate()->find($item->material_dispatch_item_id);

            if (! $sent) {
                $this->fail('A material is not part of this dispatch any more. Nothing was changed.');
            }

            if ($sign > 0) {
                $this->requirePending($item, (float) $sent->dispatched_quantity - (float) $sent->received_quantity - (float) $sent->short_quantity);
            }

            $this->addQuantities($sent, $item, $sign);

            $allocation = MaterialDispatchItemAllocation::query()->where('material_dispatch_item_id', $sent->id)->lockForUpdate()->first();
            if ($allocation) {
                $allocation->update(['received_quantity' => $this->added($allocation->received_quantity, $item->quantity_received, $sign)]);
                $this->supplyRequirement($allocation->material_requirement_item_id, $item, $sign);
            }
        }

        if (in_array($dispatch->status, [...MaterialDispatch::RECEIVABLE_STATUSES, MaterialDispatch::STATUS_RECEIVED], true)) {
            $dispatch->update(['status' => $this->progress(
                MaterialDispatchItem::query()->where('material_dispatch_id', $dispatch->id)->lockForUpdate()->get(),
                'dispatched_quantity',
                [MaterialDispatch::STATUS_DISPATCHED, MaterialDispatch::STATUS_PARTIALLY_RECEIVED, MaterialDispatch::STATUS_RECEIVED]
            )]);
        }
    }

    private function moveRequirement(MaterialReceived $receipt, int $sign): void
    {
        $requirement = MaterialRequirement::acrossProjects()->lockForUpdate()->findOrFail($receipt->material_requirement_id);

        if ($sign > 0 && ! $this->isOpen($requirement)) {
            $this->fail("This requirement is {$requirement->status}, so material cannot be received against it. Enter it as a direct receipt if it did arrive.");
        }

        foreach ($receipt->items as $item) {
            $this->supplyRequirement($item->material_requirement_item_id, $item, $sign);
        }
    }

    /** Only what was accepted supplies the requirement. It can end up above what was asked for. */
    private function supplyRequirement(?int $requirementItemId, MaterialReceivedItem $item, int $sign): void
    {
        $requirementItem = $requirementItemId
            ? MaterialRequirementItem::query()->lockForUpdate()->find($requirementItemId)
            : null;

        $requirementItem?->update([
            'fulfilled_quantity' => $this->added($requirementItem->fulfilled_quantity, $item->accepted_quantity, $sign),
        ]);
    }

    /** @param  float  $extra  part of the receipt that was knowingly entered above what is pending */
    private function requirePending(MaterialReceivedItem $item, float $pending, float $extra = 0): void
    {
        if ((float) $item->quantity_received + (float) $item->short_quantity - $extra - $pending > self::TOLERANCE) {
            $this->fail($item->display_name.': only '.formatQuantity(max(0, $pending)).' is pending now, because another receipt was entered after this draft. Edit the draft and enter the correct quantity.');
        }
    }

    private function addQuantities(Model $record, MaterialReceivedItem $item, int $sign): void
    {
        $record->update([
            'received_quantity' => $this->added($record->received_quantity, $item->quantity_received, $sign),
            'accepted_quantity' => $this->added($record->accepted_quantity, $item->accepted_quantity, $sign),
            'short_quantity' => $this->added($record->short_quantity, $item->short_quantity, $sign),
            'damaged_quantity' => $this->added($record->damaged_quantity, $item->damaged_quantity, $sign),
            'rejected_quantity' => $this->added($record->rejected_quantity, $item->rejected_quantity, $sign),
        ]);
    }

    private function added(mixed $current, mixed $quantity, int $sign): float
    {
        return max(0.0, round((float) $current + $sign * (float) $quantity, 3));
    }

    /** @param  array{0: string, 1: string, 2: string}  $statuses  nothing, part and all of it came */
    private function progress(Collection $items, string $totalColumn, array $statuses): string
    {
        $accounted = fn (Model $item): float => (float) $item->received_quantity + (float) $item->short_quantity;

        return match (true) {
            $items->every(fn (Model $item): bool => (float) $item->{$totalColumn} - $accounted($item) <= self::TOLERANCE) => $statuses[2],
            $items->contains(fn (Model $item): bool => $accounted($item) > self::TOLERANCE) => $statuses[1],
            default => $statuses[0],
        };
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message]);
    }
}
