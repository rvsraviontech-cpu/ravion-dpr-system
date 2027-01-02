<?php

namespace App\Services;

use App\Models\AccountBill;
use App\Models\MaterialDispatchItem;
use App\Models\MaterialReceivedItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was paid for each item, bill by bill. An item is one product in one size, grade, make and unit,
 * so a price is only ever compared with the same thing.
 */
class ItemPriceService
{
    private const SAME_ITEM = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id', 'pending_material_classification_id'];

    /** What the names of items need. */
    public const NAMES = ['materialType', 'materialVariant', 'brand', 'specification', 'grade', 'unit', 'pendingClassification'];

    public const NO_TRADE = 'No trade category';

    private ?Collection $paths = null;

    /**
     * Every item on a verified vendor bill up to a date, oldest first.
     *
     * @param  array{search?: ?string, trade?: ?string, project?: ?string, vendor?: ?string, product?: ?int}  $filters
     */
    public function purchases(string $to, bool $withGst, array $filters = []): Collection
    {
        $words = array_filter(explode(' ', mb_strtolower(trim((string) ($filters['search'] ?? '')))));

        return MaterialReceivedItem::query()
            ->where('line_amount', '>', 0)->where('accepted_quantity', '>', 0)
            ->when($filters['product'] ?? null, fn ($query, $id) => $query->where('material_type_id', $id))
            ->whereHas('materialReceived', fn ($receipt) => $receipt
                ->whereNotNull('grand_total')
                ->when($filters['project'] ?? null, fn ($query, $id) => $query->where('project_id', $id))
                ->whereHas('accountBill', fn ($bill) => $bill->where('status', 'Open')->whereDate('bill_date', '<=', $to)
                    ->when($filters['vendor'] ?? null, fn ($query, $id) => $query->where('vendor_id', $id))))
            ->with([...self::NAMES, 'materialReceived.project', 'materialReceived.accountBill'])
            ->get()
            ->map(function (MaterialReceivedItem $item) use ($withGst): array {
                $bill = $item->materialReceived->accountBill;
                $quantity = (float) $item->accepted_quantity;
                $paid = (float) $item->line_amount - ($withGst ? 0 : (float) $item->tax_amount);

                return [
                    'id' => $item->id, 'key' => self::key($item), 'product' => $item->material_type_id, 'name' => self::name($item), 'unit' => self::unit($item),
                    'path' => $this->path($item), 'date' => $bill->bill_date, 'bill' => $bill, 'vendor' => $bill->payee_name,
                    'project' => $item->materialReceived->project?->project_name ?? 'Head Office',
                    'quantity' => $quantity, 'price' => round($paid / $quantity, 2), 'amount' => (float) $item->line_amount,
                ];
            })
            ->when($words, fn (Collection $rows) => $rows->filter(function (array $row) use ($words): bool {
                $text = mb_strtolower(implode(' ', [$row['name'], ...$row['path']]));

                return collect($words)->every(fn (string $word): bool => str_contains($text, $word));
            }))
            ->when($filters['trade'] ?? null, fn (Collection $rows, string $trade) => $rows->where('path.0', $trade))
            ->sortBy([['date', 'asc'], ['id', 'asc']])->values();
    }

    /** One row per item bought in the period, with its last price against the bill before that one. */
    public function summary(Collection $purchases, string $from): Collection
    {
        return $purchases->groupBy('key')->map(function (Collection $all) use ($from): ?array {
            $period = $all->filter(fn (array $row): bool => $row['date']->format('Y-m-d') >= $from);

            if ($period->isEmpty()) {
                return null;
            }

            $last = $all->last();
            $before = $all->count() > 1 ? $all[$all->count() - 2] : null;

            return ['last' => $last, 'before' => $before, 'low' => $period->min('price'), 'high' => $period->max('price'),
                'times' => $period->count(), 'quantity' => round($period->sum('quantity'), 3), 'amount' => round($period->sum('amount'), 2)]
                + self::change($last['price'], $before['price'] ?? null);
        })->filter()->sortBy(fn (array $row): string => mb_strtolower($row['last']['name']))->values();
    }

    /** @return array{change: ?float, percent: ?float} */
    public static function change(float $now, ?float $before): array
    {
        return ['change' => $before === null ? null : round($now - $before, 2), 'percent' => $before ? round(($now - $before) * 100 / $before, 1) : null];
    }

    public static function key(MaterialReceivedItem|MaterialDispatchItem $item): string
    {
        return collect(self::SAME_ITEM)->map(fn (string $column): int => (int) $item->getAttribute($column))->implode('-');
    }

    public static function name(MaterialReceivedItem|MaterialDispatchItem $item): string
    {
        $name = $item instanceof MaterialReceivedItem ? $item->display_name
            : collect([$item->brand?->brand_name, $item->specification?->specification_name, $item->grade?->grade_name, $item->materialType?->material_type_name ?? $item->product_name])->filter()->implode(' ');
        $size = trim((string) $item->materialVariant?->variant_name);

        return ($name ?: 'Material without a name').($size !== '' && ! str_contains(mb_strtolower($name), mb_strtolower($size)) ? ', '.$size : '');
    }

    public static function unit(MaterialReceivedItem|MaterialDispatchItem $item): string
    {
        return (string) ($item->unit?->unit_code ?: $item->unit?->unit_name);
    }

    /**
     * Trade, Main and Sub Category from the Product Master. A product listed under several counts once:
     * under the category of its own size if there is one, else the first it was given.
     *
     * @return array{string, string, string}
     */
    public function path(MaterialReceivedItem|MaterialDispatchItem $item): array
    {
        $this->paths ??= DB::table('material_bible_product_mappings as map')
            ->join('material_bible_sub_categories as sub', 'sub.id', '=', 'map.material_bible_sub_category_id')
            ->join('material_bible_main_categories as main', 'main.id', '=', 'sub.material_bible_main_category_id')
            ->join('material_bible_trades as trade', 'trade.id', '=', 'main.material_bible_trade_id')
            ->where('map.is_active', true)->where('sub.is_active', true)->where('main.is_active', true)->where('trade.is_active', true)
            ->orderBy('map.sort_order')->orderBy('map.id')
            ->get(['map.material_type_id', 'map.material_variant_id', 'trade.name as trade', 'main.name as main', 'sub.name as sub'])
            ->groupBy('material_type_id');

        $mine = $this->paths->get($item->material_type_id, collect());
        $path = ($item->material_variant_id ? $mine->firstWhere('material_variant_id', $item->material_variant_id) : null)
            ?? $mine->firstWhere('material_variant_id', null) ?? $mine->first();

        return $path ? [$path->trade, $path->main, $path->sub] : [self::NO_TRADE, '', ''];
    }

    /** The product is listed under more than one trade, so its cost could be looked for elsewhere. */
    public function hasSeveralTrades(MaterialReceivedItem|MaterialDispatchItem $item): bool
    {
        $this->path($item);

        return $this->paths->get($item->material_type_id, collect())->unique('trade')->count() > 1;
    }

    public static function firstBillDate(): string
    {
        return substr((string) AccountBill::query()->where('status', 'Open')->min('bill_date'), 0, 10) ?: config('accounts.starts_on');
    }
}
