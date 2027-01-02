<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\AccountBill;
use App\Models\AccountBillLine;
use App\Models\AccountPayment;
use App\Models\ClientPaymentReceipt;
use App\Models\ContractorJob;
use App\Models\ContractorJobItem;
use App\Models\ContractorLabourDay;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeSalarySlip;
use App\Models\ExpenseType;
use App\Models\MaterialReceived;
use App\Models\MaterialReceivedCharge;
use App\Models\OdooEntry;
use App\Models\User;
use App\Models\VendorReleaseLine;
use App\Models\WeeklyLabourPaymentRegister;
use App\Notifications\UrgentPaymentNotification;
use App\Support\TestingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes entries while the modules are tested, and puts back what depended on them. Each deleted
 * record is written to the Audit Trail. Outside testing mode nothing here runs.
 */
class TestingEntriesService
{
    public const BY_HAND = 'Corrected by hand';

    public function __construct(private AccountsService $accounts, private OdooHistoryService $odoo) {}

    /* ------------------------------------------------------------ Bills */

    /** @return int how many bills were deleted: a week of wages and an Odoo entry go as a whole */
    public function deleteBill(AccountBill $bill, User $user): int
    {
        return $this->safely(function () use ($bill, $user): int {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            $whole = match (true) {
                $bill->status === 'Cancelled' => null,
                $bill->labour_register_id !== null => 'labour_register_id',
                $bill->odoo_entry_id !== null => 'odoo_entry_id',
                default => null,
            };
            $bills = $whole ? AccountBill::query()->where($whole, $bill->{$whole})->where('status', '!=', 'Cancelled')->orderBy('id')->lockForUpdate()->get() : collect([$bill]);
            $bills->each(fn (AccountBill $one) => $this->eraseBill($one));

            if ($whole === 'labour_register_id') {
                $register = WeeklyLabourPaymentRegister::query()->findOrFail($bill->labour_register_id);
                $register->update(['status' => 'rejected', 'rejected_by' => $user->id, 'rejected_at' => now(), 'rejection_reason' => 'Its bills were deleted while testing', 'approved_by' => null, 'approved_at' => null,
                    'paid_by' => null, 'paid_at' => null, 'payment_date' => null, 'payment_method' => null, 'payment_reference' => null]);
                AuditHelper::log('Weekly Labour Payments', 'Rejected', WeeklyLabourPaymentRegister::class, $register->id, "{$register->register_number} can be corrected again: its bills were deleted while testing.");
            }
            if ($whole === 'odoo_entry_id') {
                $this->odoo->backToSort(OdooEntry::lockForUpdate()->findOrFail($bill->odoo_entry_id), $user);
            }

            return $bills->count();
        });
    }

    private function eraseBill(AccountBill $bill): void
    {
        foreach ($bill->lines()->get() as $line) {
            $this->accounts->lowerPayment($line, (float) $line->amount);
        }
        foreach ($bill->releases()->with('release')->get() as $line) {
            $line->delete();
            $left = VendorReleaseLine::query()->where('vendor_release_id', $line->vendor_release_id)->sum('amount');
            $line->release->lines()->exists() ? $line->release->update(['amount' => round((float) $left, 2)]) : $line->release->delete();
        }

        $this->accounts->deleteFiles($bill->files()->get());
        $bill->parts()->get()->each(fn (AccountBillLine $part) => $part->delete());
        EmployeeSalarySlip::query()->where('account_bill_id', $bill->id)->delete();
        // The attendance stays, so these days can be billed again.
        ContractorLabourDay::query()->where('account_bill_id', $bill->id)->delete();
        MaterialReceived::acrossProjects()->where('account_bill_id', $bill->id)->with(['items.purchaseOrderItem'])->get()->each(fn (MaterialReceived $receipt) => $this->askForBillAgain($receipt));
        $bill->charges()->get()->each(function (MaterialReceivedCharge $charge): void {
            AuditHelper::log('Material Received', 'Charge Deleted', 'MaterialReceived', $charge->material_received_id, "{$charge->name} of ".rupees($charge->amount).' was taken off with its bill while testing.', $charge->getAttributes());
            $charge->delete();
        });
        DB::table('notifications')->where('type', UrgentPaymentNotification::class)->where('data->bill_id', $bill->id)->delete();

        $bill->refresh()->delete();
        $this->accounts->fitAdvance($bill->contractor_id);
    }

    /** The delivery stays received and approved. Only the accountant's part is taken back. */
    private function askForBillAgain(MaterialReceived $receipt): void
    {
        $old = $receipt->only(['bill_number', 'bill_date', 'subtotal', 'tax_amount', 'other_charges', 'grand_total', 'accountant_verification_status']);

        foreach ($receipt->items as $item) {
            // Rates of the Purchase Order were there before the bill.
            $item->update(['rate' => $item->purchaseOrderItem?->rate, 'tax_percent' => $item->purchaseOrderItem?->tax_percent ?? 0, 'discount_amount' => 0, 'tax_amount' => 0, 'line_amount' => 0]);
        }
        $receipt->charges()->where('paid_separately', false)->delete();
        $receipt->update(['account_bill_id' => null, 'subtotal' => null, 'tax_amount' => null, 'other_charges' => null, 'grand_total' => null,
            'accountant_verification_status' => 'Pending', 'accountant_verified_by' => null, 'accountant_verified_at' => null]);
        AuditHelper::log('Material Received', 'Bill Deleted', 'MaterialReceived', $receipt->id, 'The bill of '.($receipt->receipt_number ?: '#'.$receipt->id).' was deleted while testing and can be entered again.', $old);
    }

    /* ------------------------------------------------------------ A bill that the ERP worked out */

    /** Changes the amount of a salary or a contractor's bill. What was worked out stays visible, with the difference on a line of its own. */
    public function correctBill(AccountBill $bill, array $values): AccountBill
    {
        return $this->safely(function () use ($bill, $values): AccountBill {
            $bill = AccountBill::lockForUpdate()->findOrFail($bill->id);
            $slip = EmployeeSalarySlip::query()->where('account_bill_id', $bill->id)->first();

            if ($slip && ! $slip->month->isSameMonth($values['bill_date'])) {
                $this->refuse('bill_date', 'This is the salary of '.$slip->month->format('F Y').', so its date has to be in that month.');
            }
            if ($bill->job) {
                $most = round($bill->job->limit - $bill->job->billed_amount + (float) $bill->amount, 2);
                if ((float) $values['amount'] > $most) {
                    $this->refuse('amount', 'The contract has '.rupees($most).' left for this bill. Add the rest as extra work first.');
                }
            }

            $this->accounts->saveBill($bill, $values + ($bill->due_date->isSameDay($values['due_date']) ? [] : ['pay_by_chosen' => true]));

            $line = $bill->parts()->where('name', self::BY_HAND)->first();
            $others = $bill->parts()->when($line, fn ($query) => $query->whereKeyNot($line->id));
            if ($line || (clone $others)->exists()) {
                $difference = round((float) $bill->amount - (float) $others->sum('amount'), 2);
                match (true) {
                    $difference == 0 => $line?->delete(),
                    $line !== null => $line->update(['amount' => $difference]),
                    default => $bill->parts()->create(['name' => self::BY_HAND, 'amount' => $difference]),
                };
            }

            if ($slip?->days === []) {
                $slip->update(['worked_out' => $bill->amount]);
            } elseif ($slip) {
                $extra = round((float) $bill->amount - (float) $slip->worked_out, 2);
                $note = collect([$slip->extra_note, $line || ! $bill->wasChanged('amount') ? null : self::BY_HAND])->filter()->unique()->implode(', ');
                $slip->update(['extra' => $extra, 'extra_note' => $extra != 0 ? mb_substr($note ?: self::BY_HAND, 0, 255) : null]);
            }

            return $bill;
        });
    }

    /* ------------------------------------------------------------ Payments */

    public function deletePayment(AccountPayment $payment): void
    {
        $this->safely(function () use ($payment): void {
            $payment = AccountPayment::lockForUpdate()->findOrFail($payment->id);
            $bills = AccountBill::query()->whereKey($payment->lines()->pluck('account_bill_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($payment->lines()->get() as $line) {
                $this->accounts->lowerPayment($line, (float) $line->amount);
            }
            if ($payment->status === 'Paid') {
                $this->accounts->followRegister($bills);
            }
            $bills->pluck('contractor_id')->unique()->each(fn (?int $id) => $this->accounts->fitAdvance($id));
        });
    }

    /* ------------------------------------------------------------ Contracts, types, money from clients */

    public function deleteContract(ContractorJob $job, User $user): void
    {
        $this->safely(function () use ($job, $user): void {
            $job = ContractorJob::lockForUpdate()->findOrFail($job->id);
            $job->bills()->get()->each(fn (AccountBill $bill) => $this->deleteBill($bill, $user));
            // Days that the contract paid for can be billed by attendance again.
            ContractorLabourDay::query()->where('contractor_job_id', $job->id)->delete();
            ContractorJobItem::query()->where('contractor_job_id', $job->id)->get()->each(fn (ContractorJobItem $item) => $item->delete());
            $job->delete();
        });
    }

    public function deleteType(ExpenseType $type): void
    {
        $this->safely(function () use ($type): void {
            if ($type->name === SalaryService::type()) {
                $this->refuse('new_type', 'Salaries come from the list of employees, so this type stays.');
            }
            $count = AccountBill::query()->where('kind', AccountBill::MONTHLY)->where('category', $type->name)->count();
            if ($count > 0) {
                $this->refuse('new_type', "{$type->name} has {$count} ".($count === 1 ? 'bill' : 'bills').', counting every month and cancelled ones. Delete '.($count === 1 ? 'it' : 'them').' first.');
            }
            $type->delete();
        });
    }

    /** The whole payment, over all its stages. */
    public function deleteClientReceipt(ClientPaymentReceipt $receipt): void
    {
        $this->safely(function () use ($receipt): void {
            $key = $receipt->payment_key;
            ClientPaymentReceipt::query()->where(fn ($query) => $query->whereKey($key)->orWhere('first_receipt_id', $key))->orderByDesc('id')->lockForUpdate()->get()
                ->each(function (ClientPaymentReceipt $row): void {
                    $this->accounts->deleteFiles($row->files()->get());
                    // The history of the agreement stays, without the payment.
                    DB::table('client_payment_events')->where('receipt_id', $row->id)->update(['receipt_id' => null]);
                    $row->delete();
                });
        });
    }

    /* ------------------------------------------------------------ Employees */

    /** With the salaries sent for this person. The ERP login and the days it was used stay. */
    public function deleteEmployee(Employee $employee, User $user): void
    {
        $this->safely(function () use ($employee, $user): void {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            $sent = $employee->slips()->get()->filter(fn (EmployeeSalarySlip $slip): bool => $slip->days !== [])->pluck('account_bill_id');

            foreach (AccountBill::query()->where('employee_id', $employee->id)->orderBy('id')->get() as $bill) {
                if ($sent->contains($bill->id)) {
                    $this->deleteBill($bill, $user);
                } else {
                    // Entered by hand or brought from Odoo, and only linked later.
                    EmployeeSalarySlip::query()->where('account_bill_id', $bill->id)->delete();
                    $bill->update(['employee_id' => null]);
                }
            }

            EmployeeAttendance::query()->where('employee_id', $employee->id)->delete();
            $employee->salaries()->delete();
            $employee->delete();
        });
    }

    /* ------------------------------------------------------------ Shared */

    /** All or nothing. Photos leave the disk only once everything else is gone. */
    private function safely(callable $work): mixed
    {
        abort_unless(TestingMode::on(), 404);

        return DB::transaction($work);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
