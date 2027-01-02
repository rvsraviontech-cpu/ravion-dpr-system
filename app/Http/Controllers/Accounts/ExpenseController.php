<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Services\AccountsService;
use App\Support\ProjectAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** An engineer's own money spent for the site. Everyone sees only their own here. */
class ExpenseController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function index(Request $request): View
    {
        $mine = fn () => AccountBill::query()->where('user_id', $request->user()->id);

        return view('accounts.expenses.index', [
            'expenses' => $mine()->with(['project', 'files', 'lines.payment.files'])->latest('bill_date')->latest('id')->paginate(20),
            'owed' => (float) $mine()->whereIn('status', ['Open', 'To check'])->sum(DB::raw('amount - paid_amount')),
        ]);
    }

    public function create(): View
    {
        return view('accounts.expenses.form', ['expense' => new AccountBill(['bill_date' => today()]), 'projects' => $this->projects(), 'officeAllowed' => ! $this->siteStaff()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, photoNeeded: true);

        DB::transaction(function () use ($request, $data): void {
            $expense = $this->accounts->saveBill(new AccountBill, $data + [
                'kind' => AccountBill::EXPENSE, 'status' => 'To check', 'user_id' => $request->user()->id,
                'payee_name' => $request->user()->name, 'created_by' => $request->user()->id,
            ]);
            AccountFile::keep($expense, $request->file('files', []));
        });

        return redirect()->route('accounts.expenses.index')->with('success', 'Expense sent to the accountant.');
    }

    public function edit(Request $request, AccountBill $expense): View
    {
        $this->authorizeOwn($request, $expense);

        return view('accounts.expenses.form', ['expense' => $expense->load('files'), 'projects' => $this->projects(), 'officeAllowed' => ! $this->siteStaff()]);
    }

    public function update(Request $request, AccountBill $expense): RedirectResponse
    {
        $data = $this->validated($request, photoNeeded: $expense->files()->doesntExist());

        DB::transaction(function () use ($request, $expense, $data): void {
            $expense = AccountBill::lockForUpdate()->findOrFail($expense->id);
            $this->authorizeOwn($request, $expense);
            $this->accounts->saveBill($expense, $data + ['status' => 'To check', 'reason' => null]);
            AccountFile::keep($expense, $request->file('files', []));
        });

        return redirect()->route('accounts.expenses.index')->with('success', 'Expense sent to the accountant.');
    }

    /** Site staff spend for a site they work on; the office may also spend for itself. */
    private function siteStaff(): bool
    {
        return in_array(auth()->user()->role?->name, ['Engineer', 'Site Engineer', 'Site Supervisor'], true);
    }

    private function projects(): Collection
    {
        return $this->siteStaff() ? auth()->user()->projects()->active()->orderBy('project_name')->get() : ProjectAccess::availableProjects();
    }

    private function authorizeOwn(Request $request, AccountBill $expense): void
    {
        abort_unless($expense->user_id === $request->user()->id && $expense->kind === AccountBill::EXPENSE, 404);
        abort_unless(in_array($expense->status, ['To check', 'Sent back'], true), 422, 'The accountant has already checked this expense.');
    }

    private function validated(Request $request, bool $photoNeeded): array
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'project_id' => [$this->siteStaff() ? 'required' : 'nullable', Rule::in($this->projects()->pluck('id'))],
            'category' => ['required', Rule::in(config('accounts.categories'))],
            'description' => ['required', 'string', 'max:1000'],
            'files' => [$photoNeeded ? 'required' : 'nullable', 'array', 'max:5'],
            'files.*' => AccountFile::RULES,
        ], [
            'project_id.required' => 'Choose the project.', 'category.required' => 'Choose what kind of expense it is.',
            'description.required' => 'Write what it was for.', 'bill_date.before_or_equal' => 'The date cannot be after today.',
        ] + ['files.required' => 'Add a photo of the bill. If there is none, take a photo of the payment.'] + BillController::fileMessages());
        unset($data['files']);

        return $data + ['due_date' => now()->parse($data['bill_date'])->addDays(config('accounts.days_to_pay'))];
    }
}
