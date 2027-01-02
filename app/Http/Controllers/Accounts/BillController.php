<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
use App\Models\AccountSetting;
use App\Models\Contractor;
use App\Models\ExpenseInstruction;
use App\Models\ExpenseType;
use App\Models\ContractorJob;
use App\Models\MoneyAccount;
use App\Models\Project;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AccountsService;
use App\Services\SalaryService;
use App\Services\TestingEntriesService;
use App\Support\TestingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

/** What the company owes. Vendor bills come from the receipts; everything else is entered here. */
class BillController extends Controller
{
    public const TABS = [
        'pay' => 'To pay', 'overdue' => 'Overdue', 'soon' => 'Next 3 days', 'waiting' => 'Waiting for CEO', 'check' => 'To check', 'held' => 'Held back',
    ];

    /** Bills that are done with have a page of their own. */
    public const DONE_TABS = ['paid' => 'Paid', 'cancelled' => 'Cancelled'];

    public function __construct(private AccountsService $accounts) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (array_key_exists($request->input('tab'), self::DONE_TABS)) {
            return redirect()->route('accounts.bills.paid', $request->query());
        }

        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'pay';
        $due = fn (): Builder => AccountBill::query()->due();
        $left = fn (Builder $query): float => (float) $query->sum(DB::raw('amount - paid_amount - held_amount'));

        return view('accounts.bills.index', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'bills' => $this->filtered($request, $tab)->with(['project', 'fromProject', 'receipts', 'charges'])->paginate(25)->withQueryString(),
            'projects' => $this->projects(),
            'totals' => [
                'Left to pay' => [$left($due()), 'pay'],
                'Overdue' => [$left($due()->where('due_date', '<', today())), 'overdue'],
                'Pay in the next 3 days' => [$left($due()->whereBetween('due_date', [today(), today()->addDays(AccountBill::SOON)])), 'soon'],
                'Waiting for CEO' => [round((float) AccountBill::query()->forCeo()->get()->sum('to_release'), 2), 'waiting'],
            ],
            'instructions' => ExpenseInstruction::query()->toNote()->with('creator')->orderBy('id')->get(),
            'toCheck' => AccountBill::query()->where('status', 'To check')->count(),
        ]);
    }

    /** Bills that are paid in full, the last paid first. */
    public function paid(Request $request): View
    {
        $tab = array_key_exists($request->input('tab'), self::DONE_TABS) ? $request->input('tab') : 'paid';
        $query = $this->filtered($request, $tab);

        return view('accounts.bills.paid', [
            'tab' => $tab,
            'tabs' => self::DONE_TABS,
            'total' => (float) (clone $query)->reorder()->sum('amount'),
            'bills' => $query->with(['project', 'fromProject', 'receipts', 'charges', 'lines.payment.account', 'lines.payment.files'])->paginate(25)->withQueryString(),
            'projects' => $this->projects(),
        ]);
    }

    public function export(Request $request)
    {
        $tab = array_key_exists($request->input('tab'), self::TABS + self::DONE_TABS) ? $request->input('tab') : 'all';
        $bills = $this->filtered($request, $tab)->with(['project', 'fromProject', 'receipts', 'charges'])->get();

        return Excel::download(AccountsExport::bills($bills), 'bills-'.today()->format('Y-m-d').'.xlsx');
    }

    /** What is owed to each vendor, contractor and engineer. */
    public function balances(): View
    {
        $payees = AccountBill::query()->unpaid()->get()->groupBy('payee_key')->map(fn ($bills): array => [
            'name' => $bills->first()->payee_name,
            'kind' => match (true) {
                $bills->first()->vendor_id !== null => 'Vendor',
                $bills->first()->contractor_id !== null => 'Contractor',
                $bills->first()->user_id !== null || $bills->first()->employee_id !== null => 'Staff',
                default => 'Other',
            },
            'bills' => $bills->count(),
            'owed' => $bills->sum('balance'),
            'held' => $bills->sum(fn (AccountBill $bill): float => (float) $bill->held_amount),
            'overdue' => $bills->filter(fn (AccountBill $bill) => $bill->due_date->lt(today()))->sum('due_now'),
            'ready' => round($bills->filter->canBePaid()->sum('payable_now'), 2),
            'pay' => $bills->filter->canBePaid()->sortBy('due_date')->first()?->id,
            'oldest' => $bills->min('due_date'),
        ])->sortByDesc('owed')->values();

        $advances = AccountBill::query()->where('kind', AccountBill::ADVANCE)->where('status', 'Open')->where('paid_amount', '>', 0)
            ->get()->unique('contractor_id')
            ->map(fn (AccountBill $bill): array => ['name' => $bill->payee_name, 'left' => $this->accounts->advanceLeft($bill->contractor_id)])
            ->filter(fn (array $row): bool => $row['left'] > 0)->values();

        return view('accounts.balances', compact('payees', 'advances') + ['next' => AccountSetting::nextPaymentDate()]);
    }

    public function show(AccountBill $bill): View
    {
        $bill->load(['project', 'fromProject', 'vendor', 'creator', 'checker', 'approver', 'files', 'lines.payment.account', 'lines.payment.files',
            'receipts.project', 'receipts.photos', 'receipts.items.unit', 'receipts.charges', 'charges', 'parts', 'job', 'labourRegister', 'labourDays.labour', 'releases.release.creator']);

        return view('accounts.bills.show', [
            'bill' => $bill,
            'advanceLeft' => $bill->contractor_id && $bill->kind === AccountBill::CONTRACTOR ? $this->accounts->advanceLeft($bill->contractor_id) : 0,
        ]);
    }

    public function create(Request $request): View
    {
        $kind = in_array($request->input('kind'), AccountBill::TYPED_KINDS, true) ? $request->input('kind') : AccountBill::SITE;

        return $this->form(new AccountBill(['kind' => $kind, 'category' => $kind === AccountBill::MONTHLY ? $request->input('type') : null, 'bill_date' => today(), 'due_date' => today()]));
    }

    public function store(Request $request): RedirectResponse
    {
        // A site expense is often paid on the spot, so its payment is entered with it.
        $paid = $request->input('kind') === AccountBill::SITE && $request->input('payment') === 'paid';
        $payment = $paid ? $this->paidAlready($request) : null;

        $bill = DB::transaction(function () use ($request, $payment): AccountBill {
            $bill = new AccountBill(['created_by' => $request->user()->id, 'checked_by' => $request->user()->id, 'checked_at' => now()]);
            $this->accounts->saveBill($bill, $this->validated($request, $bill));
            AccountFile::keep($bill, $request->file('files', []));

            if ($payment) {
                AccountFile::keep($this->accounts->payNoted([$bill->id => $bill->amount], $payment, $request->user()), $request->file('proof', []));
            }

            return $bill;
        });

        return redirect()->route('accounts.bills.show', $bill)->with('success', $paid ? "{$bill->number} is saved as paid." : "{$bill->number} is saved.".($bill->approval === 'Waiting' ? ' It is waiting for the CEO’s approval.' : ''));
    }

    public function edit(AccountBill $bill): View
    {
        $this->authorizeChange($bill);

        return $this->isCorrected($bill) ? view('accounts.bills.correct', ['bill' => $bill->load('parts')]) : $this->form($bill);
    }

    public function update(Request $request, AccountBill $bill, TestingEntriesService $testing): RedirectResponse
    {
        if ($this->isCorrected($bill)) {
            $this->authorizeChange($bill);
            $testing->correctBill($bill, $request->validate([
                'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
                'bill_date' => ['required', 'date', 'before_or_equal:today'],
                'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
                'bill_number' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:2000'],
            ]));

            return redirect()->route('accounts.bills.show', $bill)->with('success', "{$bill->number} is saved.");
        }

        DB::transaction(function () use ($request, $bill): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            $this->authorizeChange($bill);
            $this->accounts->saveBill($bill, $this->validated($request, $bill));
            AccountFile::keep($bill, $request->file('files', []));
        });

        return redirect()->route('accounts.bills.show', $bill)->with('success', "{$bill->number} is saved.");
    }

    /** In testing mode only. */
    public function destroy(Request $request, AccountBill $bill, TestingEntriesService $testing): RedirectResponse
    {
        $count = $testing->deleteBill($bill, $request->user());
        $message = $count > 1 ? "{$bill->number} and ".($count - 1).' more '.($count === 2 ? 'bill' : 'bills').' made with it are deleted.' : "{$bill->number} is deleted.";

        // A page about the bill itself is gone, and Monthly Expenses opens at its type again.
        $to = match (true) {
            $bill->kind === AccountBill::MONTHLY => redirect()->route('accounts.monthly.index', ['month' => $bill->bill_date->format('Y-m'), 'topic' => $bill->category]),
            str_contains(url()->previous(), "/bills/{$bill->id}") => redirect()->route('accounts.bills.index'),
            default => back(),
        };

        return $to->with('success', $message);
    }

    /** A bill the ERP worked out keeps who it is for. In testing mode its amount and dates can be corrected. */
    private function isCorrected(AccountBill $bill): bool
    {
        return TestingMode::on() && $bill->labour_register_id === null && ($bill->employee_id !== null || $bill->isWorkedOut());
    }

    private function paidAlready(Request $request): array
    {
        return $request->validate([
            'call_note' => ['nullable', Rule::requiredIf((float) $request->input('amount') > AccountSetting::approvalLimit()), 'string', 'max:500'],
            'proof' => ['nullable', 'array', 'max:5'], 'proof.*' => AccountFile::RULES,
        ] + PaymentController::rules($request), [
            'call_note.required' => 'Above '.rupees(AccountSetting::approvalLimit()).' the CEO has to approve it. Write who approved it by phone, or save it as not paid yet.',
            'proof.*.mimes' => 'Only photos and PDFs can be added.', 'proof.*.max' => 'Each photo or PDF may be up to 10 MB.',
        ] + PaymentController::messages());
    }

    /** The latest day the payee waits for the money, also for bills that come from a delivery. */
    public function payBy(Request $request, AccountBill $bill): RedirectResponse
    {
        $date = $request->validate(
            ['pay_by' => ['nullable', 'date', 'after_or_equal:'.$bill->bill_date->format('Y-m-d')]],
            ['pay_by.after_or_equal' => 'The "Pay by" date cannot be before the bill date.']
        )['pay_by'] ?? null;
        abort_unless(in_array($bill->status, ['Open', 'To check'], true) && $bill->balance > 0, 422, 'This bill is not waiting to be paid.');
        $this->accounts->payBy($bill, $date);

        return back()->with('success', "{$bill->number} is to be paid by {$bill->due_date->format('d M Y')}.");
    }

    public function addFiles(Request $request, AccountBill $bill): RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => AccountFile::RULES], self::fileMessages());
        AccountFile::keep($bill, $request->file('files'));

        return back()->with('success', 'Photo added.');
    }

    public function cancel(Request $request, AccountBill $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write why it is cancelled.'])['reason'];

        DB::transaction(function () use ($bill, $reason): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            abort_if($bill->status === 'Cancelled', 422, 'This is already cancelled.');

            if ($bill->comesFromReceipt()) {
                throw ValidationException::withMessages(['reason' => 'This comes from a delivery. Correct the amounts on the Material Receipt instead.']);
            }

            $this->accounts->cancelBill($bill, $reason);
        });

        return back()->with('success', "{$bill->number} is cancelled.");
    }

    /* ------------------------------------------------------------ Expenses entered by engineers */

    public function check(Request $request, AccountBill $bill): RedirectResponse
    {
        DB::transaction(function () use ($request, $bill): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            abort_unless($bill->status === 'To check', 422, 'This expense is not waiting to be checked.');
            $this->accounts->saveBill($bill, ['status' => 'Open', 'checked_by' => $request->user()->id, 'checked_at' => now(), 'reason' => null]);
        });

        return back()->with('success', "{$bill->number} is checked.".($bill->refresh()->approval === 'Waiting' ? ' It now waits for the CEO’s approval.' : ' It can be paid now.'));
    }

    public function sendBack(Request $request, AccountBill $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write what should be corrected.'])['reason'];

        DB::transaction(function () use ($bill, $reason): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            abort_unless($bill->status === 'To check', 422, 'This expense is not waiting to be checked.');
            $bill->update(['status' => 'Sent back', 'reason' => $reason]);
        });

        return back()->with('success', "{$bill->number} is sent back to {$bill->payee_name}.");
    }

    /* ------------------------------------------------------------ Shared */

    private function filtered(Request $request, string $tab): Builder
    {
        return AccountBill::query()
            ->when($tab === 'pay', fn (Builder $query) => $query->due())
            ->when($tab === 'held', fn (Builder $query) => $query->unpaid()->where('held_amount', '>', 0))
            ->when($tab === 'overdue', fn (Builder $query) => $query->due()->where('due_date', '<', today()))
            ->when($tab === 'soon', fn (Builder $query) => $query->due()->whereBetween('due_date', [today(), today()->addDays(AccountBill::SOON)]))
            ->when($tab === 'waiting', fn (Builder $query) => $query->forCeo())
            ->when($tab === 'check', fn (Builder $query) => $query->whereIn('status', ['To check', 'Sent back']))
            ->when($tab === 'paid', fn (Builder $query) => $query->where('status', 'Open')->whereColumn('paid_amount', '>=', 'amount'))
            ->when($tab === 'cancelled', fn (Builder $query) => $query->where('status', 'Cancelled'))
            ->when($request->input('kind'), fn (Builder $query, $kind) => $query->where('kind', $kind))
            ->when($request->input('project_id'), fn (Builder $query, $id) => $id === 'none'
                ? $query->whereNull('project_id')
                : $query->where(fn (Builder $any) => $any->where('project_id', $id)->orWhere('from_project_id', $id)->orWhereHas('receipts', fn (Builder $receipt) => $receipt->where('project_id', $id))))
            ->when(trim((string) $request->input('search')), fn (Builder $query, $search) => $query->where(fn (Builder $any) => $any
                ->where('payee_name', 'like', "%{$search}%")
                ->orWhere('bill_number', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->when(preg_match('/^bill-0*(\d+)$/i', $search, $match), fn (Builder $number) => $number->orWhere('id', $match[1]))))
            ->when($tab === 'paid', fn (Builder $query) => $query->orderByDesc(AccountPaymentLine::query()->selectRaw('max(account_payments.paid_on)')
                ->join('account_payments', 'account_payments.id', '=', 'account_payment_lines.account_payment_id')
                ->whereColumn('account_payment_lines.account_bill_id', 'account_bills.id')->where('account_payments.status', 'Paid')))
            ->when(in_array($tab, ['paid', 'cancelled', 'all'], true), fn (Builder $query) => $query->latest('bill_date')->latest('id'), fn (Builder $query) => $query->orderBy('due_date')->orderBy('id'));
    }

    private function authorizeChange(AccountBill $bill): void
    {
        abort_if($bill->status === 'Cancelled', 422, 'A cancelled bill cannot be changed.');
        abort_if($bill->comesFromReceipt(), 422, 'This comes from a delivery. Correct the amounts on the Material Receipt.');
        abort_if($bill->odoo_entry_id !== null, 422, 'This comes from Odoo History. Undo it there and move it again if something is wrong.');
        abort_if($bill->isWorkedOut() && ! $this->isCorrected($bill), 422, 'The ERP worked out this bill. Cancel it and make it again if something is wrong.');
    }

    private function form(AccountBill $bill): View
    {
        return view('accounts.bills.form', [
            'bill' => $bill,
            'projects' => $this->projects(),
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(),
            'methods' => AccountPayment::METHODS,
            'types' => ExpenseType::query()->orderBy('id')->pluck('name')->reject(fn (string $name): bool => $name === SalaryService::type() && $bill->category !== $name),
            // What belongs to Monthly Expenses is not offered for another kind of bill.
            'categories' => collect(config('accounts.categories'))->reject(fn (string $name): bool => ExpenseType::like($name) !== null),
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('vendor_name')->get(['id', 'vendor_name', 'credit_days']),
            'contractors' => Contractor::query()->orderBy('contractor_name')->get(['id', 'contractor_name', 'hold_percent']),
            'users' => User::query()->where('account_status', 'Active')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function projects()
    {
        return Project::query()->orderBy('project_name')->get(['id', 'project_name']);
    }

    private function validated(Request $request, AccountBill $bill): array
    {
        $kind = $request->input('kind');
        $data = $request->validate([
            'kind' => ['required', Rule::in(AccountBill::TYPED_KINDS)],
            'vendor_id' => ['nullable', Rule::requiredIf($kind === AccountBill::VENDOR), 'exists:vendors,id'],
            'contractor_id' => ['nullable', Rule::requiredIf(in_array($kind, [AccountBill::CONTRACTOR, AccountBill::ADVANCE], true)), 'exists:contractors,id'],
            'user_id' => ['nullable', Rule::requiredIf($kind === AccountBill::EXPENSE), 'exists:users,id'],
            'payee_name' => ['nullable', Rule::requiredIf(in_array($kind, [AccountBill::MONTHLY, AccountBill::OTHER], true)), 'string', 'max:255'],
            'expense_type' => ['nullable', Rule::requiredIf($kind === AccountBill::MONTHLY), 'string', 'max:100'],
            'new_type' => ['nullable', Rule::requiredIf($kind === AccountBill::MONTHLY && $request->input('expense_type') === 'new'), 'string', 'max:60'],
            'site_type' => ['nullable', Rule::requiredIf($kind === AccountBill::SITE), Rule::in([...AccountBill::SITE_TYPES, 'other'])],
            'site_other' => ['nullable', Rule::requiredIf($kind === AccountBill::SITE && $request->input('site_type') === 'other'), 'string', 'max:100'],
            'from_site' => ['nullable', Rule::requiredIf($kind === AccountBill::SITE && in_array($request->input('site_type'), AccountBill::MOVES, true)), Rule::when($request->input('from_site') !== 'office', ['exists:projects,id', 'different:project_id'])],
            'project_id' => ['nullable', Rule::requiredIf($kind === AccountBill::SITE), 'exists:projects,id'],
            'category' => ['nullable', Rule::requiredIf(in_array($kind, [AccountBill::OTHER, AccountBill::EXPENSE], true)), 'string', 'max:100'],
            'bill_number' => ['nullable', Rule::requiredIf($kind === AccountBill::VENDOR), 'string', 'max:100'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'hold_percent' => ['nullable', 'numeric', 'between:0,100'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AccountFile::RULES,
        ], [
            'vendor_id.required' => 'Choose the vendor.', 'contractor_id.required' => 'Choose the contractor.',
            'user_id.required' => 'Choose who spent the money.', 'payee_name.required' => 'Write who is to be paid.', 'category.required' => 'Write what it is for, such as Machinery hire.',
            'site_type.required' => 'Choose what it was for.', 'site_other.required' => 'Write what it was for.', 'project_id.required' => 'Choose the site.',
            'from_site.required' => 'Choose the site it came from.', 'from_site.different' => 'Choose two different sites.',
            'expense_type.required' => 'Choose the bill type.', 'new_type.required' => 'Write the name of the new bill type.',
            'bill_number.required' => 'Write the number on the vendor’s bill.',
        ] + self::fileMessages());
        $data = $this->withType($data, $kind, $bill);

        // Only the payee that fits the kind counts.
        $payee = ['vendor_id' => null, 'contractor_id' => null, 'user_id' => null, 'payee_name' => null];
        [$field, $name] = match ($kind) {
            AccountBill::VENDOR => ['vendor_id', Vendor::find($data['vendor_id'])->vendor_name],
            AccountBill::EXPENSE => ['user_id', User::find($data['user_id'])->name],
            AccountBill::MONTHLY, AccountBill::OTHER => ['payee_name', $data['payee_name']],
            // The name of an auto driver or cleaner is often not known.
            AccountBill::SITE => ['payee_name', filled($data['payee_name'] ?? null) ? $data['payee_name'] : $data['category']],
            default => ['contractor_id', Contractor::find($data['contractor_id'])->contractor_name],
        };
        $payee[$field] = $data[$field] ?? null;
        $payee['payee_name'] = $name;
        $data = $payee + $data;
        $data['hold_percent'] = $kind === AccountBill::CONTRACTOR ? (float) ($data['hold_percent'] ?? 0) : 0;
        $data['bill_number'] = filled($data['bill_number'] ?? null) ? trim($data['bill_number']) : null;
        $data['due_date'] ??= AccountsService::usualDueDate(now()->parse($data['bill_date']), $kind === AccountBill::VENDOR ? Vendor::find($data['vendor_id']) : null);

        $moved = (new AccountBill($payee))->payee_key !== $bill->payee_key;
        if (! TestingMode::on() && $bill->exists && (float) $bill->paid_amount > 0 && ($moved || $kind !== $bill->kind)) {
            throw ValidationException::withMessages(['kind' => "{$bill->number} already has a payment, so who is paid cannot change. Cancel the payment first."]);
        }

        // A bill for contract work is made on the contract, which knows how much may still be billed.
        if ($kind === AccountBill::CONTRACTOR && (! $bill->exists || $moved || (float) $data['amount'] > (float) $bill->amount || (int) ($data['project_id'] ?? 0) !== (int) $bill->project_id)) {
            $contract = ContractorJob::query()->where('contractor_id', $data['contractor_id'])->where('status', 'Open')
                ->when($data['project_id'] ?? null, fn (Builder $query, $id) => $query->where('project_id', $id))->first();
            if ($contract) {
                throw ValidationException::withMessages(['contractor_id' => "This contractor has the contract {$contract->number}, {$contract->name}. Make the bill there, so that it stays within the agreed amount."]);
            }
        }

        if ($kind === AccountBill::VENDOR) {
            $same = $this->accounts->vendorBill(new AccountBill($payee), $data['bill_number']);
            if ($same && ! $same->is($bill)) {
                throw ValidationException::withMessages(['bill_number' => "This vendor's bill {$data['bill_number']} is already entered as {$same->number}."]);
            }
        }

        return $data;
    }

    /** The type of a monthly bill, added to the list when it is new, is kept as what the bill is for. */
    private function withType(array $data, string $kind, AccountBill $bill): array
    {
        $type = $data['expense_type'] ?? null;
        $new = Str::squish($data['new_type'] ?? '');
        $site = ['type' => $data['site_type'] ?? null, 'other' => Str::squish($data['site_other'] ?? ''), 'from' => $data['from_site'] ?? null];
        unset($data['files'], $data['expense_type'], $data['new_type'], $data['site_type'], $data['site_other'], $data['from_site']);
        $data['from_project_id'] = null;

        if ($kind === AccountBill::SITE) {
            $data['category'] = $site['type'] === 'other' ? Str::ucfirst($site['other']) : $site['type'];
            if ($monthly = ExpenseType::like($data['category'])) {
                throw ValidationException::withMessages(['site_other' => "\"{$monthly->name}\" is part of Monthly Expenses. Add it there."]);
            }
            $data['from_project_id'] = in_array($site['type'], AccountBill::MOVES, true) && $site['from'] !== 'office' ? $site['from'] : null;

            return $data;
        }

        if ($kind === AccountBill::OTHER && $monthly = ExpenseType::like($data['category'])) {
            throw ValidationException::withMessages(['category' => "\"{$monthly->name}\" is part of Monthly Expenses. Choose Monthly expense above."]);
        }
        if ($kind !== AccountBill::MONTHLY) {
            return $data;
        }
        if ($type !== 'new') {
            $name = ExpenseType::query()->where('name', $type)->value('name') ?? throw ValidationException::withMessages(['expense_type' => 'Choose the bill type from the list.']);

            // One that was entered by hand before can still be corrected.
            if ($name === SalaryService::type() && $bill->category !== $name) {
                throw ValidationException::withMessages(['expense_type' => SalaryService::BY_EMPLOYEE]);
            }

            return ['category' => $name] + $data;
        }

        return ['category' => ExpenseType::add($new, auth()->user())->name] + $data;
    }

    public static function fileMessages(): array
    {
        return ['files.required' => 'Choose a photo or PDF.', 'files.*.mimes' => 'Only photos and PDFs can be added.', 'files.*.max' => 'Each photo or PDF may be up to 10 MB.'];
    }
}
