<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ContractorLabourService;
use App\Services\ProjectCostService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectCostController extends Controller
{
    public function __construct(private ProjectCostService $costs, private ContractorLabourService $labour) {}

    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);

        return view('accounts.costs.index', [
            'from' => $from, 'to' => $to,
            'rows' => $this->costs->summary($this->costs->entries($from, $to)),
            'notCounted' => $this->costs->notCounted($from, $to, $this->labour),
        ]);
    }

    /** One project, or the Head Office as project 0. */
    public function show(Request $request, int $project): View
    {
        [$from, $to] = $this->period($request);
        $name = $project ? Project::findOrFail($project)->project_name : 'Head Office';
        $entries = $this->costs->entries($from, $to)->filter(fn (array $entry): bool => (int) $entry['project_id'] === $project)->values();

        return view('accounts.costs.show', [
            'from' => $from, 'to' => $to, 'name' => $name, 'entries' => $entries, 'projectId' => $project,
            'row' => $this->costs->summary($entries)->first(fn (array $row): bool => (int) $row['project']?->id === $project),
            'notCounted' => $project ? $this->costs->notCounted($from, $to, $this->labour, $project) : [],
        ]);
    }

    private function period(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);

        return [$data['from'] ?? config('accounts.starts_on'), $data['to'] ?? today()->format('Y-m-d')];
    }
}
