<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\ExpenseInstruction;
use App\Models\ExpenseType;
use App\Models\Project;
use App\Services\MonthlyExpenseService;
use App\Services\SalaryService;
use App\Services\TestingEntriesService;
use App\Support\TestingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The monthly bills, such as salaries and rent, by type, and the CEO's instructions on them. */
class MonthlyExpenseController extends Controller
{
    public function __construct(private MonthlyExpenseService $expenses) {}

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $now = $this->expenses->bills($month);
        $before = $this->expenses->bills($month->subMonth());
        // Bills cannot be dated after today, so nothing is added to a month that has not begun.
        $canAdd = $request->user()->hasPermission('accounts.manage') && $month->lte(today());
        $lines = $canAdd ? $this->expenses->lines($month, $now) : collect();

        // Every type is listed, so that a bill that is missing this month is noticed.
        $rows = ExpenseType::query()->orderBy('id')->pluck('name')->map(fn (string $type): array => [
            'topic' => $type,
            'bills' => $now->where('category', $type)->sortBy('bill_date')->values(),
            // Salaries list the employees themselves.
            'lines' => $type === SalaryService::type() ? [] : $lines->get($type, []),
            'before' => round((float) $before->where('category', $type)->sum('amount'), 2),
        ] + $this->sums($now->where('category', $type)));

        return view('accounts.monthly', [
            'month' => $month,
            'rows' => $rows,
            'total' => $this->sums($now) + ['before' => round($rows->sum('before'), 2)],
            'open' => $request->input('topic'),
            'canAdd' => $canAdd,
            // In testing mode a type without any bill can be deleted.
            'unused' => TestingMode::on() && $request->user()->hasPermission('accounts.manage') ? ExpenseType::query()->where('name', '!=', SalaryService::type())
                ->whereNotIn('name', AccountBill::query()->where('kind', AccountBill::MONTHLY)->whereNotNull('category')->select('category'))->pluck('id', 'name') : collect(),
            'projects' => $canAdd ? Project::query()->orderBy('project_name')->get(['id', 'project_name']) : collect(),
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

    /** Several bills of one type, written on the page itself. */
    public function add(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        // A line that was opened and left empty is not a bill.
        $request->merge(['rows' => array_filter((array) $request->input('rows'), fn ($row): bool => is_array($row) && (filled($row['name'] ?? null) || filled($row['amount'] ?? null)))]);
        $last = $month->endOfMonth()->min(today())->format('Y-m-d');
        $data = $request->validate([
            'topic' => ['required', Rule::exists('expense_types', 'name'), Rule::notIn([SalaryService::type()])],
            'bill_date' => ['required', 'date', 'after_or_equal:'.$month->format('Y-m-d'), 'before_or_equal:'.$last],
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.name' => ['required', 'string', 'max:255'],
            'rows.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'rows.*.project_id' => ['nullable', 'exists:projects,id'],
            'rows.*.due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'rows.*.files' => ['nullable', 'array', 'max:5'],
            'rows.*.files.*' => AccountFile::RULES,
        ], [
            'topic.not_in' => SalaryService::BY_EMPLOYEE,
            'rows.required' => 'Choose a line, or write a name and an amount.',
            'rows.*.name.required' => 'Write the name beside every amount.',
            'rows.*.amount.required' => 'Write the amount beside every name.', 'rows.*.amount.gt' => 'Every amount must be more than zero.',
            'rows.*.due_date.after_or_equal' => 'The "Pay by" date cannot be before the bill date.',
            'rows.*.files.*.mimes' => 'Only photos and PDFs can be added.', 'rows.*.files.*.max' => 'Each photo or PDF may be up to 10 MB.',
            'bill_date.*' => "The bill date must be in {$month->format('F Y')} and not after today.",
        ]);
        $added = $this->expenses->add($data['topic'], CarbonImmutable::parse($data['bill_date']), $data['rows'], $request->user());

        return redirect()->route('accounts.monthly.index', ['month' => $month->format('Y-m'), 'topic' => $data['topic']])
            ->with('success', ($added->count() === 1 ? 'The bill of '.$added[0]->payee_name : $added->count().' bills').' under '.$data['topic'].', '.rupees($added->sum('amount')).', '.($added->count() === 1 ? 'is saved and waits' : 'are saved and wait').' for the CEO’s approval.');
    }

    /** A type that is missing in the list. */
    public function addType(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $name = $request->validate(['new_type' => ['required', 'string', 'max:60']], ['new_type.required' => 'Write the name of the new expense type.'])['new_type'];
        $type = ExpenseType::add($name, $request->user());

        return redirect()->route('accounts.monthly.index', ['month' => $month->format('Y-m'), 'topic' => $type->name])->with('success', "\"{$type->name}\" is in the list now. Add its bills under it.");
    }

    /** In testing mode only. */
    public function removeType(ExpenseType $type, TestingEntriesService $testing): RedirectResponse
    {
        $testing->deleteType($type);

        return back()->with('success', "{$type->name} is deleted from the list.");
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
