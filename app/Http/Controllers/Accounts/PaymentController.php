<?php

namespace App\Http\Controllers\Accounts;

use App\Exports\AccountsExport;
use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\MoneyAccount;
use App\Services\AccountsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class PaymentController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function index(Request $request): View
    {
        $query = $this->filtered($request);

        return view('accounts.payments.index', [
            'total' => (float) (clone $query)->where('status', 'Paid')->where('method', '!=', AccountPayment::FROM_ADVANCE)->sum('amount'),
            'payments' => $query->with(['account', 'lines.bill', 'files'])->latest('paid_on')->latest('id')->paginate(25)->withQueryString(),
            'accounts' => MoneyAccount::query()->orderBy('name')->get(),
        ]);
    }

    public function export(Request $request)
    {
        return Excel::download(
            AccountsExport::payments($this->filtered($request)->with(['account', 'creator', 'lines.bill.project', 'lines.bill.receipts'])->orderBy('paid_on')->orderBy('id')->get()),
            'payments-'.today()->format('Y-m-d').'.xlsx'
        );
    }

    /** One bill, with the payee's other bills below it so that they can be paid together. */
    public function create(Request $request): View|RedirectResponse
    {
        $bill = AccountBill::findOrFail($request->integer('bill'));

        // A vendor who is already paid: the CEO's approval by phone is noted with the payment.
        $already = $request->boolean('paid') && $bill->to_release > 0;

        if (! $bill->canBePaid() && ! $already) {
            return redirect()->route('accounts.bills.show', $bill)->with('error', "{$bill->number} cannot be paid now: {$bill->state}.");
        }

        $others = AccountBill::query()->payable()->whereKeyNot($bill->id)
            ->where('vendor_id', $bill->vendor_id)->where('contractor_id', $bill->contractor_id)->where('user_id', $bill->user_id)
            ->with(['project', 'receipts'])->orderBy('due_date')->get()
            ->filter(fn (AccountBill $other): bool => $other->payee_key === $bill->payee_key);

        return view('accounts.payments.create', [
            'bill' => $bill,
            'bills' => $already ? collect([$bill]) : $others->prepend($bill)->values(),
            'already' => $already,
            'all' => $request->boolean('all'),
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(),
            'advanceLeft' => $bill->kind === AccountBill::CONTRACTOR ? $this->accounts->advanceLeft($bill->contractor_id) : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fromAdvance = $request->input('method') === AccountPayment::FROM_ADVANCE;
        $data = $request->validate([
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in([...AccountPayment::METHODS, AccountPayment::FROM_ADVANCE])],
            'money_account_id' => ['nullable', Rule::requiredIf(! $fromAdvance), Rule::exists('money_accounts', 'id')->where('is_active', true)],
            'reference' => ['nullable', Rule::requiredIf(! $fromAdvance && $request->input('method') !== 'Cash'), 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'call_note' => ['nullable', 'string', 'max:500'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => AccountFile::RULES,
        ], [
            'money_account_id.required' => 'Choose the account it was paid from.',
            'reference.required' => 'Write the UPI or bank reference number.',
            'paid_on.before_or_equal' => 'The payment date cannot be after today.',
        ] + BillController::fileMessages());

        $payment = DB::transaction(function () use ($request, $data): AccountPayment {
            // The CEO approved it by phone, and confirms that later.
            if (filled($data['call_note'] ?? null)) {
                foreach (AccountBill::query()->whereKey(array_keys(array_filter($data['amounts'])))->orderBy('id')->lockForUpdate()->get() as $bill) {
                    $short = round((float) $data['amounts'][$bill->id] - $bill->payable_now, 2);
                    if ($bill->kind === AccountBill::VENDOR && $short > 0 && $bill->to_release > 0) {
                        $this->accounts->release([$bill->id => $short], $request->user(), $data['call_note'], byCall: true);
                    }
                }
            }

            $payment = $this->accounts->pay($data['amounts'], [
                'paid_on' => $data['paid_on'], 'method' => $data['method'], 'money_account_id' => $data['money_account_id'] ?? null,
                'reference' => isset($data['reference']) ? trim($data['reference']) : null, 'note' => $data['note'] ?? null,
            ]);
            AccountFile::keep($payment, $request->file('files', []));

            return $payment;
        });

        return redirect()->route('accounts.payments.show', $payment)->with('success', rupees($payment->amount)." to {$payment->payee_name} is recorded.");
    }

    public function show(AccountPayment $payment): View
    {
        $payment->load(['account', 'creator', 'canceller', 'files', 'lines.bill.project', 'lines.bill.receipts', 'lines.bill.vendor', 'lines.bill.contractor', 'lines.bill.user']);

        return view('accounts.payments.show', compact('payment'));
    }

    public function addFiles(Request $request, AccountPayment $payment): RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:5'], 'files.*' => AccountFile::RULES], BillController::fileMessages());
        AccountFile::keep($payment, $request->file('files'));

        return back()->with('success', 'Payment proof added.');
    }

    public function cancel(Request $request, AccountPayment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write why it is cancelled.'])['reason'];
        $this->accounts->cancelPayment($payment, $reason);

        return back()->with('success', "{$payment->number} is cancelled. The bills are open again.");
    }

    private function filtered(Request $request): Builder
    {
        return AccountPayment::query()
            ->when($request->date('from'), fn (Builder $query, $date) => $query->whereDate('paid_on', '>=', $date))
            ->when($request->date('to'), fn (Builder $query, $date) => $query->whereDate('paid_on', '<=', $date))
            ->when($request->input('account'), fn (Builder $query, $id) => $query->where('money_account_id', $id))
            ->when($request->input('proof') === 'missing', fn (Builder $query) => $query->where('status', 'Paid')->whereIn('method', ['UPI', 'Bank transfer'])->doesntHave('files'))
            ->when(trim((string) $request->input('search')), fn (Builder $query, $search) => $query->where(fn (Builder $any) => $any
                ->where('payee_name', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('lines.bill', fn (Builder $bill) => $bill->where('bill_number', 'like', "%{$search}%"))
                ->when(preg_match('/^pay-0*(\d+)$/i', $search, $match), fn (Builder $number) => $number->orWhere('id', $match[1]))));
    }
}
