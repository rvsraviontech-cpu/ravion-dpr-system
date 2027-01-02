<?php

namespace App\Services;

use App\Models\MaterialReceived;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Support\Collection;

/**
 * Splits the entries of ProjectCostService by trade category and item, and the rest by kind of work or
 * expense. Nothing is added or left out, so the totals are always those of Project Cost.
 */
class SpendingReportService
{
    public const ON_BILLS = 'Charges on vendor bills (auto, hamali, round-off)';

    public const SEPARATE = 'Auto, hamali and other charges paid separately';

    public const NO_ITEMS = 'Vendor bills entered without items';

    public function __construct(private ItemPriceService $items) {}

    /** One row per item or amount: group, path of three headings, name, unit, quantity, amount and project. */
    public function lines(Collection $entries): Collection
    {
        (new Models($entries->pluck('receipts')->filter()->flatten(1)->all()))->loadMissing(array_map(fn (string $name): string => 'items.'.$name, ItemPriceService::NAMES));
        (new Models($entries->pluck('lines')->filter()->flatten(1)->pluck('item')->all()))->loadMissing(array_diff(ItemPriceService::NAMES, ['pendingClassification']));
        (new Models($entries->where('group', 'contractors')->pluck('bill')->filter()->all()))->loadMissing('job.type');

        return $entries->flatMap(fn (array $entry): array => array_map(fn (array $line): array => $line + ['project_id' => $entry['project_id'], 'group' => $entry['group']], $this->split($entry)))->values();
    }

    private function split(array $entry): array
    {
        $bill = $entry['bill'];
        $plain = fn (string $heading, ?float $amount = null): array => ['heading' => $heading, 'path' => null, 'key' => null, 'name' => $heading, 'unit' => '', 'quantity' => null, 'amount' => $amount ?? $entry['amount']];
        $item = fn ($item, float $quantity, float $amount): array => ['heading' => null, 'path' => $this->items->path($item), 'several' => $this->items->hasSeveralTrades($item), 'key' => ItemPriceService::key($item),
            'name' => ItemPriceService::name($item), 'unit' => ItemPriceService::unit($item), 'quantity' => $quantity, 'amount' => $amount, 'item_id' => $item instanceof \App\Models\MaterialReceivedItem && $quantity > 0 ? $item->id : null];

        return match (true) {
            $entry['group'] === 'contractors' => [$plain($bill->job?->type?->name ?? ($bill->job ? 'Other contract work' : 'Without a contract'))],
            $entry['group'] === 'labour' => [$plain('Wages of company labour')],
            $entry['group'] !== 'materials' => [$plain($bill->category ?: 'Other')],
            isset($entry['lines']) => array_map(fn (array $line): array => $item($line['item'], $line['quantity'], $line['amount']), $entry['lines']),
            isset($entry['receipts']) => $entry['receipts']->flatMap(function (MaterialReceived $receipt) use ($item, $plain): array {
                $rest = round((float) $receipt->grand_total - $receipt->items->sum(fn ($row): float => (float) $row->line_amount), 2);

                return [...$receipt->items->map(fn ($row): array => $item($row, (float) $row->accepted_quantity, (float) $row->line_amount))->all(), ...($rest != 0 ? [$plain(self::ON_BILLS, $rest)] : [])];
            })->all(),
            $bill->charges->isNotEmpty() => [$plain(self::SEPARATE)],
            default => [$plain(self::NO_ITEMS)],
        };
    }

    /** Trades with their items, biggest first: name, amount, and sections of Main > Sub Category. */
    public function trades(Collection $lines): Collection
    {
        return $lines->whereNotNull('path')->groupBy('path.0')->map(fn (Collection $trade, $name): array => [
            'name' => (string) $name,
            'amount' => round($trade->sum('amount'), 2),
            'sections' => $trade->groupBy(fn (array $line): string => implode(' > ', array_filter([$line['path'][1], $line['path'][2]])))->map(fn (Collection $section, $title): array => [
                'name' => (string) $title,
                'amount' => round($section->sum('amount'), 2),
                'items' => $section->groupBy('key')->map(fn (Collection $rows): array => [
                    'name' => $rows[0]['name'], 'unit' => $rows[0]['unit'], 'item_id' => $rows->pluck('item_id')->filter()->first(), 'several' => $rows[0]['several'],
                    'quantity' => round($rows->sum('quantity'), 3), 'amount' => round($rows->sum('amount'), 2),
                ])->filter(fn (array $row): bool => $row['amount'] != 0 || $row['quantity'] != 0)->sortByDesc('amount')->values(),
            ])->filter(fn (array $section): bool => $section['items']->isNotEmpty())->sortByDesc('amount')->values(),
        ])->filter(fn (array $trade): bool => $trade['sections']->isNotEmpty())->sortByDesc('amount')->values();
    }

    /** Everything that is not an item: charges on materials, contractors, labour and expenses. */
    public function others(Collection $lines, string $group): Collection
    {
        return $lines->whereNull('path')->where('group', $group)->groupBy('heading')
            ->map(fn (Collection $rows, $name): array => ['name' => (string) $name, 'amount' => round($rows->sum('amount'), 2)])
            ->filter(fn (array $row): bool => $row['amount'] != 0)->sortByDesc('amount')->values();
    }
}
