<?php

namespace App\Services;

use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\ExpenseType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The bills of one month under each type of monthly expense, and the lines offered again from the months before. */
class MonthlyExpenseService
{
    /** A name that had no bill for this many months is not offered any more. */
    private const MONTHS_BACK = 3;

    public function __construct(private AccountsService $accounts) {}

    /** @return Collection<int, AccountBill> */
    public function bills(CarbonImmutable $month): Collection
    {
        return $this->between($month, $month->endOfMonth());
    }

    /**
     * What is offered to add under each type: the names of the last months that have no bill in this one yet,
     * with their last amount. A type with a list of its own, such as employees under Salaries, can fill it from there.
     *
     * @param  Collection<int, AccountBill>  $now  the bills of the month
     * @return Collection<string, list<array{name: string, project_id: int|null, amount: float, note: string}>> type => lines
     */
    public function lines(CarbonImmutable $month, Collection $now): Collection
    {
        $have = $now->map(fn (AccountBill $bill): string => $this->key($bill->category, $bill->payee_name))->flip();

        return $this->between($month->subMonths(self::MONTHS_BACK), $month->subDay())
            ->sortByDesc(fn (AccountBill $bill): string => $bill->bill_date->format('Ymd').str_pad((string) $bill->id, 12, '0', STR_PAD_LEFT))
            ->unique(fn (AccountBill $bill): string => $this->key($bill->category, $bill->payee_name))
            ->reject(fn (AccountBill $bill): bool => $have->has($this->key($bill->category, $bill->payee_name)))
            ->sortBy('payee_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy('category')
            ->map(fn (Collection $bills): array => $bills->map(fn (AccountBill $bill): array => [
                'name' => $bill->payee_name, 'project_id' => $bill->project_id, 'amount' => (float) $bill->amount,
                'note' => 'Last '.rupees($bill->amount).', '.$bill->bill_date->format('d M Y'),
            ])->values()->all());
    }

    /**
     * Adds several bills of one type at once. Each of them goes to the CEO.
     *
     * @param  array<int, array{name: string, amount: float|string, project_id?: int|string|null, due_date?: string|null, files?: array}>  $rows
     */
    public function add(string $type, CarbonImmutable $date, array $rows, User $user): Collection
    {
        return DB::transaction(function () use ($type, $date, $rows, $user): Collection {
            // One at a time for each type, so that a page sent twice does not add the bills twice.
            ExpenseType::query()->where('name', $type)->lockForUpdate()->first();
            $have = $this->bills($date->startOfMonth())->keyBy(fn (AccountBill $bill): string => $this->key($bill->category, $bill->payee_name));
            $added = collect();

            foreach ($rows as $index => $row) {
                $name = Str::squish($row['name']);
                if ($same = $have->get($this->key($type, $name))) {
                    throw ValidationException::withMessages(["rows.{$index}.name" => "{$name} already has the bill {$same->number} of ".rupees($same->amount)." in {$date->format('F Y')}. Write another name if this is a different bill."]);
                }

                $bill = $this->accounts->saveBill(new AccountBill, [
                    'kind' => AccountBill::MONTHLY, 'category' => $type, 'payee_name' => $name, 'project_id' => $row['project_id'] ?? null,
                    'amount' => $row['amount'], 'bill_date' => $date, 'due_date' => $row['due_date'] ?? AccountsService::usualDueDate($date),
                    'created_by' => $user->id, 'checked_by' => $user->id, 'checked_at' => now(),
                ]);
                AccountFile::keep($bill, $row['files'] ?? []);
                $have->put($this->key($type, $name), $bill);
                $added->push($bill);
            }

            return $added;
        });
    }

    private function key(?string $type, string $name): string
    {
        return $type.'|'.Str::lower(Str::squish($name));
    }

    /** @return Collection<int, AccountBill> */
    private function between(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AccountBill::query()->where('status', 'Open')->where('kind', AccountBill::MONTHLY)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->with(['project', 'receipts', 'charges', 'files'])->orderBy('id')->get();
    }
}
