<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\ExpenseInstruction;
use App\Models\ExpenseType;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** The monthly bills, such as salaries and rent, by type, and the CEO's instructions on them. */
class MonthlyExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $month = $this->month($request);
        $now = $this->bills($month);
        $before = $this->bills($month->subMonth());

        // Every type is listed, so that a bill that is missing this month is noticed.
        $rows = ExpenseType::query()->orderBy('id')->pluck('name')->map(fn (string $type): array => [
            'topic' => $type,
            'bills' => $now->where('category', $type)->sortBy('bill_date')->values(),
            'before' => round((float) $before->where('category', $type)->sum('amount'), 2),
        ] + $this->sums($now->where('category', $type)));

        return view('accounts.monthly', [
            'month' => $month,
            'rows' => $rows,
            'total' => $this->sums($now) + ['before' => round($rows->sum('before'), 2)],
            'open' => $rows->first(fn (array $row): bool => $row['topic'] === (string) $request->string('topic')),
            'instructions' => ExpenseInstruction::query()->whereDate('month', $month)->whereNull('withdrawn_at')->with(['creator', 'noter'])->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $data = $request->validate(['topic' => ['nullable', 'string', 'max:100'], 'text' => ['required', 'string', 'max:1000']], ['text.required' => 'Write the instruction.']);
        ExpenseInstruction::create(['month' => $month, 'created_by' => $request->user()->id] + $data);

        return back()->with('success', 'Accounts can see your instruction now.');
    }

    public function note(Request $request, ExpenseInstruction $instruction): RedirectResponse
    {
        abort_if($instruction->withdrawn_at || $instruction->noted_at, 422, 'This instruction is already noted or taken back.');
        $instruction->update(['noted_by' => $request->user()->id, 'noted_at' => now()]);

        return back()->with('success', 'The CEO can see that you have noted it.');
    }

    public function withdraw(ExpenseInstruction $instruction): RedirectResponse
    {
        abort_if($instruction->withdrawn_at, 422, 'This instruction is already taken back.');
        $instruction->update(['withdrawn_at' => now()]);

        return back()->with('success', 'The instruction is taken back.');
    }

    private function month(Request $request): CarbonImmutable
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return $month ? CarbonImmutable::createFromFormat('!Y-m', $month) : CarbonImmutable::today()->startOfMonth();
    }

    /** @return Collection<int, AccountBill> */
    private function bills(CarbonImmutable $month): Collection
    {
        return AccountBill::query()->where('status', 'Open')->where('kind', AccountBill::MONTHLY)
            ->whereDate('bill_date', '>=', $month)->whereDate('bill_date', '<=', $month->endOfMonth())
            ->with(['project', 'receipts', 'charges'])->orderBy('id')->get();
    }

    private function sums(Collection $bills): array
    {
        return [
            'count' => $bills->count(),
            'amount' => round((float) $bills->sum('amount'), 2),
            'paid' => round((float) $bills->sum('paid_amount'), 2),
            'waiting' => round((float) $bills->sum('to_release'), 2),
        ];
    }
}
