<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ContractorLabourService;
use App\Services\ProjectCostService;
use App\Services\SpendingReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/** What was spent on each project, and on each trade category within it. */
class SpendingReportController extends Controller
{
    use ReadsReportPeriod;

    public function __construct(private ProjectCostService $costs, private SpendingReportService $spending, private ContractorLabourService $labour) {}

    public function index(Request $request): View
    {
        return view('accounts.spending.index', $this->report($request) + [
            'periods' => $this->periods(),
            'options' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
        ]);
    }

    public function download(Request $request, string $format)
    {
        $report = $this->report($request);
        $file = 'spending-'.$report['from'].'-to-'.$report['to'];

        return $format === 'excel'
            ? Excel::download(AccountsExport::spending($report['lines'], Project::query()->pluck('project_name', 'id')), $file.'.xlsx')
            : Pdf::loadView('accounts.spending.pdf', $report)->setPaper('a4')->download($file.'.pdf');
    }

    private function report(Request $request): array
    {
        // Project 0 is the Head Office, as on Project Cost.
        $chosen = $request->validate(['project' => ['nullable', 'integer']])['project'] ?? null;
        [$from, $to] = $this->period($request, config('accounts.starts_on'));
        $project = $chosen === null ? null : (int) $chosen;
        $name = match (true) {
            $project === null => null,
            $project === 0 => 'Head Office',
            default => Project::findOrFail($project)->project_name,
        };
        $entries = $this->costs->entries($from, $to)->when($project !== null, fn ($all) => $all->filter(fn (array $entry): bool => (int) $entry['project_id'] === $project)->values());
        $lines = $this->spending->lines($entries);
        $notCounted = $project === 0 ? [] : $this->costs->notCounted($from, $to, $this->labour, $project);
        $unpriced = $entries->where('unpriced', true)->unique('text')->count();

        return [
            'from' => $from, 'to' => $to, 'project' => $project, 'name' => $name, 'lines' => $lines,
            'total' => round($entries->sum('amount'), 2),
            'groups' => collect(ProjectCostService::GROUPS)->map(fn (string $label, string $group): array => [
                'label' => $label, 'amount' => round($entries->where('group', $group)->sum('amount'), 2), 'others' => $this->spending->others($lines, $group),
            ]),
            'projects' => $project === null ? $this->costs->summary($entries)->where('any', true)->values() : collect(),
            'trades' => $this->spending->trades($lines),
            'several' => $lines->where('several', true)->pluck('name')->unique()->values(),
            'notCounted' => array_filter([...$notCounted, $unpriced ? $unpriced.($unpriced === 1 ? ' transfer' : ' transfers').' between sites with an item that was never billed' : null]),
        ];
    }
}
