<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\Contractor;
use App\Models\ContractorJob;
use App\Models\ContractorJobItem;
use App\Models\ContractType;
use App\Models\Project;
use App\Models\ProjectFloor;
use App\Models\WorkDoneItem;
use App\Services\AccountsService;
use App\Services\TestingEntriesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Contracts awarded to contractors. The agreed figures are fixed on award and no bill can go beyond them. */
class ContractorJobController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function index(Request $request): View
    {
        $jobs = ContractorJob::query()->with(['contractor', 'project', 'type', 'items', 'bills'])
            ->when($request->input('type'), fn (Builder $query, $id) => $query->where('contract_type_id', $id))
            ->when($request->input('project_id'), fn (Builder $query, $id) => $query->where('project_id', $id))
            ->when($request->input('contractor_id'), fn (Builder $query, $id) => $query->where('contractor_id', $id))
            ->when($request->input('status'), fn (Builder $query, $status) => $status === 'extra' ? $query->whereIn('id', ContractorJob::withExtraWaiting()->select('id')) : $query->where('status', $status))
            ->orderByRaw("status = 'Closed'")->latest('id')->paginate(30)->withQueryString();

        return view('accounts.contracts.index', [
            'jobs' => $jobs,
            'types' => ContractType::query()->orderBy('name')->get(),
            'projects' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
            'contractors' => Contractor::query()->whereIn('id', ContractorJob::query()->select('contractor_id'))->orderBy('contractor_name')->pluck('contractor_name', 'id'),
            'extras' => ContractorJob::withExtraWaiting()->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $contractor = Contractor::find($request->integer('contractor'));

        return $this->form(new ContractorJob(['contractor_id' => $contractor?->id, 'hold_percent' => $contractor?->hold_percent ?? 0]));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saved($request, $this->save($request, new ContractorJob(['created_by' => $request->user()->id])));
    }

    public function edit(ContractorJob $job): View|RedirectResponse
    {
        return $job->status === 'Draft' ? $this->form($job) : redirect()->route('accounts.contracts.show', $job)->with('error', 'The agreed figures are fixed since the award. Add extra work instead.');
    }

    public function update(Request $request, ContractorJob $job): RedirectResponse
    {
        return $this->saved($request, $this->save($request, $job));
    }

    private function saved(Request $request, ContractorJob $job): RedirectResponse
    {
        if ($request->boolean('award')) {
            $this->setStatus($job, 'Draft', ['status' => 'Open', 'awarded_by' => $request->user()->id, 'awarded_at' => now()]);
        }

        return redirect()->route('accounts.contracts.show', $job)->with('success', $request->boolean('award') ? "{$job->number} is awarded to {$job->contractor->contractor_name}." : 'Saved as a draft. Award it when everything is agreed.');
    }

    public function show(ContractorJob $job): View
    {
        $job->load(['contractor', 'project', 'type', 'awarder', 'items.billedLines', 'items.approver', 'items.asker', 'items.decider', 'bills.charges']);

        // What the engineers wrote under Work Done, to compare with before approving.
        $done = WorkDoneItem::query()->where('contractor_id', $job->contractor_id)->where('quantity_completed', '>', 0)
            ->whereHas('header', fn (Builder $header) => $header->where('project_id', $job->project_id))
            ->with(['bibleOperation', 'workActivity', 'activityMapping', 'activity'])->get()
            ->groupBy(fn (WorkDoneItem $item): string => ($item->activity_name ?: 'Work').'|'.$item->unit)
            ->map(fn ($items): array => ['name' => $items[0]->activity_name ?: 'Work', 'unit' => $items[0]->unit, 'quantity' => (float) $items->sum('quantity_completed')])
            ->sortBy('name')->values();

        return view('accounts.contracts.show', [
            'job' => $job,
            'done' => $done,
            'covered' => $job->labourDays()->selectRaw('count(*) as days, min(work_date) as first_day, max(work_date) as last_day')->first(),
        ]);
    }

    /* ------------------------------------------------------------ Status */

    /** In testing mode only. */
    public function destroy(Request $request, ContractorJob $job, TestingEntriesService $testing): RedirectResponse
    {
        $testing->deleteContract($job, $request->user());

        return redirect()->route('accounts.contracts.index')->with('success', "{$job->number} is deleted with its bills.");
    }

    public function award(Request $request, ContractorJob $job): RedirectResponse
    {
        $this->setStatus($job, 'Draft', ['status' => 'Open', 'awarded_by' => $request->user()->id, 'awarded_at' => now()]);

        return back()->with('success', "{$job->number} is awarded. Its agreed figures are now fixed.");
    }

    /** Back to a draft to correct a mistake, as long as no work is approved or billed. */
    public function reopen(ContractorJob $job): RedirectResponse
    {
        DB::transaction(function () use ($job): void {
            $locked = ContractorJob::query()->lockForUpdate()->findOrFail($job->id);

            if (! $locked->canBeReopened()) {
                throw ValidationException::withMessages(['status' => 'Work on this contract has already started, so its agreed figures stay. Add extra work instead.']);
            }

            $locked->update(['status' => 'Draft', 'awarded_by' => null, 'awarded_at' => null]);
        });

        return redirect()->route('accounts.contracts.edit', $job);
    }

    public function close(Request $request, ContractorJob $job): RedirectResponse
    {
        $open = $request->boolean('open');
        $this->setStatus($job, $open ? 'Closed' : 'Open', ['status' => $open ? 'Open' : 'Closed']);

        return back()->with('success', $open ? 'The contract is open again.' : 'The contract is closed. Nothing more can be approved or billed on it.');
    }

    private function setStatus(ContractorJob $job, string $from, array $values): void
    {
        DB::transaction(function () use ($job, $from, $values): void {
            $locked = ContractorJob::query()->lockForUpdate()->findOrFail($job->id);
            abort_unless($locked->status === $from, 422, 'The status of this contract has changed. Please open it again.');

            if ($values['status'] === 'Open' && $locked->agreed_amount <= 0) {
                throw ValidationException::withMessages(['items' => 'Enter the agreed quantities and rates before you award it.']);
            }

            $locked->update($values);
        });
    }

    /* ------------------------------------------------------------ Extra work */

    public function addExtra(Request $request, ContractorJob $job): RedirectResponse
    {
        abort_unless($job->status === 'Open', 422, 'Extra work can be added to an awarded contract only.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:30', 'required_with:quantity'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:999999999', 'required_with:unit'],
            'rate' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'name.required' => 'Write what the extra work is.', 'rate.required' => 'Enter the rate or the amount.', 'reason.required' => 'Write why it is needed.',
            'unit.required_with' => 'Write the unit, such as sq ft.', 'quantity.required_with' => 'Enter the quantity, or leave the unit empty for one amount.',
        ]);

        $job->items()->create([
            'name' => trim($data['name']), 'unit' => $data['unit'] ?? null, 'quantity' => $data['quantity'] ?? 1, 'rate' => $data['rate'],
            'extra_status' => 'Waiting', 'extra_reason' => $data['reason'], 'extra_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Extra work is sent for approval. It can be billed once it is approved and finished.');
    }

    public function decideExtra(Request $request, ContractorJob $job, ContractorJobItem $item): RedirectResponse
    {
        abort_unless($item->contractor_job_id === $job->id, 404);
        $approved = $request->input('decision') === 'approve';
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', Rule::requiredIf(! $approved), 'string', 'max:500'],
        ], ['note.required' => 'Write why it is rejected.']);

        DB::transaction(function () use ($request, $item, $approved, $data): void {
            $locked = ContractorJobItem::query()->lockForUpdate()->findOrFail($item->id);
            abort_unless($locked->extra_status === 'Waiting', 422, 'This is not waiting for approval.');
            $locked->update(['extra_status' => $approved ? 'Approved' : 'Rejected', 'extra_note' => $data['note'] ?? null, 'extra_decided_by' => $request->user()->id, 'extra_decided_at' => now()]);
        });

        return back()->with('success', $approved ? "{$item->name}, ".rupees($item->amount).', is approved as extra.' : "{$item->name} is rejected.");
    }

    /* ------------------------------------------------------------ Finished work and bills */

    /** The PMO confirms how much is finished, never more than was agreed. */
    public function approve(Request $request, ContractorJob $job): RedirectResponse
    {
        abort_unless($job->status === 'Open', 422, 'Work can be approved on an awarded contract only.');
        $typed = $request->validate(['approved' => ['required', 'array'], 'approved.*' => ['nullable', 'numeric', 'min:0', 'max:999999999']])['approved'];

        $changed = DB::transaction(function () use ($request, $job, $typed): int {
            $changed = 0;
            foreach ($job->items()->with('billedLines')->lockForUpdate()->get()->filter->counts() as $item) {
                if (! isset($typed[$item->id])) {
                    continue;
                }

                $quantity = round((float) $typed[$item->id] / ($item->isLumpSum() ? 100 : 1), 3);

                if ($quantity === round((float) $item->approved_quantity, 3)) {
                    continue;
                }
                if ($quantity > (float) $item->quantity) {
                    throw ValidationException::withMessages(['approved' => "Only {$item->show($item->quantity)} of {$item->name} is agreed. Add the rest as extra work, which needs its own approval."]);
                }
                if ($quantity < $item->billed_quantity) {
                    throw ValidationException::withMessages(['approved' => "{$item->show($item->billed_quantity)} of {$item->name} is already on a bill, so less cannot be approved."]);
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
            'deduction' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'deduction_reason' => ['nullable', Rule::requiredIf((float) $request->input('deduction') > 0), 'string', 'max:200'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AccountFile::RULES,
        ], ['deduction_reason.required' => 'Write why the amount is deducted.'] + BillController::fileMessages());

        $bill = DB::transaction(function () use ($request, $job, $data): AccountBill {
            // Locked, so two bills made at the same time cannot pass the agreed amount together.
            $job = ContractorJob::query()->lockForUpdate()->findOrFail($job->id);
            abort_unless($job->status === 'Open', 422, 'Only an awarded contract can be billed.');
            $parts = [];

            foreach ($job->items()->with('billedLines')->get()->filter->counts() as $item) {
                $quantity = round((float) ($data['quantities'][$item->id] ?? 0) / ($item->isLumpSum() ? 100 : 1), 3);

                if ($quantity > $item->to_bill) {
                    throw ValidationException::withMessages(['quantities' => "Only {$item->show($item->to_bill)} of {$item->name} is approved and not billed yet."]);
                }

                $parts[] = ['contractor_job_item_id' => $item->id, 'name' => $item->name, 'quantity' => $quantity, 'unit' => $item->unit, 'rate' => $item->rate, 'amount' => $item->amountFor($quantity)];
            }

            $amount = array_sum(array_column($parts, 'amount'));
            if ($amount <= 0) {
                throw ValidationException::withMessages(['quantities' => 'Choose the approved work to bill.']);
            }

            $parts[] = ['name' => 'Deduction: '.($data['deduction_reason'] ?? ''), 'amount' => -round((float) ($data['deduction'] ?? 0), 2)];

            if (round($job->billed_amount + $amount - (float) ($data['deduction'] ?? 0), 2) > $job->limit) {
                throw ValidationException::withMessages(['quantities' => 'All bills together would be more than '.rupees($job->limit).', the agreed amount with its approved extra.']);
            }

            $bill = $this->accounts->contractorBill($job->contractor, $job->project_id, $parts, (float) $job->hold_percent, [
                'bill_number' => filled($data['bill_number'] ?? null) ? trim($data['bill_number']) : null, 'bill_date' => $data['bill_date'],
                'contractor_job_id' => $job->id, 'category' => $job->type?->name ?? $job->basis, 'description' => "{$job->number}, {$job->name}",
            ]);
            AccountFile::keep($bill, $request->file('files', []));

            return $bill;
        });

        return redirect()->route('accounts.bills.show', $bill)->with('success', "{$bill->number} is made from the approved work.".($bill->approval === 'Waiting' ? ' It is waiting for the CEO’s approval.' : ''));
    }

    /* ------------------------------------------------------------ Form */

    private function form(ContractorJob $job): View
    {
        return view('accounts.contracts.form', [
            'job' => $job->load(['contractor', 'items']),
            'contractors' => Contractor::query()->orderBy('contractor_name')->get(['id', 'contractor_name', 'hold_percent']),
            'types' => ContractType::query()->where('is_active', true)->orWhere('id', $job->contract_type_id)->orderBy('name')->pluck('name', 'id'),
            'projects' => Project::query()->orderBy('project_name')->pluck('project_name', 'id'),
            // For a contract on slab area: one line for each floor.
            'floors' => ProjectFloor::query()->where('is_active', true)->with('block')->orderBy('project_block_id')->orderBy('sequence')->get()
                ->groupBy('project_id')->map(fn ($floors) => $floors->map(fn (ProjectFloor $floor): string => collect([$floor->block?->name, $floor->name])->filter()->implode(', '))->values()),
        ]);
    }

    private function save(Request $request, ContractorJob $job): ContractorJob
    {
        $measured = $request->input('basis') !== ContractorJob::LUMP_SUM;
        $data = $request->validate([
            'contractor_id' => ['required', 'exists:contractors,id'],
            'project_id' => ['required', 'exists:projects,id'],
            'contract_type_id' => ['required', 'exists:contract_types,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'basis' => ['required', Rule::in(array_keys(ContractorJob::BASES))],
            'hold_percent' => ['nullable', 'numeric', 'between:0,100'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'max:200'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.unit' => [Rule::requiredIf($measured), 'nullable', 'string', 'max:30'],
            'items.*.quantity' => [Rule::requiredIf($measured), 'nullable', 'numeric', 'gt:0', 'max:999999999'],
            'items.*.rate' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
        ], [
            'contractor_id.required' => 'Choose the contractor.', 'project_id.required' => 'Choose the project.', 'contract_type_id.required' => 'Choose the contract type.',
            'items.required' => 'Add at least one line.', 'items.*.name.required' => 'Every line needs a name.', 'items.*.rate.required' => $measured ? 'Every line needs a rate.' : 'Every line needs an amount.',
            'items.*.unit.required' => 'Every line needs a unit, such as sq ft.', 'items.*.quantity.required' => 'Every line needs its agreed quantity. It is the most that can be billed.',
        ]);

        return DB::transaction(function () use ($job, $data, $measured): ContractorJob {
            if ($job->exists) {
                $job = ContractorJob::query()->lockForUpdate()->findOrFail($job->id);
                abort_unless($job->status === 'Draft', 422, 'The agreed figures are fixed since the award.');
            }

            $data['name'] = trim((string) ($data['name'] ?? '')) ?: ContractType::find($data['contract_type_id'])->name;
            $job->fill(['hold_percent' => (float) ($data['hold_percent'] ?? 0)] + collect($data)->except('items')->all())->save();
            $saved = $job->items()->get()->keyBy('id');

            foreach ($data['items'] as $row) {
                $values = ['name' => trim($row['name']), 'rate' => round((float) $row['rate'], 2), 'unit' => $measured ? trim($row['unit']) : null, 'quantity' => $measured ? round((float) $row['quantity'], 3) : 1];
                $item = $saved->pull((int) ($row['id'] ?? 0));
                $item ? $item->update($values) : $job->items()->create($values);
            }

            // Nothing in Accounts is deleted: a line taken off is kept and only hidden.
            $saved->each(fn (ContractorJobItem $item) => $item->update(['removed' => true]));

            return $job->unsetRelation('items');
        });
    }
}
