<?php

namespace App\Services;

use App\Models\AccountBill;
use App\Models\ClientPaymentContract;
use App\Models\MaterialDispatch;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedItem;
use App\Models\Project;
use App\Models\WeeklyLabourPaymentRegister;
use Illuminate\Support\Collection;

/**
 * What each project cost in a period. A bill counts when it is verified, whether paid or not.
 * Advances are not a cost; the contractor's bill is.
 */
class ProjectCostService
{
    public const GROUPS = ['materials' => 'Materials', 'labour' => 'Company labour', 'contractors' => 'Contractors', 'expenses' => 'Site expenses', 'other' => 'Other'];

    private const PRODUCT = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];

    /** Every cost in the period, one entry per bill and project. A null project is the Head Office. */
    public function entries(string $from, string $to): Collection
    {
        $entries = collect();
        $bills = AccountBill::query()->where('status', 'Open')->where('kind', '!=', AccountBill::ADVANCE)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)->with(['receipts', 'charges'])->get();

        foreach ($bills as $bill) {
            $group = match (true) {
                $bill->kind === AccountBill::VENDOR, $bill->charges->isNotEmpty() => 'materials',
                $bill->kind === AccountBill::WAGES => 'labour',
                $bill->kind === AccountBill::CONTRACTOR => 'contractors',
                $bill->kind === AccountBill::EXPENSE => 'expenses',
                default => 'other',
            };
            // One vendor bill can cover deliveries to several projects.
            $parts = $bill->receipts->isEmpty() ? [[$bill->project_id, (float) $bill->amount]]
                : $bill->receipts->groupBy('project_id')->map(fn (Collection $receipts, $id): array => [$id ?: null, (float) $receipts->sum('grand_total'), $receipts])->values()->all();

            foreach ($parts as $part) {
                $entries->push(['project_id' => $part[0], 'group' => $group, 'amount' => $part[1], 'receipts' => $part[2] ?? null, 'date' => $bill->bill_date, 'bill' => $bill,
                    'name' => $bill->payee_name, 'text' => collect([$bill->category, $bill->bill_number ? 'bill '.$bill->bill_number : null])->filter()->implode(', ')]);
            }
        }

        return $entries->concat($this->oldRegisters($from, $to))->concat($this->transfers($from, $to))->sortBy('date')->values();
    }

    /** Weeks paid before registers became bills in Accounts. */
    private function oldRegisters(string $from, string $to): Collection
    {
        return WeeklyLabourPaymentRegister::query()->whereIn('status', ['approved', 'paid'])
            ->whereDate('week_end_date', '>=', $from)->whereDate('week_end_date', '<=', $to)
            ->whereNotIn('id', AccountBill::query()->whereNotNull('labour_register_id')->where('status', '!=', 'Cancelled')->select('labour_register_id'))
            ->with('details.allocations')->get()
            ->flatMap(fn (WeeklyLabourPaymentRegister $register) => $register->details->flatMap->allocations->groupBy('project_id')
                ->map(fn (Collection $rows, $id): array => ['project_id' => $id, 'group' => 'labour', 'amount' => (float) $rows->sum('total_wage'), 'date' => $register->week_end_date, 'bill' => null,
                    'name' => 'Labour wages '.$register->register_number, 'text' => 'Paid before Accounts was used'])->values());
    }

    /** Material sent from one site to another takes its cost with it, at the last rate billed for it. */
    private function transfers(string $from, string $to): Collection
    {
        $entries = collect();
        $dispatches = MaterialDispatch::query()->where('source_type', MaterialDispatch::SOURCE_SITE)->whereNotNull('source_project_id')
            ->whereIn('status', MaterialDispatch::SENT_STATUSES)->whereDate('dispatch_date', '>=', $from)->whereDate('dispatch_date', '<=', $to)->with('items')->get();

        foreach ($dispatches as $dispatch) {
            $amount = 0.0;
            $unpriced = [];
            $lines = [];

            foreach ($dispatch->items as $item) {
                $quantity = (float) $item->accepted_quantity;
                if ($quantity <= 0) {
                    continue;
                }

                $billed = MaterialReceivedItem::query()->where('line_amount', '>', 0)->where('accepted_quantity', '>', 0);
                foreach (self::PRODUCT as $column) {
                    $billed->where($column, $item->{$column});
                }
                $billed = $billed->whereHas('materialReceived', fn ($receipt) => $receipt->whereNotNull('grand_total')->whereDate('received_date', '<=', $dispatch->dispatch_date))->latest('id')->first();

                if (! $billed) {
                    $unpriced[] = $item->product_name;

                    continue;
                }

                $value = round($quantity * (float) $billed->line_amount / (float) $billed->accepted_quantity, 2);
                $amount += $value;
                $lines[] = ['item' => $item, 'quantity' => $quantity, 'amount' => $value];
            }

            $text = $unpriced ? 'No bill found for '.implode(', ', $unpriced) : 'Valued at the last bill';
            foreach ([[$dispatch->project_id, 1, 'Material from another site'], [$dispatch->source_project_id, -1, 'Material sent to another site']] as [$projectId, $sign, $name]) {
                $entries->push(['project_id' => $projectId, 'group' => 'materials', 'amount' => $sign * $amount,
                    'lines' => array_map(fn (array $line): array => ['item' => $line['item'], 'quantity' => $sign * $line['quantity'], 'amount' => $sign * $line['amount']], $lines), 'date' => $dispatch->dispatch_date, 'bill' => null,
                    'name' => "{$name}, {$dispatch->dispatch_number}", 'text' => $text, 'unpriced' => $unpriced !== []]);
            }
        }

        return $entries;
    }

    /** Totals of each project, with the projects that had costs first. */
    public function summary(Collection $entries): Collection
    {
        $values = ClientPaymentContract::query()->whereNotIn('status', ['cancelled', 'Cancelled', 'draft', 'Draft'])->get()->groupBy('project_id')
            ->map(fn (Collection $contracts): float => (float) $contracts->sum(fn ($contract) => (float) $contract->agreed_amount + (float) $contract->approved_variations));
        $rows = $entries->groupBy(fn (array $entry): int => (int) $entry['project_id']);

        return Project::query()->orderBy('project_name')->get()
            ->map(fn (Project $project): array => $this->row($project, $rows->get($project->id, collect()), ($values->get($project->id) ?: (float) $project->contract_value)))
            ->when($rows->has(0), fn (Collection $all) => $all->push($this->row(null, $rows[0], 0.0)))
            ->filter(fn (array $row): bool => $row['any'] || $row['project']?->status === 'Active')
            ->sortByDesc('total')->values();
    }

    private function row(?Project $project, Collection $entries, float $contract): array
    {
        return ['project' => $project, 'any' => $entries->isNotEmpty(), 'contract' => $contract, 'total' => round($entries->sum('amount'), 2)]
            + collect(self::GROUPS)->map(fn ($label, string $group): float => round($entries->where('group', $group)->sum('amount'), 2))->all();
    }

    /** Costs the ERP knows about but cannot value yet, so nobody takes the total as complete. */
    public function notCounted(string $from, string $to, ContractorLabourService $labour, ?int $projectId = null): array
    {
        $receipts = MaterialReceived::acrossProjects()->where('status', 'Approved')->whereNull('grand_total')->where('receipt_source', '!=', MaterialReceived::SOURCE_DISPATCH)
            ->whereDate('received_date', '>=', $from)->whereDate('received_date', '<=', $to)->when($projectId, fn ($query) => $query->where('project_id', $projectId))->count();
        $days = (int) $labour->unbilled()->when($projectId, fn (Collection $rows) => $rows->where('project_id', $projectId))->sum('days');
        $checks = AccountBill::query()->where('status', 'To check')->when($projectId, fn ($query) => $query->where('project_id', $projectId))->count();

        return array_filter([
            $receipts ? $receipts.($receipts === 1 ? ' delivery whose bill is' : ' deliveries whose bills are').' not verified' : null,
            $days ? $days.' contractor labour '.($days === 1 ? 'day' : 'days').' not billed' : null,
            $checks ? $checks.($checks === 1 ? ' expense' : ' expenses').' not checked' : null,
        ]);
    }
}
