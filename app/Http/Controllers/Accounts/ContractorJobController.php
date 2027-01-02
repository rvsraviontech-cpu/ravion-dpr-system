<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountFile;
use App\Models\Contractor;
use App\Models\ContractorJob;
use App\Models\ContractorJobItem;
use App\Models\Project;
use App\Models\WorkDoneItem;
use App\Services\AccountsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Agreed work of a contractor: stages of a fixed contract, or work measured by quantity. */
class ContractorJobController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function create(Request $request): View
    {
        $contractor = Contractor::findOrFail($request->integer('contractor'));

        return $this->form(new ContractorJob(['contractor_id' => $contractor->id, 'kind' => ContractorJob::FIXED, 'hold_percent' => $contractor->hold_percent]));
    }

    public function store(Request $request): RedirectResponse
    {
        $contractorId = (int) $request->validate(['contractor_id' => ['required', 'exists:contractors,id']])['contractor_id'];
        $job = $this->save($request, new ContractorJob(['contractor_id' => $contractorId, 'created_by' => $request->user()->id]));

        return redirect()->route('accounts.contractors.jobs.show', $job)->with('success', 'Work saved.');
    }

    public function edit(ContractorJob $job): View
    {
        return $this->form($job);
    }

    public function update(Request $request, ContractorJob $job): RedirectResponse
    {
        $this->save($request, $job);

        return redirect()->route('accounts.contractors.jobs.show', $job)->with('success', 'Work saved.');
    }

    public function show(ContractorJob $job): View
    {
        $job->load(['contractor', 'project', 'items.billedLines', 'items.approver', 'bills.charges']);

        // What the engineers wrote under Work Done, to compare with before approving.
        $done = WorkDoneItem::query()->where('contractor_id', $job->contractor_id)->where('quantity_completed', '>', 0)
            ->whereHas('header', fn (Builder $header) => $header->where('project_id', $job->project_id))
            ->with(['bibleOperation', 'workActivity', 'activityMapping', 'activity'])->get()
            ->groupBy(fn (WorkDoneItem $item): string => ($item->activity_name ?: 'Work').'|'.$item->unit)
            ->map(fn ($items): array => ['name' => $items[0]->activity_name ?: 'Work', 'unit' => $items[0]->unit, 'quantity' => (float) $items->sum('quantity_completed')])
            ->sortBy('name')->values();

        return view('accounts.contractors.job', [
            'job' => $job,
            'done' => $done,
            'covered' => $job->labourDays()->selectRaw('count(*) as days, min(work_date) as first_day, max(work_date) as last_day')->first(),
        ]);
    }

    /** The PMO confirms how much is finished. Only that can be billed. */
    public function approve(Request $request, ContractorJob $job): RedirectResponse
    {
        $typed = $request->validate(['approved' => ['required', 'array'], 'approved.*' => ['nullable', 'numeric', 'min:0', 'max:999999999']])['approved'];

        $changed = DB::transaction(function () use ($request, $job, $typed): int {
            $changed = 0;
            foreach ($job->items()->with('billedLines')->lockForUpdate()->get() as $item) {
                $quantity = round((float) ($typed[$item->id] ?? $item->approved_quantity), 3);

                if ($quantity === round((float) $item->approved_quantity, 3)) {
                    continue;
                }
                if ($quantity < $item->billed_quantity) {
                    throw ValidationException::withMessages(['approved' => $job->isFixed() ? "{$item->name} is already on a bill." : formatQuantity($item->billed_quantity)." {$item->unit} of {$item->name} is already on a bill, so less cannot be approved."]);
                }

                $item->update(['approved_quantity' => $quantity, 'approved_by' => $request->user()->id, 'approved_at' => now()]);
                $changed++;
            }

            return $changed;
        });

        return back()->with($changed ? 'success' : 'error', $changed ? 'Approved. Accounts can now make the bill.' : 'Nothing was changed.');
    }

    public function bill(Request $request, ContractorJob $job): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0'],
            'bill_number' => ['nullable', 'string', 'max:100'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'adjustment' => ['nullable', 'numeric', 'between:-999999999,999999999'],
            'adjustment_reason' => ['nullable', Rule::requiredIf(round((float) $request->input('adjustment'), 2) != 0), 'string', 'max:200'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AccountFile::RULES,
        ], ['adjustment_reason.required' => 'Write why the amount is corrected.'] + BillController::fileMessages());

        $bill = DB::transaction(function () use ($request, $job, $data) {
            $parts = [];
            foreach ($job->items()->lockForUpdate()->with('billedLines')->get() as $item) {
                $quantity = round((float) ($data['quantities'][$item->id] ?? 0), 3);

                if ($quantity > $item->to_bill) {
                    throw ValidationException::withMessages(['quantities' => "Only ".formatQuantity($item->to_bill)." {$item->unit} of {$item->name} is approved and not billed yet."]);
                }

                $parts[] = ['contractor_job_item_id' => $item->id, 'name' => $item->name, 'quantity' => $quantity, 'unit' => $item->unit, 'rate' => $item->rate, 'amount' => round($quantity * (float) $item->rate, 2)];
            }

            if (array_sum(array_column($parts, 'amount')) <= 0) {
                throw ValidationException::withMessages(['quantities' => 'Choose the approved work to bill.']);
            }

            $parts[] = ['name' => 'Correction: '.($data['adjustment_reason'] ?? ''), 'amount' => round((float) ($data['adjustment'] ?? 0), 2)];
            $bill = $this->accounts->contractorBill($job->contractor, $job->project_id, $parts, (float) $job->hold_percent, [
                'bill_number' => filled($data['bill_number'] ?? null) ? trim($data['bill_number']) : null, 'bill_date' => $data['bill_date'],
                'contractor_job_id' => $job->id, 'category' => $job->kind, 'description' => $job->name,
            ]);
            AccountFile::keep($bill, $request->file('files', []));

            return $bill;
        });

        return redirect()->route('accounts.bills.show', $bill)->with('success', "{$bill->number} is made from the approved work.".($bill->approval === 'Waiting' ? ' It is waiting for the CEO’s approval.' : ''));
    }

    private function form(ContractorJob $job): View
    {
        return view('accounts.contractors.job-form', [
            'job' => $job->load(['contractor', 'items.billedLines']),
            'projects' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
        ]);
    }

    private function save(Request $request, ContractorJob $job): ContractorJob
    {
        $data = $request->validate([
            'project_id' => ['required', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(ContractorJob::KINDS)],
            'status' => ['nullable', Rule::in(['Open', 'Closed'])],
            'hold_percent' => ['nullable', 'numeric', 'between:0,100'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'max:100'],
            'items.*.id' => ['nullable', 'integer', 'distinct'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.rate' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ], [
            'name.required' => 'Write what the work is.', 'items.required' => 'Add at least one stage or kind of work.',
            'items.*.name.required' => 'Every line needs a name.', 'items.*.rate.required' => 'Every line needs an amount.',
        ]);

        return DB::transaction(function () use ($job, $data): ContractorJob {
            $fixed = $data['kind'] === ContractorJob::FIXED;
            $saved = $job->exists ? $job->items()->with('billedLines')->lockForUpdate()->get()->keyBy('id') : collect();
            $started = $saved->contains(fn (ContractorJobItem $item): bool => (float) $item->approved_quantity > 0);

            if ($started && ($job->kind !== $data['kind'] || $job->project_id !== (int) $data['project_id'])) {
                throw ValidationException::withMessages(['kind' => 'Work on this is already approved, so its type and project cannot change.']);
            }

            $job->fill(['hold_percent' => (float) ($data['hold_percent'] ?? 0), 'status' => $data['status'] ?? $job->status] + collect($data)->except('items')->all())->save();

            foreach ($data['items'] as $row) {
                $item = $saved->pull((int) ($row['id'] ?? 0));
                $values = ['name' => trim($row['name']), 'rate' => round((float) $row['rate'], 2), 'unit' => $fixed ? null : ($row['unit'] ?? null), 'quantity' => $fixed ? 1 : round((float) ($row['quantity'] ?? 0), 3)];

                if ($item && (float) $item->approved_quantity > 0 && (float) $item->rate !== $values['rate']) {
                    throw ValidationException::withMessages(['items' => "{$item->name} is already approved at ".rupees($item->rate).'. Add a new line for the new rate.']);
                }

                $item ? $item->update($values) : $job->items()->create($values);
            }

            // Nothing in Accounts is deleted: a line taken off is kept and only hidden.
            foreach ($saved as $item) {
                if ((float) $item->approved_quantity > 0) {
                    throw ValidationException::withMessages(['items' => "{$item->name} is already approved, so it cannot be taken off."]);
                }
                $item->update(['removed' => true]);
            }

            return $job;
        });
    }
}
