<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\Contractor;
use App\Models\ContractorJob;
use App\Services\AccountsService;
use App\Services\ContractorLabourService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Each contractor on one page: terms, labour days to bill, agreed work, held amounts and bills. */
class ContractorController extends Controller
{
    public function __construct(private AccountsService $accounts, private ContractorLabourService $labour) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $unpaid = AccountBill::query()->unpaid()->where('kind', AccountBill::CONTRACTOR)->get()->groupBy('contractor_id');
        $days = $this->labour->unbilled()->groupBy('contractor_id');
        $jobs = ContractorJob::withWorkToBill()->get(['id', 'contractor_id'])->groupBy('contractor_id');
        $advances = AccountBill::query()->where('kind', AccountBill::ADVANCE)->where('status', 'Open')->where('paid_amount', '>', 0)->distinct()->pluck('contractor_id');

        $rows = Contractor::query()->when($search, fn ($query) => $query->where('contractor_name', 'like', "%{$search}%"))
            ->orderBy('contractor_name')->get()
            ->map(fn (Contractor $contractor): array => [
                'contractor' => $contractor,
                'days' => (int) $days->get($contractor->id)?->sum('days'),
                'jobs' => $jobs->get($contractor->id)?->count() ?? 0,
                'owed' => (float) $unpaid->get($contractor->id)?->sum('balance'),
                'held' => (float) $unpaid->get($contractor->id)?->sum(fn (AccountBill $bill): float => (float) $bill->held_amount),
                'advance' => $advances->contains($contractor->id) ? $this->accounts->advanceLeft($contractor->id) : 0.0,
            ])
            // The ones with something to do come first.
            ->sortByDesc(fn (array $row): int => ($row['days'] || $row['jobs'] ? 2 : 0) + ($row['owed'] > 0 || $row['advance'] > 0 ? 1 : 0))->values();

        return view('accounts.contractors.index', ['rows' => $rows, 'search' => $search]);
    }

    public function show(Contractor $contractor): View
    {
        $bills = AccountBill::query()->where('contractor_id', $contractor->id)->with(['project', 'charges'])->latest('bill_date')->latest('id')->get();
        $open = $bills->where('status', 'Open')->where('kind', AccountBill::CONTRACTOR);

        return view('accounts.contractors.show', [
            'contractor' => $contractor,
            'unbilled' => $this->labour->unbilled($contractor->id),
            'jobs' => ContractorJob::query()->where('contractor_id', $contractor->id)->with(['project', 'type', 'items', 'bills'])->orderByRaw("status = 'Closed'")->latest('id')->get(),
            'bills' => $bills,
            'totals' => [
                'Billed' => (float) $open->sum('amount'),
                'Paid' => (float) $open->sum('paid_amount'),
                'Can be paid now' => (float) $open->sum('payable_now'),
                'Held back' => (float) $open->sum(fn (AccountBill $bill): float => (float) $bill->held_amount),
                'Advance left' => $this->accounts->advanceLeft($contractor->id),
            ],
        ]);
    }

    public function terms(Request $request, Contractor $contractor): RedirectResponse
    {
        $contractor->update($request->validate([
            'commission_percent' => ['required', 'numeric', 'between:0,100'],
            'hold_percent' => ['required', 'numeric', 'between:0,100'],
        ]));

        return back()->with('success', 'Terms saved. They count for new bills.');
    }

    public function release(Request $request, AccountBill $bill): RedirectResponse
    {
        $held = rupees($bill->held_amount);
        $this->accounts->releaseHeld($bill, $request->user());

        return back()->with('success', "{$held} of {$bill->number} is released. Accounts can pay it now.");
    }
}
