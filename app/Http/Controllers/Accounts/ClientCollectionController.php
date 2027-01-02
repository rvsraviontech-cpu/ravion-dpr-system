<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\ClientPaymentContract;
use App\Models\ClientPaymentMilestone;
use App\Models\Project;
use App\Services\ClientCollectionService;
use App\Services\ProjectCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class ClientCollectionController extends Controller
{
    public function __construct(private ClientCollectionService $collections, private ProjectCostService $costs) {}

    public function index(Request $request): View
    {
        $all = $this->rows($request);
        $show = $request->input('show');

        return view('accounts.collections.index', [
            'all' => $all,
            'rows' => $all->filter(fn (array $row): bool => match ($show) {
                'due' => $row['due'] > 0, 'late' => $row['late'] > 0, default => true,
            })->values(),
            'without' => Project::query()->where('status', 'Active')->whereNotIn('id', $all->pluck('project.id'))->orderBy('project_name')->get(),
            'seesCost' => $this->seesCost($request),
        ]);
    }

    public function export(Request $request)
    {
        return Excel::download(AccountsExport::collections($this->rows($request), $this->seesCost($request)), 'client-collections-'.today()->format('Y-m-d').'.xlsx');
    }

    public function show(Request $request, Project $project): View
    {
        $contract = ClientPaymentContract::query()->where('project_id', $project->id)
            ->with(['project', 'milestones.certifier', 'receipts' => fn ($query) => $query->with(['milestone', 'account', 'recorder', 'voider', 'files'])->orderByDesc('received_on')->orderByDesc('id')])->first();

        return view('accounts.collections.show', [
            'project' => $project, 'contract' => $contract, 'seesCost' => $this->seesCost($request),
            'row' => $contract ? $this->collections->summary($contract, $this->seesCost($request) ? $this->out($this->costs->moneyOut(), $project->id) : null) : null,
            'payments' => $contract ? $contract->receipts->groupBy('payment_key') : collect(),
        ]);
    }

    public function complete(Request $request, ClientPaymentMilestone $stage): RedirectResponse
    {
        $data = $request->validate([
            'completed_on' => ['required', 'date', 'before_or_equal:today'],
            'due_on' => ['nullable', 'date', 'after_or_equal:completed_on'],
        ], [
            'completed_on.before_or_equal' => 'The completion date cannot be after today.',
            'due_on.after_or_equal' => 'The client cannot be asked to pay before the stage is complete.',
        ]);
        $this->collections->complete($stage, $request->user(), $data['completed_on'], $data['due_on'] ?? null);

        return back()->with('success', "{$stage->title} is complete. Accounts is told that its amount is due.");
    }

    public function reopen(Request $request, ClientPaymentMilestone $stage): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $this->collections->reopen($stage, $reason);

        return back()->with('success', "{$stage->title} is not complete any more, so its amount is not due.");
    }

    public function paidBefore(Request $request, int $project): RedirectResponse
    {
        $amount = $request->validate(['paid_out_before' => ['nullable', 'numeric', 'min:0', 'max:999999999999']])['paid_out_before'] ?? null;
        ClientPaymentContract::query()->where('project_id', $project)->firstOrFail()->update(['paid_out_before' => $amount]);

        return back()->with('success', 'Saved.');
    }

    /** Every project with an agreement, the longest late first. */
    private function rows(Request $request): Collection
    {
        $out = $this->seesCost($request) ? $this->costs->moneyOut() : null;

        return ClientPaymentContract::query()->with(['project', 'milestones', 'receipts'])->get()
            ->map(fn (ClientPaymentContract $contract): array => $this->collections->summary($contract, $out ? $this->out($out, $contract->project_id) : null))
            ->sortBy([['late', 'desc'], ['due', 'desc'], ['project.project_name', 'asc']])->values();
    }

    private function out(Collection $out, int $projectId): array
    {
        return $out->get($projectId, ['paid' => 0.0, 'personal' => 0.0, 'unpaid' => 0.0]);
    }

    private function seesCost(Request $request): bool
    {
        return $request->user()->hasPermission('project_costs.view');
    }
}
