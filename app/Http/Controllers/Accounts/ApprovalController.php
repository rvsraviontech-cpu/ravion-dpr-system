<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\AccountBill;
use App\Services\AccountsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Every payment apart from material bills, for the CEO to approve on the phone. */
class ApprovalController extends Controller
{
    public function __construct(private AccountsService $accounts) {}

    public function index(): View
    {
        $with = ['project', 'files', 'receipts.photos', 'receipts.project', 'receipts.items.unit', 'approver', 'creator'];

        return view('accounts.approvals', [
            'waiting' => AccountBill::query()->toApprove()->with($with)->orderByRaw('urgent_at is null')->orderBy('due_date')->get(),
            'vendors' => round((float) AccountBill::query()->toRelease()->get()->sum('to_release'), 2),
            'calls' => AccountBill::query()->where('status', 'Open')->where('approval', 'Approved')->where('approved_by_call', true)
                ->whereNull('call_confirmed_at')->with($with)->orderBy('approved_at')->get(),
        ]);
    }

    /** One or several payments at once, each in full or a lower amount. */
    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'only' => ['nullable', 'integer'],
            'bills' => ['required_without:only', 'array'],
            'bills.*' => ['integer'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0'],
            'left' => ['required', 'array'],
            'left.*' => ['numeric'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:500'],
        ], ['bills.required_without' => 'Tick the payments to approve.']);

        $ids = isset($data['only']) ? [$data['only']] : array_unique($data['bills']);

        $bills = DB::transaction(function () use ($ids, $data, $request) {
            $bills = AccountBill::query()->whereKey($ids)->where('kind', '!=', AccountBill::VENDOR)->orderBy('id')->get();
            abort_if($bills->count() !== count($ids), 404);

            // The amount on the screen goes along: if a bill changed meanwhile, the CEO has to see the new one.
            return $bills->each(fn (AccountBill $bill) => $this->accounts->approve($bill, $request->user(), note: $data['notes'][$bill->id] ?? null,
                amount: (float) ($data['amounts'][$bill->id] ?? 0), seen: (float) ($data['left'][$bill->id] ?? 0)));
        });
        $total = rupees($bills->sum(fn (AccountBill $bill): float => (float) $data['amounts'][$bill->id]));

        return back()->with('success', $bills->count() === 1
            ? "{$total} to {$bills->first()->payee_name} is approved."
            : "{$bills->count()} payments are approved, {$total} in all.");
    }

    public function reject(Request $request, AccountBill $bill): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write the reason, so the accountant knows what to do.'])['reason'];
        $this->accounts->reject($bill, $request->user(), $reason);

        return back()->with('success', ($bill->refresh()->approval === 'Approved' ? "The rest of {$bill->number} is not approved." : "{$bill->number} is rejected.").((float) $bill->paid_amount > 0 ? ' '.rupees($bill->paid_amount).' was already paid on it.' : ''));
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
        $this->accounts->approve($bill, $request->user(), byCall: true, note: $data['note'], amount: isset($data['amount']) ? (float) $data['amount'] : null);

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
        $rest = $bill->not_approved > 0;
        abort_unless($bill->status === 'Open' && ($bill->approval === 'Rejected' || $rest), 422, 'Only a rejected bill, or the rest of one, can be sent again.');
        abort_if($rest && $bill->approved_by_call && ! $bill->call_confirmed_at, 422, 'The CEO has to confirm the phone approval first.');
        $bill->update(['approval' => 'Waiting', 'approved_by' => null, 'approved_at' => null]);

        return back()->with('success', "{$bill->number} is sent to the CEO again.");
    }
}
