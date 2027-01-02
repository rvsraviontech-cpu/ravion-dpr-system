<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\ExpenseInstruction;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** All expenses of a month by kind, and the CEO's instructions on them. */
class MonthlyExpenseController extends Controller
{
    private const MATERIALS = 'Materials (vendor bills)';

    private const NOT_NAMED = 'Not named';

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $bills = $this->bills($month);
        $before = $this->bills($month->subMonth())->where('kind', '!=', AccountBill::ADVANCE)->groupBy(fn (AccountBill $bill): string => $this->key($this->topic($bill)));
        [$advances, $counted] = $bills->partition('kind', AccountBill::ADVANCE);

        // A kind that had expenses last month is listed too, so that a missing bill is noticed.
        $now = $counted->groupBy(fn (AccountBill $bill): string => $this->key($this->topic($bill)));
        $rows = $now->keys()->merge($before->keys())->unique()->map(fn (string $key): array => [
            'topic' => $this->topic(($now[$key] ?? $before[$key])->first()),
            'bills' => ($now[$key] ?? collect())->sortBy('bill_date')->values(),
            'before' => round((float) ($before[$key] ?? collect())->sum('amount'), 2),
        ] + $this->sums($now[$key] ?? collect()))->sortByDesc('amount')->values();

        return view('accounts.monthly', [
            'month' => $month,
            'rows' => $rows,
            'total' => $this->sums($counted) + ['before' => round($rows->sum('before'), 2)],
            'advances' => $advances->values(),
            'open' => $rows->first(fn (array $row): bool => $this->key($row['topic']) === $this->key((string) $request->string('topic'))),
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

    /** @return Collection<int, AccountBill> Also expenses that Accounts has not checked yet. */
    private function bills(CarbonImmutable $month): Collection
    {
        return AccountBill::query()->whereIn('status', ['Open', 'To check'])
            ->whereDate('bill_date', '>=', $month)->whereDate('bill_date', '<=', $month->endOfMonth())
            ->with(['project', 'receipts', 'charges'])->orderBy('id')->get();
    }

    private function topic(AccountBill $bill): string
    {
        return match ($bill->kind) {
            AccountBill::VENDOR => self::MATERIALS,
            AccountBill::CONTRACTOR => 'Contractor bills',
            AccountBill::WAGES => 'Labour wages',
            AccountBill::EXPENSE => $bill->isForMaterials() ? 'Materials (bought by engineers)' : $this->named($bill),
            default => $this->named($bill),
        };
    }

    private function named(AccountBill $bill): string
    {
        return trim((string) $bill->category) ?: self::NOT_NAMED;
    }

    private function key(string $topic): string
    {
        return mb_strtolower($topic);
    }

    private function sums(Collection $bills): array
    {
        $open = $bills->where('status', 'Open');

        return [
            'count' => $bills->count(),
            'amount' => round((float) $bills->sum('amount'), 2),
            'paid' => round((float) $bills->sum('paid_amount'), 2),
            'waiting' => round((float) $open->sum('to_release') + (float) $bills->where('status', 'To check')->sum('amount'), 2),
        ];
    }
}
