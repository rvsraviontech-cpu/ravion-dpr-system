<?php

namespace App\Services;

use App\Models\MaterialConsumed;
use App\Models\MaterialConsumedItem;
use App\Models\MaterialDispatch;
use App\Models\MaterialReceived;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MaterialInventoryService
{
    /**
     * Stock of a project, one row per material.
     *
     * book_stock_qty: approved receipts, less approved consumption and what was sent to other sites.
     * available_qty: book stock, less consumption that waits for approval.
     * waiting_qty: received at site, but PMO has not approved the receipt yet.
     * usable_qty: available and waiting together. The site may report using it.
     */
    public function projectInventory(int $projectId, bool $positiveAvailableOnly = false): Collection
    {
        $stock = [];

        $received = MaterialReceived::query()
            ->with(['items.materialType', 'items.materialVariant', 'items.brand', 'items.specification', 'items.grade', 'items.unit'])
            ->where('project_id', $projectId)
            ->whereIn('status', ['Approved', 'approved', 'Submitted', 'submitted'])
            ->get();

        foreach ($received as $header) {
            $quantityField = strcasecmp((string) $header->status, 'Approved') === 0 ? 'received_qty' : 'waiting_qty';

            foreach ($header->items as $item) {
                if (! $item->material_type_id || ! $item->unit_master_id) {
                    continue;
                }

                $key = $this->variantKey(
                    (int) $header->project_id,
                    (int) $item->material_type_id,
                    $item->brand_master_id ? (int) $item->brand_master_id : null,
                    $item->material_specification_id ? (int) $item->material_specification_id : null,
                    $item->material_grade_id ? (int) $item->material_grade_id : null,
                    (int) $item->unit_master_id,
                    $item->material_variant_id ? (int) $item->material_variant_id : null
                );

                $this->ensureRow($stock, $key, (int) $header->project_id, $item);
                $stock[$key][$quantityField] += $this->effectiveReceivedQuantity($item);
            }
        }

        $consumptions = MaterialConsumed::query()
            ->with(['items.materialType', 'items.materialVariant', 'items.brand', 'items.specification', 'items.grade', 'items.unit'])
            ->where('project_id', $projectId)
            ->whereIn('status', ['Approved', 'approved', 'Submitted', 'submitted'])
            ->get();

        foreach ($consumptions as $header) {
            $isApproved = strcasecmp((string) $header->status, 'Approved') === 0;
            $isSubmitted = strcasecmp((string) $header->status, 'Submitted') === 0;

            foreach ($header->items as $item) {
                if (! $item->material_type_id || ! $item->unit_master_id) {
                    continue;
                }

                $key = $this->variantKey(
                    (int) $header->project_id,
                    (int) $item->material_type_id,
                    $item->brand_master_id ? (int) $item->brand_master_id : null,
                    $item->material_specification_id ? (int) $item->material_specification_id : null,
                    $item->material_grade_id ? (int) $item->material_grade_id : null,
                    (int) $item->unit_master_id,
                    $item->material_variant_id ? (int) $item->material_variant_id : null
                );

                $this->ensureRow($stock, $key, (int) $header->project_id, $item);

                $stock[$key]['last_used_on'] = max($stock[$key]['last_used_on'], $header->consumed_date?->format('Y-m-d'));

                $consumed = (float) $item->quantity_consumed;
                $wastage = (float) $item->wastage_quantity;

                if ($isApproved) {
                    $stock[$key]['approved_consumed_qty'] += $consumed;
                    $stock[$key]['approved_wastage_qty'] += $wastage;
                } elseif ($isSubmitted) {
                    $stock[$key]['submitted_consumed_qty'] += $consumed;
                    $stock[$key]['submitted_wastage_qty'] += $wastage;
                }
            }
        }

        $sentOut = MaterialDispatch::sentFromSites($projectId)
            ->with(['items.materialType', 'items.materialVariant', 'items.brand', 'items.specification', 'items.grade', 'items.unit'])
            ->get();

        foreach ($sentOut->flatMap->items as $item) {
            $key = $this->itemKey($projectId, $item->getAttributes());
            $this->ensureRow($stock, $key, $projectId, $item);
            $stock[$key]['sent_out_qty'] += (float) $item->dispatched_quantity;
        }

        $rows = collect($stock)->map(function (array $row): array {
            $row['approved_issued_qty'] = $row['approved_consumed_qty'] + $row['approved_wastage_qty'];
            $row['book_stock_qty'] = $row['received_qty'] - $row['approved_issued_qty'] - $row['sent_out_qty'];
            $row['reserved_qty'] = $row['submitted_consumed_qty'] + $row['submitted_wastage_qty'];
            $row['available_qty'] = $row['book_stock_qty'] - $row['reserved_qty'];
            $row['usable_qty'] = $row['available_qty'] + $row['waiting_qty'];

            foreach ([
                'received_qty', 'sent_out_qty', 'approved_consumed_qty', 'approved_wastage_qty',
                'approved_issued_qty', 'submitted_consumed_qty', 'submitted_wastage_qty',
                'reserved_qty', 'book_stock_qty', 'available_qty', 'waiting_qty', 'usable_qty',
            ] as $field) {
                $row[$field] = round((float) $row[$field], 3);
            }

            return $row;
        })->values();

        if ($positiveAvailableOnly) {
            $rows = $rows->filter(fn (array $row): bool => $row['available_qty'] > 0)->values();
        }

        return $rows->sortBy([
            ['material_group', 'asc'],
            ['material_type_name', 'asc'],
            ['brand_name', 'asc'],
            ['specification_name', 'asc'],
            ['grade_name', 'asc'],
            ['variant_name', 'asc'],
            ['unit_name', 'asc'],
        ])->values();
    }

    /**
     * What the work of a day can have used: the material at site before that day's consumption.
     * Entering Material Consumed first must not stop the same quantity in Work Done, so whatever
     * was consumed on that day or later is added back. available_qty holds the result.
     */
    public function reportableOn(int $projectId, string $date): Collection
    {
        $usedSince = MaterialConsumedItem::query()
            ->whereHas('materialConsumed', fn ($entry) => $entry
                ->where('project_id', $projectId)
                ->whereIn('status', ['Approved', 'approved', 'Submitted', 'submitted'])
                ->whereDate('consumed_date', '>=', $date))
            ->get()
            ->groupBy(fn (MaterialConsumedItem $item): string => $this->itemKey($projectId, $item->getAttributes()))
            ->map(fn (Collection $items): float => $items->sum(fn (MaterialConsumedItem $item): float => $item->total_issued_quantity));

        return $this->projectInventory($projectId)
            ->map(fn (array $row): array => ['available_qty' => round($row['usable_qty'] + $usedSince->get($row['stock_key'], 0.0), 3)] + $row)
            ->filter(fn (array $row): bool => $row['available_qty'] > 0)
            ->values();
    }

    public function availableQuantity(
        int $projectId,
        int $materialTypeId,
        ?int $brandId,
        ?int $specificationId,
        ?int $gradeId,
        int $unitId,
        ?int $materialVariantId = null
    ): float {
        $key = $this->variantKey(
            $projectId,
            $materialTypeId,
            $brandId,
            $specificationId,
            $gradeId,
            $unitId,
            $materialVariantId
        );

        $row = $this->projectInventory($projectId)->firstWhere('stock_key', $key);

        return $row ? (float) $row['available_qty'] : 0.0;
    }

    /** @param  array<int, string>  $quantityFields  added up per item; an error is shown at the first */
    public function validateAvailableStock(
        int $projectId,
        array $items,
        array $quantityFields = ['quantity_consumed', 'wastage_quantity']
    ): void
    {
        $requested = [];

        foreach (array_values($items) as $index => $item) {
            $key = $this->itemKey($projectId, $item);

            $requested[$key] ??= ['quantity' => 0.0, 'first_row_index' => $index];
            $requested[$key]['quantity'] += collect($quantityFields)->sum(fn (string $field): float => (float) ($item[$field] ?? 0));
        }

        $inventory = $this->projectInventory($projectId)->keyBy('stock_key');
        $errors = [];

        foreach ($requested as $key => $request) {
            $inventoryRow = $inventory->get($key);
            $available = $inventoryRow ? (float) $inventoryRow['available_qty'] : 0.0;

            if ($request['quantity'] <= $available + 0.000001) {
                continue;
            }

            $index = $request['first_row_index'];
            $rowNumber = $index + 1;
            $label = $inventoryRow ? $this->stockLabel($inventoryRow) : 'the selected material combination';

            $errors["items.{$index}.{$quantityFields[0]}"][] =
                "Row {$rowNumber}: requested stock-out {$this->formatQuantity($request['quantity'])} "
                . "exceeds available stock {$this->formatQuantity($available)} for {$label}.";
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Materials of which more is taken than the stock holds.
     *
     * @param  string  $stockField  the quantity of projectInventory() to compare with
     * @return Collection<int, array<string, mixed>> stock rows with "taken" and "label" added
     */
    public function exceeding(int $projectId, iterable $items, string $stockField): Collection
    {
        $inventory = $this->projectInventory($projectId)->keyBy('stock_key');

        return collect($items)
            ->groupBy(fn (MaterialConsumedItem $item): string => $this->itemKey($projectId, $item->getAttributes()))
            ->map(function (Collection $rows, string $key) use ($inventory): array {
                $stock = $inventory->get($key, ['book_stock_qty' => 0.0, 'usable_qty' => 0.0, 'waiting_qty' => 0.0]);

                return $stock + [
                    'taken' => round($rows->sum(fn (MaterialConsumedItem $item): float => $item->total_issued_quantity), 3),
                    'label' => $rows->first()->display_name,
                    'unit' => $rows->first()->unit?->unit_code ?: $rows->first()->unit?->unit_name,
                ];
            })
            ->filter(fn (array $row): bool => $row['taken'] > $row[$stockField] + 0.0005)
            ->values();
    }

    public function variantKey(
        int $projectId,
        int $materialTypeId,
        ?int $brandId,
        ?int $specificationId,
        ?int $gradeId,
        int $unitId,
        ?int $materialVariantId = null
    ): string {
        return implode(':', [
            'new',
            $projectId,
            $materialTypeId,
            $brandId ?? 0,
            $specificationId ?? 0,
            $gradeId ?? 0,
            $unitId,
            $materialVariantId === null ? 'legacy' : 'v' . $materialVariantId,
        ]);
    }

    /** Stock key of anything that carries the material columns. */
    public function itemKey(int $projectId, array $item): string
    {
        $id = fn (string $column): ?int => empty($item[$column]) ? null : (int) $item[$column];

        return $this->variantKey(
            $projectId,
            (int) $item['material_type_id'],
            $id('brand_master_id'),
            $id('material_specification_id'),
            $id('material_grade_id'),
            (int) $item['unit_master_id'],
            $id('material_variant_id')
        );
    }

    private function ensureRow(array &$stock, string $key, int $projectId, mixed $item): void
    {
        if (isset($stock[$key])) {
            return;
        }

        $stock[$key] = [
            'stock_key' => $key,
            'project_id' => $projectId,
            'material_type_id' => (int) $item->material_type_id,
            'material_variant_id' => $item->material_variant_id ? (int) $item->material_variant_id : null,
            'variant_name' => $item->materialVariant?->display_name,
            'material_type_name' => $item->materialType?->material_type_name,
            'material_group' => $item->materialType?->material_group,
            'brand_master_id' => $item->brand_master_id ? (int) $item->brand_master_id : null,
            'brand_name' => $item->brand?->brand_name,
            'material_specification_id' => $item->material_specification_id ? (int) $item->material_specification_id : null,
            'specification_name' => $item->specification?->specification_name,
            'material_grade_id' => $item->material_grade_id ? (int) $item->material_grade_id : null,
            'grade_name' => $item->grade?->grade_name,
            'unit_master_id' => (int) $item->unit_master_id,
            'unit_name' => $item->unit?->unit_name,
            'unit_label' => $item->unit?->unit_code ?: ($item->unit?->symbol ?: $item->unit?->unit_name),
            'received_qty' => 0.0,
            'waiting_qty' => 0.0,
            'last_used_on' => null,
            'sent_out_qty' => 0.0,
            'approved_consumed_qty' => 0.0,
            'approved_wastage_qty' => 0.0,
            'submitted_consumed_qty' => 0.0,
            'submitted_wastage_qty' => 0.0,
        ];
    }

    private function effectiveReceivedQuantity(mixed $item): float
    {
        $verified =
            (float) $item->accepted_quantity
            + (float) $item->short_quantity
            + (float) $item->damaged_quantity
            + (float) $item->rejected_quantity;

        return $verified > 0
            ? (float) $item->accepted_quantity
            : (float) $item->quantity_received;
    }

    private function stockLabel(array $row): string
    {
        return collect([
            $row['material_type_name'] ?? null,
            $row['variant_name'] ?? null,
            $row['brand_name'] ?? null,
            $row['specification_name'] ?? null,
            $row['grade_name'] ?? null,
            $row['unit_name'] ?? null,
        ])->filter(fn ($value): bool => $value !== null && $value !== '')->implode(' / ');
    }

    private function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.');
    }
}
