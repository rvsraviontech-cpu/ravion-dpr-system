<?php

namespace App\Services;

use App\Models\AccountBill;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedCharge;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The rules for money owed and paid. Every change to a bill's amount, approval or payments goes through here. */
class AccountsService
{
    /* ------------------------------------------------------------ Bills */

    /** Saves a bill and works out again whether the CEO has to approve it. */
    public function saveBill(AccountBill $bill, array $values): AccountBill
    {
        $bill->fill($values);

        if (round((float) $bill->amount, 2) < round((float) $bill->paid_amount, 2)) {
            $this->refuse('amount', $this->money($bill->paid_amount).' is already paid on '.($bill->exists ? $bill->number : 'this bill')
                .', so its amount cannot be lower. Cancel the payment first if it was wrong.');
        }

        // An approval covers the amount that was approved, never a higher one.
        $covered = $bill->approval === 'Approved' && (float) $bill->amount <= (float) $bill->approved_amount;
        $refused = $bill->approval === 'Rejected' && ! $bill->isDirty('amount');

        if ((float) $bill->amount <= config('accounts.approval_limit')) {
            $this->clearApproval($bill, 'Not needed');
        } elseif (! $covered && ! $refused) {
            $this->clearApproval($bill, 'Waiting');
        }

        $bill->save();

        return $bill;
    }

    private function clearApproval(AccountBill $bill, string $approval): void
    {
        $bill->fill(['approval' => $approval, 'approved_amount' => null, 'approved_by' => null, 'approved_at' => null,
            'approved_by_call' => false, 'call_confirmed_at' => null, 'approval_note' => null]);
    }

    public function approve(AccountBill $bill, User $user, bool $byCall = false, ?string $note = null): void
    {
        DB::transaction(function () use ($bill, $user, $byCall, $note): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);

            if ($bill->status !== 'Open' || ! in_array($bill->approval, ['Waiting', 'Rejected'], true) || ($byCall && $bill->approval !== 'Waiting')) {
                $this->refuse('approval', "{$bill->number} is not waiting for approval.");
            }

            $bill->update(['approval' => 'Approved', 'approved_amount' => $bill->amount, 'approved_by' => $user->id,
                'approved_at' => now(), 'approved_by_call' => $byCall, 'call_confirmed_at' => null, 'approval_note' => $note]);
        });
    }

    public function reject(AccountBill $bill, User $user, string $reason): void
    {
        DB::transaction(function () use ($bill, $user, $reason): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            $byCall = $bill->approval === 'Approved' && $bill->approved_by_call && ! $bill->call_confirmed_at;

            if ($bill->status !== 'Open' || ($bill->approval !== 'Waiting' && ! $byCall)) {
                $this->refuse('approval', "{$bill->number} is not waiting for approval.");
            }

            $this->clearApproval($bill, 'Rejected');
            $bill->fill(['approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $reason])->save();
        });
    }

    /** Puts a bill out of use. One with a payment on it has to have the payment cancelled first. */
    public function cancelBill(AccountBill $bill, string $reason): void
    {
        if ((float) $bill->paid_amount > 0) {
            $this->refuse('reason', "{$bill->number} has a payment of {$this->money($bill->paid_amount)} on it. Cancel the payment first.");
        }

        $bill->update(['status' => 'Cancelled', 'reason' => $reason]);
    }

    /* ------------------------------------------------------------ Bills from deliveries */

    /**
     * Puts a receipt's saved bill into Accounts. The same bill number from the same vendor on another
     * receipt is the same bill, so the amounts add up to one bill to pay.
     */
    public function syncReceipt(MaterialReceived $receipt): void
    {
        $old = $receipt->account_bill_id ? AccountBill::lockForUpdate()->find($receipt->account_bill_id) : null;
        $bill = $this->vendorBill($receipt, (string) $receipt->bill_number);

        if ($bill && ! $bill->receipts()->exists()) {
            $this->refuse('bill_number', "Bill {$receipt->bill_number} from this vendor is already entered in Accounts as {$bill->number}. Cancel that one first if it is the same bill.");
        }

        // A corrected bill number stays the same bill when no other delivery shares it.
        if (! $bill && $old && $old->status === 'Open' && $old->receipts()->whereKeyNot($receipt->id)->doesntExist()) {
            $bill = $old;
        }

        if (! $bill) {
            $bill = $this->saveBill(new AccountBill, ['kind' => AccountBill::VENDOR, 'created_by' => auth()->id()] + $this->fromReceipts(collect([$receipt])));
        }

        $receipt->update(['account_bill_id' => $bill->id]);
        $this->recount($bill);

        if ($old && ! $old->is($bill)) {
            $this->recount($old);
        }

        $this->syncCharges($receipt);
    }

    /** The vendor's open bill with this number. */
    public function vendorBill(MaterialReceived|AccountBill $like, string $number): ?AccountBill
    {
        $name = $like instanceof AccountBill ? $like->payee_name : $like->vendor_name;

        if (! $like->vendor_id && ! $name) {
            return null;
        }

        return AccountBill::query()
            ->where('kind', AccountBill::VENDOR)
            ->where('status', '!=', 'Cancelled')
            ->where('bill_number', trim($number))
            ->when($like->vendor_id, fn ($query, $id) => $query->where('vendor_id', $id),
                fn ($query) => $query->whereNull('vendor_id')->where('payee_name', $name))
            ->lockForUpdate()
            ->first();
    }

    private function recount(AccountBill $bill): void
    {
        $receipts = MaterialReceived::acrossProjects()->with('vendor')->where('account_bill_id', $bill->id)->orderBy('id')->get();

        if ($receipts->isEmpty()) {
            $this->cancelBill($bill, 'The bill number was changed on the receipt.');

            return;
        }

        $this->saveBill($bill, $this->fromReceipts($receipts));
    }

    /** @param Collection<int, MaterialReceived> $receipts */
    private function fromReceipts(Collection $receipts): array
    {
        $first = $receipts->first();
        $projects = $receipts->pluck('project_id')->unique();
        $date = $receipts->pluck('bill_date')->filter()->min() ?? $receipts->pluck('received_date')->filter()->min() ?? today();

        return [
            'vendor_id' => $first->vendor_id,
            'payee_name' => $first->vendor?->vendor_name ?? $first->vendor_name ?? 'Vendor not named',
            'project_id' => $projects->count() === 1 ? $projects->first() : null,
            'category' => 'Materials',
            'bill_number' => $first->bill_number,
            'bill_date' => $date,
            'due_date' => $date->copy()->addDays(max(0, (int) $first->vendor?->credit_days)),
            'amount' => round($receipts->sum(fn (MaterialReceived $receipt): float => (float) $receipt->grand_total), 2),
        ];
    }

    /** Auto, hamali and the like that are not on the vendor's bill are owed on their own. */
    private function syncCharges(MaterialReceived $receipt): void
    {
        foreach ($receipt->charges()->where('paid_separately', true)->get() as $charge) {
            $byEngineer = $charge->paid_by === MaterialReceivedCharge::BY_ENGINEER;
            $bill = $charge->account_bill_id ? AccountBill::lockForUpdate()->find($charge->account_bill_id) : new AccountBill;
            $userId = $byEngineer ? $receipt->user_id : null;
            $payee = $byEngineer ? ($receipt->engineer?->name ?? 'Engineer') : ($charge->paid_to ?: $charge->name);

            if ((float) $bill->paid_amount > 0 && ($bill->user_id !== $userId || $bill->payee_name !== $payee)) {
                $this->refuse('separate', "{$charge->name} is already paid as {$bill->number}. Cancel that payment before changing who is paid.");
            }

            $date = $receipt->received_date ?? today();
            $this->saveBill($bill, [
                'kind' => $byEngineer ? AccountBill::EXPENSE : AccountBill::OTHER,
                'user_id' => $userId,
                'payee_name' => $payee,
                'project_id' => $receipt->project_id,
                'category' => $charge->name,
                'bill_date' => $date,
                'due_date' => $date->copy()->addDays(config('accounts.days_to_pay')),
                'description' => "{$charge->name} for delivery ".($receipt->receipt_number ?: '#'.$receipt->id),
                'amount' => $charge->amount,
            ] + ($bill->exists ? [] : ['created_by' => auth()->id()]));

            if ($charge->account_bill_id !== $bill->id) {
                $charge->update(['account_bill_id' => $bill->id]);
            }
        }
    }

    /** A charge taken off the receipt is no longer owed. */
    public function dropCharge(MaterialReceivedCharge $charge): void
    {
        $bill = $charge->account_bill_id ? AccountBill::lockForUpdate()->find($charge->account_bill_id) : null;

        if ($bill && $bill->status !== 'Cancelled') {
            if ((float) $bill->paid_amount > 0) {
                $this->refuse('separate', "{$charge->name} is already paid as {$bill->number}, so it cannot be taken off. Cancel that payment first.");
            }

            $this->cancelBill($bill, 'The charge was taken off the receipt.');
        }

        $charge->delete();
    }

    /* ------------------------------------------------------------ Payments */

    /**
     * Records one payment over one or more bills of the same payee.
     *
     * @param  array<int, float|string>  $amounts  bill id => amount
     */
    public function pay(array $amounts, array $values): AccountPayment
    {
        return DB::transaction(function () use ($amounts, $values): AccountPayment {
            $amounts = collect($amounts)->map(fn ($amount): float => round((float) $amount, 2))->filter(fn (float $amount): bool => $amount > 0);
            // Locked in one order, so two people paying at once cannot pay the same bill twice.
            $bills = AccountBill::query()->whereKey($amounts->keys())->orderBy('id')->lockForUpdate()->get();

            if ($bills->isEmpty() || $bills->count() !== $amounts->count()) {
                $this->refuse('amounts', 'Enter an amount for at least one bill.');
            }
            if ($bills->pluck('payee_key')->unique()->count() > 1) {
                $this->refuse('amounts', 'One payment can cover bills of one person or company only.');
            }

            foreach ($bills as $bill) {
                if (! $bill->canBePaid()) {
                    $this->refuse('amounts', "{$bill->number} cannot be paid: ".match (true) {
                        $bill->status === 'Open' && $bill->approval === 'Waiting' => 'it is waiting for the CEO’s approval.',
                        $bill->status === 'Open' && $bill->approval === 'Rejected' => 'the CEO rejected it.',
                        $bill->status === 'Open' => 'it is already paid in full.',
                        default => 'its status is '.$bill->status.'.',
                    });
                }
                if ($amounts[$bill->id] > $bill->balance) {
                    $this->refuse('amounts', "Only {$this->money($bill->balance)} is left to pay on {$bill->number}.");
                }
            }

            $total = round($amounts->sum(), 2);

            if ($values['method'] === AccountPayment::FROM_ADVANCE) {
                $contractorId = $bills->first()->contractor_id;
                if (! $contractorId || $bills->contains('kind', AccountBill::ADVANCE)) {
                    $this->refuse('method', 'An advance can be taken off a contractor’s bill only.');
                }
                $left = $this->advanceLeft($contractorId, lock: true);
                if ($total > $left) {
                    $this->refuse('amounts', "This contractor has {$this->money($left)} of advance left.");
                }
                $values = ['money_account_id' => null, 'reference' => null] + $values;
            } elseif ($values['reference'] ?? null) {
                $same = AccountPayment::query()->where('status', 'Paid')->where('reference', $values['reference'])->lockForUpdate()->first();
                if ($same) {
                    $this->refuse('reference', "This reference is already used on {$same->number}, {$this->money($same->amount)} to {$same->payee_name}. Check that it is not entered twice.");
                }
            }

            $payment = AccountPayment::create($values + ['payee_name' => $bills->first()->payee_name, 'amount' => $total, 'created_by' => auth()->id()]);

            foreach ($bills as $bill) {
                $payment->lines()->create(['account_bill_id' => $bill->id, 'amount' => $amounts[$bill->id]]);
                $bill->update(['paid_amount' => round((float) $bill->paid_amount + $amounts[$bill->id], 2)]);
            }

            return $payment;
        });
    }

    public function cancelPayment(AccountPayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $payment = AccountPayment::lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== 'Paid') {
                $this->refuse('reason', "{$payment->number} is already cancelled.");
            }

            $lines = $payment->lines()->get();
            foreach (AccountBill::query()->whereKey($lines->pluck('account_bill_id'))->orderBy('id')->lockForUpdate()->get() as $bill) {
                $amount = (float) $lines->firstWhere('account_bill_id', $bill->id)->amount;

                if ($bill->kind === AccountBill::ADVANCE && $this->advanceLeft($bill->contractor_id, lock: true) < $amount) {
                    $this->refuse('reason', "Part of this advance was already taken off {$bill->payee_name}’s bills. Cancel that first.");
                }

                $bill->update(['paid_amount' => round((float) $bill->paid_amount - $amount, 2)]);
            }

            $payment->update(['status' => 'Cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    /** Advance paid to a contractor and not yet taken off a bill. */
    public function advanceLeft(int $contractorId, bool $lock = false): float
    {
        $paid = AccountBill::query()->where('contractor_id', $contractorId)->where('kind', AccountBill::ADVANCE)
            ->where('status', 'Open')->when($lock, fn ($query) => $query->lockForUpdate())->get(['id', 'paid_amount'])->sum('paid_amount');

        $used = AccountPaymentLine::query()
            ->whereHas('payment', fn ($query) => $query->where('status', 'Paid')->where('method', AccountPayment::FROM_ADVANCE))
            ->whereHas('bill', fn ($query) => $query->where('contractor_id', $contractorId))
            ->sum('amount');

        return round((float) $paid - (float) $used, 2);
    }

    private function money(mixed $amount): string
    {
        return rupees($amount);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
