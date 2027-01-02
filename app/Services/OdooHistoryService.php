<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\AccountBill;
use App\Models\ExpenseType;
use App\Models\Contractor;
use App\Models\OdooEntry;
use App\Models\Project;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WeeklyLabourPaymentRegister;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Brings entries from Odoo into Accounts as costs of a project, and takes them back. What was paid in
 * Odoo stays paid: it is not a bill to pay and does not go to the CEO. Only what is really unpaid does.
 */
class OdooHistoryService
{
    /** What a cost can be => the kind of bill it becomes. */
    public const COSTS = [
        'materials' => ['Materials from a vendor', AccountBill::VENDOR, 'Materials'],
        'contractor' => ['Contractor', AccountBill::CONTRACTOR, null],
        'wages' => ['Labour wages', AccountBill::WAGES, 'Labour wages'],
        'other' => ['Any other cost', AccountBill::OTHER, null],
    ];

    /** Words in project and client names that say nothing about which project it is. */
    private const COMMON = ['site', 'project', 'building', 'house', 'villa', 'villas', 'apartment', 'apartments', 'residency', 'construction', 'constructions', 'work', 'nagar', 'colony', 'block', 'floor', 'office', 'head', 'mohammed', 'mohammad', 'shaik', 'syed', 'reddy', 'kumar', 'khan', 'with', 'from', 'this', 'other'];

    private ?Collection $projectWords = null;

    private ?Collection $payees = null;

    /* ------------------------------------------------------------ Moving */

    /**
     * @param  array{cost: string, category: ?string, payee: ?string, date?: ?string, left?: float|string|null}  $choices
     * @param  list<array{project_id: int|string|null, amount: float|string}>  $parts  one for each project
     * @return Collection<int, AccountBill>
     */
    public function move(OdooEntry $entry, array $choices, array $parts, User $user): Collection
    {
        return DB::transaction(function () use ($entry, $choices, $parts, $user): Collection {
            $entry = OdooEntry::lockForUpdate()->findOrFail($entry->id);

            if (! $entry->isMovable() || $entry->state !== OdooEntry::TO_SORT) {
                $this->refuse("{$entry->title} is already sorted: {$entry->state}.");
            }
            if ($entry->isPossibleRepeat()) {
                $this->refuse("{$entry->title} looks like a repeat. Say first whether it is one.");
            }
            if (round(array_sum(array_map(fn (array $part): float => (float) $part['amount'], $parts)), 2) !== round((float) $entry->amount, 2)) {
                $this->refuse('The amounts have to add up to '.rupees($entry->amount).'.');
            }

            $left = $choices['left'] ?? $entry->left;
            if ($left === null) {
                $this->refuse("The sheets do not say how much of {$entry->title} is still to be paid. Enter it.");
            }
            $left = round((float) $left, 2);
            if ($left < 0 || $left > max(0, (float) $entry->amount)) {
                $this->refuse('What is still to be paid cannot be more than '.rupees($entry->amount).'.');
            }

            [, $kind, $category] = self::COSTS[$choices['cost']];
            // Salaries, rent and the like belong to Monthly Expenses.
            if ($kind === AccountBill::OTHER && $type = ExpenseType::like($choices['category'] ?? null)) {
                [$kind, $category] = [AccountBill::MONTHLY, $type->name];
            }
            $date = $choices['date'] ?? null ?: $entry->cost_date->format('Y-m-d');
            $payee = $this->payee($entry, $choices['payee'] ?? null);
            $open = $left;
            $bills = collect();

            foreach (array_values($parts) as $index => $part) {
                $amount = round((float) $part['amount'], 2);
                // Each project gets its share of what is still to be paid.
                $unpaid = $index === count($parts) - 1 ? $open : round($left * $amount / (float) $entry->amount, 2);
                $open = round($open - $unpaid, 2);

                $bill = new AccountBill($payee + [
                    'kind' => $kind, 'project_id' => $part['project_id'] ?: null, 'category' => $category ?? ($choices['category'] ?? null),
                    'bill_number' => $entry->number ? mb_substr($entry->number, 0, 100) : null, 'bill_date' => $date,
                    'due_date' => now()->parse($date)->addDays(config('accounts.days_to_pay')), 'description' => $entry->reference,
                    'amount' => $amount, 'paid_amount' => round($amount - $unpaid, 2),
                    'created_by' => $user->id, 'checked_by' => $user->id, 'checked_at' => now(),
                ]);
                $bill->odoo_entry_id = $entry->id;
                // Only money that still has to be paid needs the CEO.
                $unpaid > 0 ? app(AccountsService::class)->saveBill($bill, []) : $bill->save();
                $bills->push($bill);
            }

            $this->sorted($entry, OdooEntry::MOVED, $user, null);

            return $bills;
        });
    }

    /**
     * Moves several entries with the same kind of cost. What needs a closer look is left out.
     *
     * @param  Collection<int, OdooEntry>  $entries
     * @param  string  $project  a project id, 0 for the Head Office, or "named" for the site named in each entry
     * @return array{int, array<string, list<string>>} how many were moved, and why the others were not
     */
    public function moveSeveral(Collection $entries, array $choices, string $project, User $user): array
    {
        $moved = 0;
        $left = [];

        foreach ($entries as $entry) {
            $named = $project === 'named' ? $this->projectFor($entry)?->id : (int) $project;
            $why = match (true) {
                $entry->state !== OdooEntry::TO_SORT || ! $entry->isMovable() => 'already sorted',
                $entry->isPossibleRepeat() => 'may be a repeat',
                $entry->left === null => 'not clear how much is still to be paid',
                $named === null => 'no single site named',
                $this->alreadyInErp($entry) !== [] => 'may already be in the ERP',
                default => null,
            };

            if ($why) {
                $left[$why][] = $entry->title;

                continue;
            }

            $payee = ($choices['payee'] ?? '') === 'each' ? $this->payeeFor($entry, sureOnly: true) : ($choices['payee'] ?? null);
            $this->move($entry, ['payee' => $payee] + $choices, [['project_id' => $named, 'amount' => $entry->amount]], $user);
            $moved++;
        }

        return [$moved, $left];
    }

    /** Takes an entry back to the list. The bills made from it are cancelled. */
    public function undo(OdooEntry $entry, User $user): void
    {
        DB::transaction(function () use ($entry, $user): void {
            $entry = OdooEntry::lockForUpdate()->findOrFail($entry->id);

            foreach ($entry->bills()->lockForUpdate()->get() as $bill) {
                if ($bill->lines()->whereHas('payment', fn ($query) => $query->where('status', 'Paid'))->exists()) {
                    $this->refuse("{$bill->number} was paid in the ERP. Cancel that payment first.");
                }
                if ($bill->payable_now > 0 && $bill->approval === 'Approved') {
                    $this->refuse("The CEO has already approved money for {$bill->number}. Take that back first.");
                }

                $bill->update(['status' => 'Cancelled', 'reason' => 'Taken back to Odoo History']);
            }

            $this->sorted($entry, OdooEntry::TO_SORT, $user, null);
        });
    }

    /** Its bills were deleted while testing, so it can be sorted again. */
    public function backToSort(OdooEntry $entry, User $user): void
    {
        $this->sorted($entry, OdooEntry::TO_SORT, $user, null);
    }

    public function notNeeded(OdooEntry $entry, User $user, ?string $note): void
    {
        $this->sortOut($entry, OdooEntry::NOT_NEEDED, $user, $note);
    }

    /** The bill this payment paid is in the list as well, so the payment is not a cost of its own. */
    public function paidABill(OdooEntry $entry, User $user, ?string $note): void
    {
        if ($entry->kind === OdooEntry::BILL) {
            $this->refuse("{$entry->title} is a bill itself.");
        }

        $this->sortOut($entry, OdooEntry::PAID_A_BILL, $user, $note);
    }

    public function notARepeat(OdooEntry $entry): void
    {
        $entry->update(['not_a_repeat' => true]);
        AuditHelper::log('Accounts', 'Changed', 'OdooEntry', $entry->id, "Odoo entry {$entry->title} is not a repeat.");
    }

    private function sortOut(OdooEntry $entry, string $state, User $user, ?string $note): void
    {
        DB::transaction(function () use ($entry, $state, $user, $note): void {
            $entry = OdooEntry::lockForUpdate()->findOrFail($entry->id);
            if ($entry->state !== OdooEntry::TO_SORT) {
                $this->refuse("{$entry->title} is already sorted: {$entry->state}.");
            }
            $this->sorted($entry, $state, $user, $note);
        });
    }

    private function sorted(OdooEntry $entry, string $state, User $user, ?string $note): void
    {
        $old = $entry->only(['state', 'note', 'paid_entry_id']);
        // Who touched it is kept also when it goes back, so that adding a sheet again leaves it alone.
        $entry->update(['state' => $state, 'note' => $note, 'sorted_by' => $user->id, 'sorted_at' => now()]
            + ($state === OdooEntry::PAID_A_BILL ? [] : ['paid_entry_id' => null]));
        AuditHelper::log('Accounts', 'Changed', 'OdooEntry', $entry->id, "Odoo entry {$entry->title}: {$state}.", $old, $entry->only(['state', 'note', 'paid_entry_id']));
    }

    /* ------------------------------------------------------------ Suggestions */

    /** The one project whose name or client is in the entry. Null when there is none, or more than one. */
    public function projectFor(OdooEntry $entry): ?Project
    {
        $this->projectWords ??= $this->projectWords();
        $words = $this->words($entry->reference.' '.$entry->party);
        $found = $this->projectWords->filter(fn (array $project): bool => collect($project['words'])->contains(
            fn (string $name): bool => $words->contains(fn (string $word): bool => $word === $name || (min(strlen($word), strlen($name)) >= 5 && levenshtein($word, $name) === 1))
        ));

        return $found->count() === 1 ? $found->first()['project'] : null;
    }

    private function projectWords(): Collection
    {
        $projects = Project::query()->orderBy('project_name')->get()
            ->map(fn (Project $project): array => ['project' => $project, 'words' => $this->words($project->project_name.' '.$project->client_name)->diff(self::COMMON)->values()->all()]);
        $shared = $projects->pluck('words')->flatten()->duplicates();

        return $projects->map(fn (array $project): array => ['words' => array_diff($project['words'], $shared->all())] + $project);
    }

    private function words(string $text): Collection
    {
        return collect(preg_split('/[^a-z]+/', mb_strtolower($text)))->filter(fn (string $word): bool => strlen($word) >= 4)->unique()->values();
    }

    /** "vendor-5" or "contractor-2": the one chosen last time for this name, or the one with the same name. */
    public function payeeFor(OdooEntry $entry, bool $sureOnly = false): ?string
    {
        if ($last = $this->lastBill($entry)) {
            return match (true) {
                $last->vendor_id !== null => 'vendor-'.$last->vendor_id,
                $last->contractor_id !== null => 'contractor-'.$last->contractor_id,
                default => null,
            };
        }

        $name = OdooSheetReader::name($entry->party);
        if ($name === '') {
            return null;
        }
        $this->payees ??= Vendor::query()->get(['id', 'vendor_name'])->mapWithKeys(fn (Vendor $vendor): array => ['vendor-'.$vendor->id => OdooSheetReader::name($vendor->vendor_name)])
            ->union(Contractor::query()->get(['id', 'contractor_name'])->mapWithKeys(fn (Contractor $contractor): array => ['contractor-'.$contractor->id => OdooSheetReader::name($contractor->contractor_name)]))
            ->filter();
        $same = $this->payees->filter(fn (string $known): bool => $known === $name);
        if ($same->isEmpty() && ! $sureOnly) {
            $same = $this->payees->filter(fn (string $known): bool => min(strlen($known), strlen($name)) >= 6 && (str_contains($name, $known) || str_contains($known, $name)));
        }

        return $same->count() === 1 ? $same->keys()->first() : null;
    }

    /** What was chosen the last time an entry of the same name was moved. */
    public function lastBill(OdooEntry $entry): ?AccountBill
    {
        return $entry->party ? AccountBill::query()->where('status', '!=', 'Cancelled')
            ->whereIn('odoo_entry_id', OdooEntry::query()->where('party', $entry->party)->where('state', OdooEntry::MOVED)->select('id'))->latest('id')->first() : null;
    }

    public static function costOf(AccountBill $bill): string
    {
        return collect(self::COSTS)->search(fn (array $cost): bool => $cost[1] === $bill->kind);
    }

    /**
     * What is already in the ERP and could be the same cost.
     *
     * @return list<array{text: string, url: ?string}>
     */
    public function alreadyInErp(OdooEntry $entry): array
    {
        $date = $entry->cost_date;
        $name = OdooSheetReader::name($entry->party);
        $payee = $this->payeeFor($entry);

        $found = AccountBill::query()->where('status', '!=', 'Cancelled')->whereNull('odoo_entry_id')
            ->whereBetween('amount', [(float) $entry->amount - 1, (float) $entry->amount + 1])
            ->whereDate('bill_date', '>=', $date->copy()->subDays(15))->whereDate('bill_date', '<=', $date->copy()->addDays(15))->get()
            ->filter(fn (AccountBill $bill): bool => $bill->payee_key === $payee || ($name !== '' && OdooSheetReader::name($bill->payee_name) === $name))
            ->map(fn (AccountBill $bill): array => ['text' => "{$bill->number}, {$bill->payee_name}, ".rupees($bill->amount).' on '.$bill->bill_date->format('d M Y'), 'url' => route('accounts.bills.show', $bill)])->values()->all();

        // Weeks paid through the register before Accounts was used are already counted in Project Cost.
        if (preg_match('/wage|labour|labor|worker/i', $entry->party.' '.$entry->reference)) {
            $registers = WeeklyLabourPaymentRegister::query()->whereIn('status', ['approved', 'paid'])
                ->whereDate('week_end_date', '>=', $date->copy()->subDays(7))->whereDate('week_end_date', '<=', $date->copy()->addDays(7))->pluck('register_number');
            foreach ($registers as $number) {
                $found[] = ['text' => "Labour Payment Register {$number}, for about the same week", 'url' => null];
            }
        }

        return $found;
    }

    private function payee(OdooEntry $entry, ?string $chosen): array
    {
        [$type, $id] = array_pad(explode('-', (string) $chosen, 2), 2, null);

        return match ($type) {
            'vendor' => ['vendor_id' => (int) $id, 'payee_name' => Vendor::findOrFail($id)->vendor_name],
            'contractor' => ['contractor_id' => (int) $id, 'payee_name' => Contractor::findOrFail($id)->contractor_name],
            default => ['payee_name' => $entry->party ?: ($entry->number ?: 'Not named in Odoo')],
        };
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['entries' => $message]);
    }
}
