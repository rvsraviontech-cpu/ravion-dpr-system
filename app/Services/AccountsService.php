<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
use App\Models\AccountSetting;
use App\Models\Contractor;
use App\Models\ContractorLabourDay;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedCharge;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorRelease;
use App\Models\WeeklyLabourPaymentRegister;
use App\Notifications\UrgentPaymentNotification;
use App\Support\TestingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The rules for money owed and paid. Every change to a bill's amount, approval or payments goes through here. */
class AccountsService
{
    /* ------------------------------------------------------------ Bills */

    /**
     * Saves a bill and works out again whether the CEO has to approve it. Everything needs it, apart
     * from small amounts for materials, where the PMO has approved the requirement, and small site expenses.
     */
    public function saveBill(AccountBill $bill, array $values, bool $onDelivery = false): AccountBill
    {
        $before = (new AccountBill)->forceFill($bill->only(['kind', 'vendor_id', 'contractor_id', 'user_id', 'employee_id', 'labour_register_id', 'payee_name']));
        $bill->fill($values);

        if (! $bill->hold_released_at) {
            $bill->held_amount = $bill->kind === AccountBill::CONTRACTOR ? round((float) $bill->amount * (float) $bill->hold_percent / 100, 2) : 0;
        }

        if (TestingMode::on() && $bill->exists && (float) $bill->paid_amount > 0) {
            $this->fitPayments($bill, $before);
        }

        if (round((float) $bill->amount - (float) $bill->held_amount, 2) < round((float) $bill->paid_amount, 2)) {
            $this->refuse('amount', $this->money($bill->paid_amount).' is already paid on '.($bill->exists ? $bill->number : 'this bill')
                .', so the amount that can be paid cannot be lower. Cancel the payment first if it was wrong.');
        }

        // An approval covers the amount that was approved, never a higher one. Of a vendor's bill the
        // released part stays released and only the rest waits, unless another vendor is chosen.
        $sameVendor = $bill->kind === AccountBill::VENDOR && $bill->getOriginal('kind') === AccountBill::VENDOR
            && ($bill->getOriginal('vendor_id') === null || ! $bill->isDirty('vendor_id'));
        $samePayee = $bill->kind === $before->kind && $bill->payee_key === $before->payee_key;
        $covered = $bill->approval === 'Approved' && ($bill->kind === AccountBill::VENDOR ? $sameVendor
            : $samePayee && (! $bill->isDirty('amount') || (float) $bill->amount <= (float) $bill->approved_amount));
        if ($covered && $sameVendor && (float) $bill->approved_amount > (float) $bill->amount) {
            $bill->approved_amount = $bill->amount;
        }
        $refused = $bill->approval === 'Rejected' && ! $bill->isDirty('amount');

        if (($onDelivery || $bill->isFreeWhenSmall()) && (float) $bill->amount <= AccountSetting::approvalLimit()) {
            $this->clearApproval($bill, 'Not needed');
        } elseif (! $covered && ! $refused) {
            $this->clearApproval($bill, 'Waiting');
        }

        $bill->save();

        if (TestingMode::on()) {
            collect([$before->contractor_id, $bill->contractor_id])->unique()->each(fn (?int $id) => $this->fitAdvance($id));
        }

        return $bill;
    }

    /** The latest day to pay, as agreed with the payee. Without a date the usual days count again. */
    public function payBy(AccountBill $bill, ?string $date): void
    {
        if ($date === null && ! $bill->pay_by_chosen) {
            return;
        }

        $bill->update(['pay_by_chosen' => $date !== null, 'due_date' => $date ?? self::usualDueDate($bill->bill_date, $bill->vendor)]);
    }

    /** After the vendor's credit days; anything else after the usual days. */
    public static function usualDueDate(CarbonInterface $billDate, ?Vendor $vendor = null): CarbonInterface
    {
        return $billDate->copy()->addDays((int) $vendor?->credit_days > 0 ? (int) $vendor->credit_days : config('accounts.days_to_pay'));
    }

    private function clearApproval(AccountBill $bill, string $approval): void
    {
        $bill->fill(['approval' => $approval, 'approved_amount' => null, 'approved_by' => null, 'approved_at' => null,
            'approved_by_call' => false, 'call_confirmed_at' => null, 'approval_note' => null]);
    }

    /**
     * The CEO approves a payment, in full or a lower amount, and may write a remark for Accounts.
     *
     * @param  float|null  $seen  what was waiting on the screen, so that a changed bill is looked at again
     */
    public function approve(AccountBill $bill, User $user, bool $byCall = false, ?string $note = null, ?float $amount = null, ?float $seen = null): void
    {
        if ($bill->kind === AccountBill::VENDOR) {
            $this->release([$bill->id => $bill->approval === 'Rejected' ? $bill->balance : ($amount ?? $bill->to_release)], $user, $note, $byCall);

            return;
        }

        DB::transaction(function () use ($bill, $user, $byCall, $note, $amount, $seen): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);

            if ($bill->status !== 'Open' || ! in_array($bill->approval, ['Waiting', 'Rejected'], true) || ($byCall && $bill->approval !== 'Waiting')) {
                $this->refuse('approval', "{$bill->number} is not waiting for approval.");
            }

            $left = $bill->approval === 'Rejected' ? $bill->balance : $bill->to_release;
            $amount = round($amount ?? $left, 2);
            if ($amount <= 0 || $amount > $left || ($seen !== null && round($seen, 2) !== $left)) {
                $this->refuse('amounts', "{$bill->number} of {$bill->payee_name} has {$this->money($left)} waiting for approval. It changed after this page was opened, or the amount is not right. Please check it again.");
            }

            $bill->update(['approval' => 'Approved', 'approved_amount' => round(max((float) $bill->approved_amount, (float) $bill->paid_amount) + $amount, 2), 'approved_by' => $user->id,
                'approved_at' => now(), 'approved_by_call' => $byCall, 'call_confirmed_at' => null, 'approval_note' => $note,
                'urgent_at' => null, 'urgent_by' => null, 'urgent_reason' => null]);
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

            // Refusing the rest does not touch what was approved before.
            if ($bill->approval === 'Waiting' && (float) $bill->approved_amount > 0) {
                $bill->update(['approval' => 'Approved', 'approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $reason, 'urgent_at' => null, 'urgent_by' => null, 'urgent_reason' => null]);

                return;
            }

            $this->recordTakenBack($bill, $user, $reason);
            $this->clearApproval($bill, 'Rejected');
            $bill->fill(['approved_by' => $user->id, 'approved_at' => now(), 'approval_note' => $reason])->save();
        });
    }

    /* ------------------------------------------------------------ Money released for vendors */

    /**
     * The CEO releases money for vendor bills, in full or in part. Accounts can pay that much and no more.
     *
     * @param  array<int, float|string|null>  $amounts  bill id => amount
     * @param  array<int, float|string>|null  $seen  bill id => what was left to release on the screen
     */
    public function release(array $amounts, User $user, ?string $note = null, bool $byCall = false, ?array $seen = null): VendorRelease
    {
        return DB::transaction(function () use ($amounts, $user, $note, $byCall, $seen): VendorRelease {
            $amounts = collect($amounts)->map(fn ($amount): float => round((float) $amount, 2))->filter(fn (float $amount): bool => $amount > 0);
            $bills = AccountBill::query()->whereKey($amounts->keys())->orderBy('id')->lockForUpdate()->get();

            if ($bills->isEmpty() || $bills->count() !== $amounts->count()) {
                $this->refuse('amounts', 'Enter the amount to release.');
            }

            foreach ($bills as $bill) {
                // A rejected bill can still be approved by the CEO.
                $left = $bill->approval === 'Rejected' && ! $byCall && $bill->status === 'Open' ? $bill->balance : $bill->to_release;

                if ($bill->kind !== AccountBill::VENDOR || $left <= 0) {
                    $this->refuse('approval', "{$bill->number} is not waiting for the CEO.");
                }
                if ($amounts[$bill->id] > $left || ($seen !== null && round((float) ($seen[$bill->id] ?? 0), 2) !== $left)) {
                    $this->refuse('amounts', "{$bill->number} of {$bill->payee_name} has {$this->money($left)} left to release. It changed after this page was opened, or the amount is too high. Please check it again.");
                }

                $unconfirmed = $bill->approved_by_call && ! $bill->call_confirmed_at && $bill->approval === 'Approved';
                $bill->fill(['approval' => 'Approved', 'approved_amount' => round(max((float) $bill->approved_amount, (float) $bill->paid_amount) + $amounts[$bill->id], 2), 'approved_at' => now()]);

                // A phone approval that the CEO has not confirmed stays open for confirmation.
                if ($byCall || ! $unconfirmed) {
                    $bill->fill(['approved_by' => $user->id, 'approved_by_call' => $byCall, 'call_confirmed_at' => null, 'approval_note' => $note]);
                }
                if ($bill->to_release <= 0) {
                    $bill->fill(['urgent_at' => null, 'urgent_by' => null, 'urgent_reason' => null]);
                }
                $bill->save();
            }

            return $this->recordRelease($amounts->all(), $user, $note, $byCall);
        });
    }

    /** Released money that is not paid yet goes back to waiting. */
    public function takeBack(array $billIds, User $user): VendorRelease
    {
        return DB::transaction(function () use ($billIds, $user): VendorRelease {
            $bills = AccountBill::query()->whereKey($billIds)->where('kind', AccountBill::VENDOR)->where('approval', 'Approved')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (AccountBill $bill): bool => $bill->status === 'Open' && $bill->payable_now > 0);

            if ($bills->isEmpty()) {
                $this->refuse('bills', 'This money is already paid, so it cannot be taken back.');
            }

            $amounts = $bills->mapWithKeys(fn (AccountBill $bill): array => [$bill->id => -$bill->payable_now])->all();
            foreach ($bills as $bill) {
                (float) $bill->paid_amount > 0 ? $bill->update(['approved_amount' => $bill->paid_amount]) : tap($bill, fn () => $this->clearApproval($bill, 'Waiting'))->save();
            }

            return $this->recordRelease($amounts, $user, 'Taken back');
        });
    }

    private function recordTakenBack(AccountBill $bill, User $user, string $reason): void
    {
        if ($bill->kind === AccountBill::VENDOR && $bill->approval === 'Approved' && $bill->payable_now > 0) {
            $this->recordRelease([$bill->id => -$bill->payable_now], $user, $reason);
        }
    }

    private function recordRelease(array $amounts, User $user, ?string $note, bool $byCall = false): VendorRelease
    {
        $release = VendorRelease::create(['amount' => round(array_sum($amounts), 2), 'by_call' => $byCall, 'note' => $note, 'created_by' => $user->id]);
        $release->lines()->createMany(collect($amounts)->map(fn (float $amount, int $id): array => ['account_bill_id' => $id, 'amount' => $amount])->values()->all());

        return $release;
    }

    /** Accounts asks the CEO to look at one payment first. */
    public function askUrgently(AccountBill $bill, User $user, string $reason): void
    {
        if (! AccountBill::query()->forCeo()->whereKey($bill->id)->exists()) {
            $this->refuse('reason', "{$bill->number} is not waiting for the CEO.");
        }

        $bill->update(['urgent_at' => now(), 'urgent_by' => $user->id, 'urgent_reason' => $reason]);
        User::query()->where('account_status', 'Active')->whereKeyNot($user->id)
            ->whereHas('role.permissions', fn ($query) => $query->where('permissions.name', 'accounts.approve')->where('permissions.is_active', true))->get()
            ->each(fn (User $approver) => $approver->notify(new UrgentPaymentNotification("Urgent: {$this->money($bill->to_release)} to {$bill->payee_name}", $reason, $bill->id)));
    }

    /** Puts a bill out of use. One with a payment on it has to have the payment cancelled first. */
    public function cancelBill(AccountBill $bill, string $reason): void
    {
        if ($bill->odoo_entry_id) {
            $this->refuse('reason', "{$bill->number} comes from Odoo History. Undo it there.");
        }

        if ((float) $bill->paid_amount > 0) {
            $this->refuse('reason', "{$bill->number} has a payment of {$this->money($bill->paid_amount)} on it. Cancel the payment first.");
        }

        if ($bill->labour_register_id) {
            $this->cancelRegisterBills($bill, $reason);

            return;
        }

        $bill->update(['status' => 'Cancelled', 'reason' => $reason]);
        // The labour days on it can be billed again.
        ContractorLabourDay::query()->where('account_bill_id', $bill->id)->update(['active_key' => null]);
    }

    /* ------------------------------------------------------------ Contractors */

    /**
     * A bill worked out from attendance or from approved work, with its parts.
     *
     * @param  list<array<string, mixed>>  $parts
     */
    public function contractorBill(Contractor $contractor, int $projectId, array $parts, float $holdPercent, array $values): AccountBill
    {
        $parts = array_values(array_filter($parts, fn (array $part): bool => (float) $part['amount'] !== 0.0));
        $amount = round(array_sum(array_column($parts, 'amount')), 2);

        if ($amount <= 0) {
            $this->refuse('amount', 'The bill comes to '.$this->money($amount).', so there is nothing to pay.');
        }
        if ($number = $values['bill_number'] ?? null) {
            $same = AccountBill::query()->where('contractor_id', $contractor->id)->where('bill_number', $number)->where('status', '!=', 'Cancelled')->first();
            if ($same) {
                $this->refuse('bill_number', "{$contractor->contractor_name}'s bill {$number} is already entered as {$same->number}.");
            }
        }

        $bill = $this->saveBill(new AccountBill, $values + [
            'kind' => AccountBill::CONTRACTOR, 'contractor_id' => $contractor->id, 'payee_name' => $contractor->contractor_name, 'project_id' => $projectId,
            'due_date' => now()->parse($values['bill_date'])->addDays(config('accounts.days_to_pay')), 'amount' => $amount,
            'hold_percent' => $holdPercent,
            'created_by' => auth()->id(), 'checked_by' => auth()->id(), 'checked_at' => now(),
        ]);
        $bill->parts()->createMany($parts);

        return $bill;
    }

    /** The work is good, so the part held back can be paid. */
    public function releaseHeld(AccountBill $bill, User $user): void
    {
        DB::transaction(function () use ($bill, $user): void {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);

            if ($bill->status !== 'Open' || (float) $bill->held_amount <= 0) {
                $this->refuse('held', "Nothing is held back on {$bill->number}.");
            }

            $bill->update(['held_amount' => 0, 'hold_released_by' => $user->id, 'hold_released_at' => now(),
                'due_date' => $bill->due_date->lt(today()) ? today() : $bill->due_date]);
        });
    }

    /* ------------------------------------------------------------ Labour paid by the company */

    /** An approved week becomes one bill for each project. Nothing else pays it. */
    public function billLabourRegister(WeeklyLabourPaymentRegister $register, User $approver): void
    {
        $projects = [];

        foreach ($register->details()->where('is_active', true)->with('allocations')->get() as $detail) {
            $wages = (float) $detail->allocations->sum('total_wage');
            $left = (float) $detail->net_payable;

            // Additions and deductions are shared over the projects the person worked on.
            foreach ($detail->allocations->values() as $index => $allocation) {
                $share = match (true) {
                    $index === $detail->allocations->count() - 1 => $left,
                    $wages > 0 => round((float) $detail->net_payable * (float) $allocation->total_wage / $wages, 2),
                    default => 0.0,
                };
                $projects[$allocation->project_id] = ($projects[$allocation->project_id] ?? 0) + $share;
                $left = round($left - $share, 2);
            }
        }

        foreach ($projects as $projectId => $amount) {
            if (round($amount, 2) <= 0) {
                continue;
            }

            $bill = $this->saveBill(new AccountBill, [
                'kind' => AccountBill::WAGES, 'labour_register_id' => $register->id, 'project_id' => $projectId,
                'payee_name' => 'Labour wages '.$register->register_number, 'category' => 'Labour wages', 'amount' => round($amount, 2),
                'bill_date' => $register->week_end_date, 'due_date' => today()->max($register->week_end_date),
                'description' => 'Week '.$register->week_start_date->format('d M Y').' to '.$register->week_end_date->format('d M Y'),
                'created_by' => $approver->id, 'checked_by' => $approver->id, 'checked_at' => now(),
            ]);

            // The week is approved once: a CEO who approves the register has approved its bills.
            if ($bill->approval === 'Waiting' && $approver->hasPermission('accounts.approve')) {
                $this->approve($bill, $approver);
            }
        }
    }

    /** A week is approved as a whole, so it is taken back as a whole. It can then be corrected and sent again. */
    private function cancelRegisterBills(AccountBill $bill, string $reason): void
    {
        $bills = AccountBill::query()->where('labour_register_id', $bill->labour_register_id)->where('status', '!=', 'Cancelled')->orderBy('id')->lockForUpdate()->get();

        if ($paid = $bills->first(fn (AccountBill $one): bool => (float) $one->paid_amount > 0)) {
            $this->refuse('reason', "{$paid->number}, for the same week, has a payment of {$this->money($paid->paid_amount)} on it. Cancel the payment first.");
        }

        $bills->each(fn (AccountBill $one) => $one->update(['status' => 'Cancelled', 'reason' => $reason]));
        $register = WeeklyLabourPaymentRegister::query()->findOrFail($bill->labour_register_id);
        $register->update(['status' => 'rejected', 'rejected_by' => auth()->id(), 'rejected_at' => now(), 'rejection_reason' => $reason, 'approved_by' => null, 'approved_at' => null]);
        AuditHelper::log('Weekly Labour Payments', 'Rejected', WeeklyLabourPaymentRegister::class, $register->id, "{$register->register_number} was taken back from Accounts: {$reason}");
    }

    /** Keeps the register's own status in step with its bills. */
    public function followRegister(Collection $bills, ?AccountPayment $payment = null): void
    {
        foreach ($bills->pluck('labour_register_id')->filter()->unique() as $id) {
            $register = WeeklyLabourPaymentRegister::query()->findOrFail($id);
            $paid = AccountBill::query()->where('labour_register_id', $id)->unpaid()->doesntExist();

            $register->update($paid
                ? ['status' => 'paid', 'paid_by' => auth()->id(), 'paid_at' => now(), 'payment_date' => $payment?->paid_on,
                    'payment_method' => str_replace(' ', '_', strtolower((string) $payment?->method)), 'payment_reference' => $payment?->reference]
                : ['status' => 'approved', 'paid_by' => null, 'paid_at' => null, 'payment_date' => null, 'payment_method' => null, 'payment_reference' => null]);
        }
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
            if (TestingMode::on()) {
                $this->takeOffPayments($bill);
            }
            $this->cancelBill($bill, 'The bill number was changed on the receipt.');

            return;
        }

        $values = $this->fromReceipts($receipts);
        $this->saveBill($bill, $bill->pay_by_chosen ? collect($values)->except('due_date')->all() : $values);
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
            'due_date' => self::usualDueDate($date, $first->vendor),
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

            if (! TestingMode::on() && (float) $bill->paid_amount > 0 && ($bill->user_id !== $userId || $bill->payee_name !== $payee)) {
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
            ] + ($bill->exists ? [] : ['created_by' => auth()->id()]), onDelivery: true);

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
            if (TestingMode::on()) {
                $this->takeOffPayments($bill);
            }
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
                        $bill->status === 'Open' && $bill->to_release > 0 => 'the CEO has not released the rest yet.',
                        $bill->status === 'Open' && $bill->due_now > 0 => 'the CEO approved only part of it. Ask for the rest first.',
                        $bill->status === 'Open' && $bill->balance > 0 => 'the rest is held back until the work is approved.',
                        $bill->status === 'Open' => 'it is already paid in full.',
                        default => 'its status is '.$bill->status.'.',
                    });
                }
                if ($amounts[$bill->id] > $bill->payable_now) {
                    $this->refuse('amounts', "Only {$this->money($bill->payable_now)} can be paid on {$bill->number} now.".((float) $bill->held_amount > 0 ? " {$this->money($bill->held_amount)} is held back." : '').($bill->to_release > 0 ? " {$this->money($bill->to_release)} still waits for the CEO." : ''));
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

            $this->followRegister($bills, $payment);

            return $payment;
        });
    }

    /**
     * Records a payment that was already made. What the CEO approved by phone, and confirms later, is noted with it.
     *
     * @param  array<int, float|string>  $amounts  bill id => amount
     */
    public function payNoted(array $amounts, array $data, User $user): AccountPayment
    {
        return DB::transaction(function () use ($amounts, $data, $user): AccountPayment {
            if (filled($data['call_note'] ?? null)) {
                foreach (AccountBill::query()->whereKey(array_keys(array_filter($amounts)))->orderBy('id')->lockForUpdate()->get() as $bill) {
                    $short = round((float) $amounts[$bill->id] - $bill->payable_now, 2);
                    if ($short > 0 && $bill->to_release > 0) {
                        $this->approve($bill, $user, byCall: true, note: $data['call_note'], amount: $short);
                    }
                }
            }

            return $this->pay($amounts, [
                'paid_on' => $data['paid_on'], 'method' => $data['method'], 'money_account_id' => $data['money_account_id'] ?? null,
                'reference' => isset($data['reference']) ? trim($data['reference']) : null, 'note' => $data['note'] ?? null,
            ]);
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
            $bills = AccountBill::query()->whereKey($lines->pluck('account_bill_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($bills as $bill) {
                $amount = (float) $lines->firstWhere('account_bill_id', $bill->id)->amount;

                if ($bill->kind === AccountBill::ADVANCE && $this->advanceLeft($bill->contractor_id, lock: true) < $amount) {
                    $this->refuse('reason', "Part of this advance was already taken off {$bill->payee_name}’s bills. Cancel that first.");
                }

                $bill->update(['paid_amount' => round((float) $bill->paid_amount - $amount, 2)]);
            }

            $this->followRegister($bills);
            $payment->update(['status' => 'Cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    /* ------------------------------------------------------------ Changes at any stage, in testing mode only */

    /**
     * Corrects a payment, with its amount on each bill. An amount of zero takes the bill off the payment.
     *
     * @param  array<int, float|string|null>  $amounts  bill id => amount
     */
    public function correctPayment(AccountPayment $payment, array $amounts, array $values): AccountPayment
    {
        abort_unless(TestingMode::on(), 404);

        return DB::transaction(function () use ($payment, $amounts, $values): AccountPayment {
            $payment = AccountPayment::lockForUpdate()->findOrFail($payment->id);
            $lines = $payment->lines()->get();
            $bills = AccountBill::query()->whereKey($lines->pluck('account_bill_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $new = $lines->mapWithKeys(fn (AccountPaymentLine $line): array => [$line->id => round((float) ($amounts[$line->account_bill_id] ?? 0), 2)]);

            if ($payment->status !== 'Paid') {
                $this->refuse('amounts', "{$payment->number} is cancelled. Delete it instead.");
            }
            if ($new->sum() <= 0) {
                $this->refuse('amounts', 'Enter an amount, or delete the payment.');
            }
            if ($payment->method === AccountPayment::FROM_ADVANCE) {
                $left = round($this->advanceLeft($bills->first()->contractor_id, lock: true) + (float) $payment->amount, 2);
                if ($new->sum() > $left) {
                    $this->refuse('amounts', "This contractor has {$this->money($left)} of advance left.");
                }
            } elseif (filled($values['reference'] ?? null)) {
                $same = AccountPayment::query()->whereKeyNot($payment->id)->where('status', 'Paid')->where('reference', $values['reference'])->first();
                if ($same) {
                    $this->refuse('reference', "This reference is already used on {$same->number}, {$this->money($same->amount)} to {$same->payee_name}.");
                }
            }

            foreach ($lines as $line) {
                $bill = $bills[$line->account_bill_id];
                $bill->paid_amount = round((float) $bill->paid_amount - (float) $line->amount, 2);
                $most = max((float) $line->amount, $bill->payable_now);
                if ($new[$line->id] > $most) {
                    $this->refuse('amounts', "{$this->money($most)} can be paid on {$bill->number}. More has to be approved, or the bill corrected, first.");
                }
                $bill->paid_amount = round((float) $bill->paid_amount + $new[$line->id], 2);
                $bill->save();
                $new[$line->id] > 0 ? $line->update(['amount' => $new[$line->id]]) : $line->delete();
            }

            $payment->update($values + ['amount' => round($new->sum(), 2)]);
            $this->followRegister($bills->values(), $payment);
            $bills->pluck('contractor_id')->unique()->each(fn (?int $id) => $this->fitAdvance($id));

            return $payment;
        });
    }

    /** Keeps the payments in step with a bill that is being corrected: not more than its amount, and to its payee. */
    private function fitPayments(AccountBill $bill, AccountBill $before): void
    {
        $lines = AccountPaymentLine::query()->where('account_bill_id', $bill->id)->whereHas('payment', fn ($query) => $query->where('status', 'Paid'))->with('payment')->orderByDesc('id')->get();

        if ($bill->payee_key !== $before->payee_key || $bill->kind !== $before->kind) {
            foreach ($lines as $index => $line) {
                if ($line->payment->method === AccountPayment::FROM_ADVANCE) {
                    $this->lowerPayment($line, (float) $line->amount);
                    $lines->forget($index);
                } elseif ($line->payment->lines()->count() > 1 && $bill->payee_key !== $before->payee_key) {
                    $this->refuse('kind', "{$line->payment->number} also pays other bills of {$before->payee_name}. Delete that payment, or take this bill off it, before changing who is paid.");
                }
            }
        }

        $paid = (float) AccountBill::query()->whereKey($bill->id)->value('paid_amount');
        $over = round($paid - max(0, (float) $bill->amount - (float) $bill->held_amount), 2);
        foreach ($lines as $line) {
            if ($line->payment->payee_name !== $bill->payee_name && $line->payment->lines()->count() === 1) {
                $line->payment->update(['payee_name' => $bill->payee_name]);
            }
            if ($over > 0) {
                $part = min($over, (float) $line->amount);
                $this->lowerPayment($line, $part);
                $over = round($over - $part, 2);
            }
        }

        $this->readPaid($bill);
    }

    private function takeOffPayments(AccountBill $bill): void
    {
        $bill->lines()->get()->each(fn (AccountPaymentLine $line) => $this->lowerPayment($line, (float) $line->amount));
        $this->readPaid($bill);
    }

    private function readPaid(AccountBill $bill): void
    {
        $bill->paid_amount = AccountBill::query()->whereKey($bill->id)->value('paid_amount');
        $bill->syncOriginalAttribute('paid_amount');
    }

    /** Takes an amount off a payment. A payment with nothing left on it is deleted with its proof. */
    public function lowerPayment(AccountPaymentLine $line, float $by): void
    {
        abort_unless(TestingMode::on(), 404);
        $payment = AccountPayment::lockForUpdate()->findOrFail($line->account_payment_id);

        if ($payment->status === 'Paid') {
            $bill = AccountBill::lockForUpdate()->findOrFail($line->account_bill_id);
            $bill->update(['paid_amount' => round((float) $bill->paid_amount - $by, 2)]);
        }

        $left = round((float) $line->amount - $by, 2);
        $left > 0 ? $line->update(['amount' => $left]) : $line->delete();

        if ($payment->lines()->exists()) {
            $payment->update(['amount' => round((float) $payment->lines()->sum('amount'), 2)]);
        } else {
            $this->deleteFiles($payment->files()->get());
            $payment->delete();
        }
    }

    /** When an advance became smaller, what was taken off bills beyond it is undone, the last first. */
    public function fitAdvance(?int $contractorId): void
    {
        while ($contractorId && ($short = -$this->advanceLeft($contractorId)) > 0) {
            $line = AccountPaymentLine::query()->whereHas('payment', fn ($query) => $query->where('status', 'Paid')->where('method', AccountPayment::FROM_ADVANCE))
                ->whereHas('bill', fn ($query) => $query->where('contractor_id', $contractorId))->latest('id')->first();
            if (! $line) {
                return;
            }
            $this->lowerPayment($line, min($short, (float) $line->amount));
        }
    }

    /** @param Collection<int, AccountFile> $files  They leave the disk only once the rest is saved. */
    public function deleteFiles(Collection $files): void
    {
        foreach ($files as $file) {
            $path = $file->path;
            $file->delete();
            DB::afterCommit(fn () => Storage::disk(AccountFile::DISK)->delete($path));
        }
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
