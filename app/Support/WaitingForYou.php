<?php

namespace App\Support;

use App\Models\AccountBill;
use App\Models\AccountPayment;
use App\Models\ContractorJob;
use App\Models\ExpenseInstruction;
use App\Models\MaterialReceived;
use App\Models\User;

/** What each person has to do next, shown on top of their dashboard. Only lines with something in them. */
class WaitingForYou
{
    /** @return list<array{label: string, count: int, url: string}> */
    public static function for(User $user): array
    {
        $can = fn (string $permission): bool => $user->hasPermission($permission);
        $lines = [];
        $add = function (string $label, int $count, string $url) use (&$lines): void {
            if ($count > 0) {
                $lines[] = compact('label', 'count', 'url');
            }
        };

        if ($can('accounts.approve')) {
            $add('Urgent payments', AccountBill::query()->forCeo()->whereNotNull('urgent_at')->count(), route(AccountBill::query()->toRelease()->whereNotNull('urgent_at')->exists() ? 'accounts.releases.index' : 'accounts.approvals.index'));
            $add('Vendor bills to release', AccountBill::query()->toRelease()->count(), route('accounts.releases.index'));
            $add('Payments to approve', AccountBill::query()->toApprove()->count(), route('accounts.approvals.index'));
            $add('Phone approvals to confirm', AccountBill::query()->where('status', 'Open')->where('approval', 'Approved')->where('approved_by_call', true)->whereNull('call_confirmed_at')->count(), route('accounts.approvals.index').'#calls');
        }

        if ($can('contract_extras.approve')) {
            $add('Extra work to approve', ContractorJob::withExtraWaiting()->count(), route('accounts.contracts.index', ['status' => 'extra']));
        }

        if ($can('contractor_jobs.approve')) {
            $add('Held amounts to release', AccountBill::query()->unpaid()->where('held_amount', '>', 0)->count(), route('accounts.contractors.index'));
        }

        if ($can('material_received.approve') && $can('material_received.view')) {
            $add('Receipts to approve', MaterialReceived::query()->where('status', 'Submitted')->count(), route('material-received.index', ['status' => 'Submitted']));
        }

        if ($can('accounts.manage')) {
            if ($can('material_received.view')) {
                $add('Bills to verify', MaterialReceived::query()->where('status', 'Approved')
                    ->where(fn ($query) => $query->whereNull('accountant_verification_status')->orWhere('accountant_verification_status', 'Pending'))->count(),
                    route('material-received.index', ['status' => 'Approved', 'accountant_status' => 'Pending']));
            }
            $add('Instructions from the CEO', ExpenseInstruction::query()->toNote()->count(), route('accounts.bills.index'));
            $add('Expenses to check', AccountBill::query()->where('status', 'To check')->count(), route('accounts.bills.index', ['tab' => 'check']));
            $add('Vendor payments released by the CEO', AccountBill::query()->payable()->where('kind', AccountBill::VENDOR)->where('approval', 'Approved')->count(), route('accounts.balances'));
            $add('Payments due this week', AccountBill::query()->payable()->where('due_date', '<=', today()->addDays(7))->count(), route('accounts.bills.index', ['tab' => 'pay']));
            $add('Bills the CEO rejected', AccountBill::query()->unpaid()->where('approval', 'Rejected')->count(), route('accounts.bills.index', ['tab' => 'pay']));
            $add('Approved contractor work to bill', ContractorJob::withWorkToBill()->count(), route('accounts.contractors.index'));
            $add('Payments without proof', AccountPayment::query()->where('status', 'Paid')->whereIn('method', ['UPI', 'Bank transfer'])->doesntHave('files')->count(), route('accounts.payments.index', ['proof' => 'missing']));
        }

        if (ProjectAccess::isLimitedToAssignedProjects() && $can('material_received.view')) {
            $add('Deliveries without a bill photo', MaterialReceived::query()->billPhotoMissing()->where('user_id', $user->id)->count(), route('material-received.index', ['bill_photo' => 'missing']));
        }

        if ($can('accounts.expenses')) {
            $mine = fn () => AccountBill::query()->where('user_id', $user->id);
            $add('Your expenses to correct', $mine()->where('status', 'Sent back')->count(), route('accounts.expenses.index'));
            $add('Your expenses not paid yet', $mine()->where(fn ($query) => $query->where('status', 'To check')->orWhere(fn ($open) => $open->unpaid()))->count(), route('accounts.expenses.index'));
        }

        return $lines;
    }
}
