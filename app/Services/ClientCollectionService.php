<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\ClientPaymentContract;
use App\Models\ClientPaymentMilestone;
use App\Models\ClientPaymentReceipt;
use App\Models\User;
use App\Notifications\ClientStageDueNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What clients owe. The agreement, its stages and the receipts are the ones of Client Control.
 * A stage's amount is due once the stage is marked complete.
 */
class ClientCollectionService
{
    /**
     * The stages of an agreement with what is received, due and late on each. Money that was not put
     * against a stage counts first for what is due, the oldest first, and then for the next stages.
     *
     * @return Collection<int, array{stage: ClientPaymentMilestone, amount: float, received: float, left: float, due: float, late: int, state: string}>
     */
    public function stages(ClientPaymentContract $contract): Collection
    {
        $receipts = $contract->receipts->where('status', 'verified');
        $loose = round((float) $receipts->whereNull('milestone_id')->sum('amount'), 2);
        $stages = $contract->milestones->whereNull('archived_at')->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();

        $received = $stages->mapWithKeys(fn (ClientPaymentMilestone $stage): array => [$stage->id => round((float) $receipts->where('milestone_id', $stage->id)->sum('amount'), 2)])->all();
        foreach ($stages->sortBy(fn (ClientPaymentMilestone $stage): array => [$stage->certified_on ? 0 : 1, $this->dueOn($stage)?->format('Y-m-d') ?? '', $stage->sort_order, $stage->id]) as $stage) {
            $part = min($loose, max(0, round((float) $stage->scheduled_amount - $received[$stage->id], 2)));
            $received[$stage->id] = round($received[$stage->id] + $part, 2);
            $loose = round($loose - $part, 2);
        }

        return $stages->map(function (ClientPaymentMilestone $stage) use ($received): array {
            $amount = (float) $stage->scheduled_amount;
            $left = max(0, round($amount - $received[$stage->id], 2));
            $due = $stage->certified_on ? $left : 0.0;
            $late = $due > 0 && $this->dueOn($stage)->lt(today()) ? (int) $this->dueOn($stage)->diffInDays(today()) : 0;

            return ['stage' => $stage, 'amount' => $amount, 'received' => $received[$stage->id], 'left' => $left, 'due' => $due, 'late' => $late, 'state' => match (true) {
                $amount <= 0 => 'Amount missing',
                $left <= 0 => 'Paid',
                $late > 0 => 'Late',
                $due > 0 => 'Due',
                default => 'Not complete',
            }];
        });
    }

    private function dueOn(ClientPaymentMilestone $stage)
    {
        return $stage->due_date ?? $stage->certified_on;
    }

    /** The figures of one agreement. Money paid out is added only when it is given. */
    public function summary(ClientPaymentContract $contract, ?array $out = null): array
    {
        $stages = $this->stages($contract);
        $received = round((float) $contract->receipts->where('status', 'verified')->sum('amount'), 2);
        $paidOut = $out === null ? null : round((float) $contract->paid_out_before + $out['paid'], 2);

        return [
            'contract' => $contract, 'project' => $contract->project, 'stages' => $stages,
            'total' => $contract->total, 'received' => $received, 'left' => round($contract->total - $received, 2),
            'due' => round($stages->sum('due'), 2), 'late_amount' => round($stages->where('late', '>', 0)->sum('due'), 2), 'late' => (int) $stages->max('late'),
            'paid_out' => $paidOut, 'personal' => $out['personal'] ?? null, 'unpaid' => $out['unpaid'] ?? null,
            // Above zero: our own money is in the project. Below zero: the client's money is still in hand.
            'own' => $paidOut === null ? null : round($paidOut - $received, 2),
        ];
    }

    public function complete(ClientPaymentMilestone $stage, User $user, string $completedOn, ?string $dueOn): void
    {
        DB::transaction(function () use ($stage, $user, $completedOn, $dueOn): void {
            $stage = ClientPaymentMilestone::lockForUpdate()->findOrFail($stage->id);
            if ($stage->archived_at || $stage->certified_on) {
                $this->refuse('completed_on', $stage->archived_at ? "{$stage->title} was removed from the stages." : "{$stage->title} is already marked complete.");
            }

            $stage->update(['certified_on' => $completedOn, 'due_date' => $dueOn ?? $completedOn, 'certified_by' => $user->id]);
        });

        $contract = ClientPaymentContract::query()->with(['project', 'milestones', 'receipts'])->findOrFail($stage->contract_id);
        $due = $this->stages($contract)->firstWhere('stage.id', $stage->id)['due'];
        User::query()->where('account_status', 'Active')->whereKeyNot($user->id)
            ->whereHas('role.permissions', fn ($query) => $query->where('permissions.name', 'client_collections.receive')->where('permissions.is_active', true))->get()
            ->each(fn (User $accountant) => $accountant->notify(new ClientStageDueNotification("{$contract->project->project_name}: {$stage->title} is complete",
                $due > 0 ? rupees($due).' is due from the client.' : 'Nothing is due on it now. Check that its amount is entered.', $contract->project_id)));
    }

    public function reopen(ClientPaymentMilestone $stage, string $reason): void
    {
        DB::transaction(function () use ($stage, $reason): void {
            $stage = ClientPaymentMilestone::lockForUpdate()->findOrFail($stage->id);
            if (! $stage->certified_on) {
                $this->refuse('reason', "{$stage->title} is not marked complete.");
            }

            $stage->update(['certified_on' => null, 'due_date' => null, 'certified_by' => null]);
            AuditHelper::log('Accounts', 'Changed', 'ClientPaymentMilestone', $stage->id, "{$stage->title} is not complete after all: {$reason}");
        });
    }

    /**
     * Records money a client paid, over one or more stages. What is not put against a stage is kept
     * as money received without a stage.
     *
     * @param  array<int, float|string|null>  $amounts  stage id => amount
     */
    public function receive(ClientPaymentContract $contract, float $total, array $amounts, array $values, User $user): ClientPaymentReceipt
    {
        return DB::transaction(function () use ($contract, $total, $amounts, $values, $user): ClientPaymentReceipt {
            // Locked first, so two people recording at once cannot fill the same stage twice.
            $contract = ClientPaymentContract::lockForUpdate()->findOrFail($contract->id)->load(['milestones', 'receipts']);
            $stages = $this->stages($contract)->keyBy('stage.id');
            $amounts = collect($amounts)->map(fn ($amount): float => round((float) $amount, 2))->filter(fn (float $amount): bool => $amount > 0);
            $total = round($total, 2);

            foreach ($amounts as $id => $amount) {
                $stage = $stages->get($id);
                if (! $stage || $amount > $stage['left']) {
                    $this->refuse('amounts', $stage ? rupees($stage['left'])." is left on {$stage['stage']->title}. Put the rest against another stage, or leave it without a stage." : 'The stages changed. Please open the page again.');
                }
            }
            if (($rest = round($total - $amounts->sum(), 2)) < 0) {
                $this->refuse('amounts', 'The stages add up to '.rupees($amounts->sum()).', more than the '.rupees($total).' received.');
            }

            if ($values['transaction_reference'] ?? null) {
                $same = ClientPaymentReceipt::query()->where('status', 'verified')->where('transaction_reference', $values['transaction_reference'])->with('contract.project')->lockForUpdate()->first();
                if ($same) {
                    $this->refuse('reference', "This reference is already used on {$same->number} of {$same->contract->project->project_name}. Check that it is not entered twice.");
                }
            }

            $first = null;
            foreach ($amounts->when($rest > 0, fn (Collection $rows) => $rows->put(0, $rest)) as $id => $amount) {
                $row = ClientPaymentReceipt::create($values + [
                    'contract_id' => $contract->id, 'milestone_id' => $id ?: null, 'first_receipt_id' => $first?->id, 'amount' => $amount,
                    'status' => 'verified', 'recorded_by' => $user->id, 'verified_by' => $user->id, 'verified_at' => now(),
                ]);
                $first ??= $row;
            }

            return $first;
        });
    }

    /** Cancels the whole payment, over all its stages. */
    public function cancel(ClientPaymentReceipt $receipt, User $user, string $reason): void
    {
        DB::transaction(function () use ($receipt, $user, $reason): void {
            ClientPaymentContract::lockForUpdate()->findOrFail($receipt->contract_id);
            $rows = ClientPaymentReceipt::query()->where(fn ($query) => $query->whereKey($receipt->payment_key)->orWhere('first_receipt_id', $receipt->payment_key))->where('status', 'verified')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                $this->refuse('reason', "{$receipt->number} is already cancelled.");
            }

            $rows->each(fn (ClientPaymentReceipt $row) => $row->update(['status' => 'void', 'voided_by' => $user->id, 'voided_at' => now(), 'void_reason' => $reason]));
        });
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
