<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\MaterialReceivedItem;
use App\Models\Project;
use App\Models\Vendor;
use App\Services\ItemPriceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/** How the price of each item changes from bill to bill. */
class ItemPriceController extends Controller
{
    use ReadsReportPeriod;

    private const SHOW = ['all' => 'All items', 'up' => 'Price went up', 'down' => 'Price came down'];

    public function __construct(private ItemPriceService $prices) {}

    public function index(Request $request): View
    {
        $report = $this->report($request);
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('accounts.prices.index', [
            'rows' => new LengthAwarePaginator($report['rows']->forPage($page, 50), $report['rows']->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'tabs' => self::SHOW, 'periods' => $this->periods(),
            'projects' => Project::query()->orderBy('project_name')->get(['id', 'project_name']),
            'vendors' => Vendor::query()->orderBy('vendor_name')->get(['id', 'vendor_name']),
            'trades' => DB::table('material_bible_trades')->where('is_active', true)->orderBy('name')->pluck('name')->push(ItemPriceService::NO_TRADE),
        ] + $report);
    }

    public function download(Request $request, string $format)
    {
        $report = $this->report($request);
        $file = 'item-prices-'.$report['from'].'-to-'.$report['to'];

        return $format === 'excel'
            ? Excel::download(AccountsExport::itemPrices($report['purchases'], $report['rows']), $file.'.xlsx')
            : Pdf::loadView('accounts.prices.pdf', $report + ['filters' => $this->filterNames($request)])->setPaper('a4', 'landscape')->download($file.'.pdf');
    }

    /** One item, bill by bill. */
    public function show(Request $request, MaterialReceivedItem $item): View
    {
        [$from, $to] = $this->period($request, ItemPriceService::firstBillDate());
        $withGst = $request->input('price') === 'gst';
        $key = ItemPriceService::key($item);
        $same = $this->prices->purchases($to, $withGst, ['product' => $item->material_type_id]);
        $all = $same->where('key', $key)->values();
        $rows = $all->map(fn (array $row, int $index): array => $row + ItemPriceService::change($row['price'], $index ? $all[$index - 1]['price'] : null))
            ->filter(fn (array $row): bool => $row['date']->format('Y-m-d') >= $from)->values();

        return view('accounts.prices.show', [
            'item' => $item, 'name' => ItemPriceService::name($item), 'unit' => ItemPriceService::unit($item), 'path' => array_filter($this->prices->path($item)),
            'from' => $from, 'to' => $to, 'withGst' => $withGst, 'rows' => $rows, 'periods' => $this->periods(),
            'vendors' => $rows->groupBy(fn (array $row): string => $row['bill']->payee_key)->map(fn ($mine): array => ['name' => $mine->last()['vendor'], 'times' => $mine->count(), 'last' => $mine->last(),
                'low' => $mine->min('price'), 'high' => $mine->max('price'), 'average' => round($mine->sum(fn (array $row): float => $row['price'] * $row['quantity']) / $mine->sum('quantity'), 2)])->sortBy('average')->values(),
            // Without a product there is nothing to compare with.
            'others' => $item->material_type_id ? $this->prices->summary($same->where('key', '!=', $key)->values(), $from) : collect(),
        ]);
    }

    private function report(Request $request): array
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'trade' => ['nullable', 'string', 'max:255'], 'project' => ['nullable', 'integer'], 'vendor' => ['nullable', 'integer'], 'show' => ['nullable', 'string'], 'price' => ['nullable', 'string']]);
        [$from, $to] = $this->period($request, today()->subYear()->format('Y-m-d'));
        $withGst = ($filters['price'] ?? null) === 'gst';
        $purchases = $this->prices->purchases($to, $withGst, $filters);
        $rows = $this->prices->summary($purchases, $from);
        $show = array_key_exists($filters['show'] ?? '', self::SHOW) ? $filters['show'] : 'all';
        $up = $rows->where('change', '>', 0)->sortByDesc('percent')->values();
        $down = $rows->where('change', '<', 0)->sortBy('percent')->values();
        $counts = ['all' => $rows->count(), 'up' => $up->count(), 'down' => $down->count()];
        $rows = match ($show) {
            'up' => $up, 'down' => $down, default => $rows,
        };

        return ['from' => $from, 'to' => $to, 'withGst' => $withGst, 'show' => $show, 'counts' => $counts, 'rows' => $rows,
            'purchases' => $purchases->filter(fn (array $row): bool => $row['date']->format('Y-m-d') >= $from)->whereIn('key', $rows->pluck('last.key')->all())->values()];
    }

    private function filterNames(Request $request): string
    {
        return collect([
            self::SHOW[$request->input('show')] ?? null, $request->input('trade'),
            $request->filled('project') ? Project::find($request->input('project'))?->project_name : null,
            $request->filled('vendor') ? Vendor::find($request->input('vendor'))?->vendor_name : null,
            $request->filled('search') ? '"'.$request->input('search').'"' : null,
        ])->filter()->implode(', ');
    }
}
