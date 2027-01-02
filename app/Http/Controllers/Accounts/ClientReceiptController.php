<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\ClientPaymentContract;
use App\Models\ClientPaymentReceipt;
use App\Models\MoneyAccount;
use App\Services\ClientCollectionService;
use App\Services\TestingEntriesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Money received from a client. */
class ClientReceiptController extends Controller
{
    public function __construct(private ClientCollectionService $collections) {}

    public function create(Request $request, int $project): View
    {
        $contract = $this->contract($project)->load(['project', 'milestones', 'receipts']);

        return view('accounts.collections.receive', [
            'contract' => $contract,
            // What is due comes first, the oldest first; the other stages follow in their order.
            'stages' => $this->collections->stages($contract)->where('left', '>', 0)
                ->sortBy(fn (array $row): array => [$row['stage']->id === $request->integer('stage') ? 0 : 1, $row['due'] > 0 ? 0 : 1, $row['due'] > 0 ? $row['stage']->due_date?->format('Y-m-d') : '', $row['stage']->sort_order])->values(),
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, int $project): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'amounts' => ['nullable', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(AccountPayment::METHODS)],
            'money_account_id' => ['required', Rule::exists('money_accounts', 'id')->where('is_active', true)],
            'reference' => ['nullable', Rule::requiredIf($request->input('method') !== 'Cash'), 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => AccountFile::RULES,
        ], [
            'money_account_id.required' => 'Choose the account the money came into.',
            'reference.required' => 'Write the UPI, bank or cheque number.',
            'received_on.before_or_equal' => 'The date cannot be after today.',
        ] + BillController::fileMessages());

        $receipt = DB::transaction(function () use ($request, $data, $project): ClientPaymentReceipt {
            $receipt = $this->collections->receive($this->contract($project), (float) $data['amount'], $data['amounts'] ?? [], [
                'received_on' => $data['received_on'], 'payment_method' => $data['method'], 'money_account_id' => $data['money_account_id'],
                'transaction_reference' => isset($data['reference']) ? trim($data['reference']) : null, 'remarks' => $data['note'] ?? null,
            ], $request->user());
            AccountFile::keep($receipt, $request->file('files', []));

            return $receipt;
        });

        return redirect()->route('accounts.collections.show', $project)
            ->with('success', rupees($data['amount'])." received is recorded as {$receipt->number}. The client sees it after the statement is published again in Client Control.");
    }

    public function addFiles(Request $request, ClientPaymentReceipt $receipt): RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:5'], 'files.*' => AccountFile::RULES], BillController::fileMessages());
        AccountFile::keep($receipt, $request->file('files'));

        return back()->with('success', 'Proof added.');
    }

    /** In testing mode only. */
    public function destroy(ClientPaymentReceipt $receipt, TestingEntriesService $testing): RedirectResponse
    {
        $testing->deleteClientReceipt($receipt);

        return back()->with('success', "{$receipt->number} is deleted.");
    }

    public function cancel(Request $request, ClientPaymentReceipt $receipt): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write why it is cancelled.'])['reason'];
        $this->collections->cancel($receipt, $request->user(), $reason);

        return back()->with('success', "{$receipt->number} is cancelled. Publish the client's statement again if it was already shown there.");
    }

    private function contract(int $project): ClientPaymentContract
    {
        return ClientPaymentContract::query()->where('project_id', $project)->firstOrFail();
    }
}
