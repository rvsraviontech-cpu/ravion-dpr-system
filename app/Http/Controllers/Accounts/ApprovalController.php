<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Services\AccountsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Payments above the limit, for the CEO to approve on the phone. */
class ApprovalController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function index(): View
    {
        $with = ['project', 'files', 'receipts.photos', 'receipts.project', 'receipts.items.unit', 'approver', 'creator'];

        return view('accounts.approvals', [
            'waiting' => AccountBill::query()->unpaid()->where('approval', 'Waiting')->where('kind', '!=', AccountBill::VENDOR)->with($with)->orderByRaw('urgent_at is null')->orderBy('due_date')->get(),
            'vendors' => round((float) AccountBill::query()->toRelease()->get()->sum('to_release'), 2),
            'calls' => AccountBill::query()->where('status', 'Open')->where('approval', 'Approved')->where('approved_by_call', true)
                ->whereNull('call_confirmed_at')->with($with)->orderBy('approved_at')->get(),
        ]);
    }

    public function approve(Request $request, AccountBill $bill): RedirectResponse
    {
        // The amount on the screen: if the bill changed meanwhile, the CEO has to see the new one.
        $seen = (float) $request->validate(['amount' => ['required', 'numeric']])['amount'];

        if (round($seen, 2) !== round((float) $bill->amount, 2)) {
            return back()->with('error', "{$bill->number} was changed to ".rupees($bill->amount).' after you opened this page. Please check it again.');
        }

        $this->accounts->approve($bill, $request->user());

        return back()->with('success', "{$bill->number}, ".rupees($bill->amount)." to {$bill->payee_name}, is approved.");
    }

    public function reject(Request $request, AccountBill $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write the reason, so the accountant knows what to do.'])['reason'];
        $this->accounts->reject($bill, $request->user(), $reason);

        return back()->with('success', "{$bill->number} is rejected.".((float) $bill->paid_amount > 0 ? ' '.rupees($bill->paid_amount).' was already paid on it.' : ''));
    }

    public function confirmCall(Request $request, AccountBill $bill): RedirectResponse
    {
        abort_unless($bill->approved_by_call && $bill->approval === 'Approved' && ! $bill->call_confirmed_at, 422, 'There is no phone approval to confirm.');
        $bill->update(['call_confirmed_at' => now(), 'approved_by' => $request->user()->id]);

        return back()->with('success', "Your phone approval of {$bill->number} is confirmed.");
    }

    /* ------------------------------------------------------------ The accountant's side */

    public function byCall(Request $request, AccountBill $bill): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500'], 'amount' => ['nullable', 'numeric', 'gt:0']], ['note.required' => 'Write who approved it and when.']);
        $bill->kind === AccountBill::VENDOR && isset($data['amount'])
            ? $this->accounts->release([$bill->id => $data['amount']], $request->user(), $data['note'], byCall: true)
            : $this->accounts->approve($bill, $request->user(), byCall: true, note: $data['note']);

        return back()->with('success', "{$bill->number} can be paid now. The CEO will be asked to confirm the phone approval.");
    }

    public function urgent(Request $request, AccountBill $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write why it is urgent.'])['reason'];
        $this->accounts->askUrgently($bill, $request->user(), $reason);

        return back()->with('success', 'The CEO is told that this is urgent.');
    }

    public function askAgain(AccountBill $bill): RedirectResponse
    {
        abort_unless($bill->status === 'Open' && $bill->approval === 'Rejected', 422, 'Only a rejected bill can be sent again.');
        $bill->update(['approval' => 'Waiting', 'approved_by' => null, 'approved_at' => null]);

        return back()->with('success', "{$bill->number} is sent to the CEO again.");
    }
}
