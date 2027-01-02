<?php

namespace App\Services;

use App\Models\AccountBill;
use App\Models\AccountSetting;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\EmployeeSalarySlip;
use App\Models\ExpenseType;
use App\Models\User;
use App\Models\UserActiveDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The days each employee worked, the salary that follows from them, and sending it to the CEO. */
class SalaryService
{
    /** States of a day besides the ones marked by hand. */
    public const OFF = 'Weekly off';

    public const EMPTY = 'No entry';

    public const TO_COME = 'To come';

    public const NOT_EMPLOYED = 'Not employed';

    public const BY_EMPLOYEE = 'Salaries are sent from the list of employees. Add the person under HR, Employees first.';

    /** What the types of day are called in a sentence. */
    private const WORDS = [
        EmployeeAttendance::PRESENT => 'present', EmployeeAttendance::HALF => 'half day', EmployeeAttendance::HOLIDAY => 'holiday',
        self::OFF => 'weekly off', EmployeeAttendance::ABSENT => 'absent', self::EMPTY => 'without entry', self::TO_COME => 'to come',
    ];

    public function __construct(private AccountsService $accounts) {}

    /**
     * Everyone employed in the month, with their days and salary.
     *
     * @return Collection<int, array<string, mixed>> by employee id
     */
    public function month(CarbonImmutable $month, ?array $employeeIds = null): Collection
    {
        $month = $month->startOfMonth();
        $rules = AccountSetting::salaryRules();
        $employees = Employee::query()->employedIn($month)->when($employeeIds !== null, fn ($query) => $query->whereKey($employeeIds))
            ->with(['user', 'designation', 'salaries'])->orderBy('name')->orderBy('id')->get();
        $between = fn ($query) => $query->whereDate('date', '>=', $month)->whereDate('date', '<=', $month->endOfMonth());
        $marked = $between(EmployeeAttendance::query()->whereIn('employee_id', $employees->modelKeys()))->get()->groupBy('employee_id');
        $used = $between(UserActiveDay::query()->whereIn('user_id', $employees->pluck('user_id')->filter()))->get()->groupBy('user_id');
        $slips = EmployeeSalarySlip::query()->whereIn('employee_id', $employees->modelKeys())->whereDate('month', $month)
            ->whereHas('bill', fn ($bill) => $bill->where('status', '!=', 'Cancelled'))->with('bill')->get()->keyBy('employee_id');
        // Salaries entered without the HR module, by hand or from Odoo.
        $others = AccountBill::query()->where('kind', AccountBill::MONTHLY)->where('category', self::type())->whereNull('employee_id')->where('status', 'Open')
            ->whereDate('bill_date', '>=', $month)->whereDate('bill_date', '<=', $month->endOfMonth())->get()->keyBy(fn (AccountBill $bill): string => mb_strtolower(trim($bill->payee_name)));

        $leave = $this->leaveAvailable($employees, $month, $rules);

        return $employees->keyBy('id')->map(function (Employee $employee) use ($month, $rules, $marked, $used, $slips, $others, $leave): array {
            $days = $this->days($employee, $month, $rules, $marked->get($employee->id, collect()), $used->get($employee->user_id, collect()));
            $counts = array_count_values(array_column($days, 'state'));
            $salary = $employee->salaryIn($month);
            $slip = $slips->get($employee->id);
            $result = self::workOut($salary, $counts, $month->daysInMonth, $rules, $leave[$employee->id]);

            return [
                'employee' => $employee,
                'days' => $days,
                'counts' => $counts,
                'salary' => $salary,
                'slip' => $slip,
                'bill' => $slip?->bill,
                'same' => $slip ? null : $others->get(mb_strtolower(trim($employee->name))),
                // Days or salary corrected after it was sent: the bill keeps the amount the CEO saw.
                'changed' => $slip && $slip->days !== [] && (self::sorted($slip->days) !== self::sorted($counts) || (float) $slip->monthly_salary !== $salary),
            ] + $result;
        });
    }

    /**
     * Paid leave each person can take in the month: this month's days, and what is left of the earlier
     * months when leave is carried over. Months before the ERP kept attendance don't add up.
     *
     * @return array<int, float> by employee id
     */
    private function leaveAvailable(Collection $employees, CarbonImmutable $month, array $rules): array
    {
        $each = (float) $rules['hr_paid_leave'];
        $start = CarbonImmutable::parse($rules['hr_use_kept_from'] ?? $month)->startOfMonth();
        $start = $rules['hr_leave_carried'] === 'year' ? $start->max($month->startOfYear()) : $start;
        if ($rules['hr_leave_carried'] === 'no' || $start->gte($month)) {
            return array_fill_keys($employees->modelKeys(), $each);
        }

        $taken = EmployeeAttendance::query()->whereIn('employee_id', $employees->modelKeys())->whereIn('status', [EmployeeAttendance::ABSENT, EmployeeAttendance::HALF])
            ->whereDate('date', '>=', $start)->whereDate('date', '<', $month)->get()->groupBy('employee_id');

        return $employees->mapWithKeys(function (Employee $employee) use ($taken, $start, $month, $each): array {
            $days = $taken->get($employee->id, collect())->groupBy(fn (EmployeeAttendance $day): string => $day->date->format('Y-m'));
            $left = 0.0;
            for ($past = $start->max($employee->joining_date->toImmutable()->startOfMonth()); $past->lt($month); $past = $past->addMonth()) {
                $left = max(0, $left + $each - self::leaveTaken($days->get($past->format('Y-m'), collect())->countBy('status')->all()));
            }

            return [$employee->id => $left + $each];
        })->all();
    }

    /** Days someone was not there. They are paid as long as paid leave is left. */
    private static function leaveTaken(array $counts): float
    {
        return ($counts[EmployeeAttendance::ABSENT] ?? 0) + ($counts[EmployeeAttendance::HALF] ?? 0) / 2;
    }

    /** @return array<string, array{state: string, off: bool, hand: bool, used: ?UserActiveDay}> by date */
    private function days(Employee $employee, CarbonImmutable $month, array $rules, Collection $marked, Collection $used): array
    {
        $marked = $marked->keyBy(fn (EmployeeAttendance $day): string => $day->date->toDateString());
        $used = $used->keyBy(fn (UserActiveDay $day): string => $day->date->toDateString());
        $days = [];

        for ($day = $month; $day->lte($month->endOfMonth()); $day = $day->addDay()) {
            $date = $day->toDateString();
            $hand = $marked->get($date);
            $off = filled($rules['hr_weekly_off']) && $day->dayOfWeek === (int) $rules['hr_weekly_off'];
            $days[$date] = [
                'state' => match (true) {
                    ! $employee->worksOn($day) => self::NOT_EMPLOYED,
                    $hand !== null => $hand->status,
                    $off => self::OFF,
                    $used->has($date) => EmployeeAttendance::PRESENT,
                    $day->isAfter(today()) => self::TO_COME,
                    default => self::EMPTY,
                },
                'off' => $off,
                'hand' => $hand !== null,
                'used' => $used->get($date),
            ];
        }

        // Weekly offs still ahead wait with the working days around them.
        if (in_array(self::TO_COME, array_column($days, 'state'), true)) {
            foreach ($days as $date => $day) {
                if ($day['state'] === self::OFF && $date > today()->toDateString()) {
                    $days[$date]['state'] = self::TO_COME;
                }
            }
        }

        return $days;
    }

    /**
     * The salary for the days that are paid. The full salary is for a full month, whatever its length.
     * A missed day takes off one day's salary. When someone joined or left during the month, or missed
     * more than half of it, only the paid days are counted instead.
     *
     * @param  array<string, int>  $counts  state => days
     * @param  float  $leave  paid leave that can be taken
     * @return array{paid: float, unpaid: float, rate: float, amount: float, by_days: bool, leave_taken: float, leave_paid: float, leave_left: float}
     */
    public static function workOut(float $salary, array $counts, int $monthDays, array $rules, float $leave): array
    {
        $count = fn (string $state): int => $counts[$state] ?? 0;
        $taken = self::leaveTaken($counts);
        $onLeave = min($taken, $leave);
        $worked = $count(EmployeeAttendance::PRESENT) + $count(EmployeeAttendance::HALF) / 2;
        $paid = $worked + $count(EmployeeAttendance::HOLIDAY) + $onLeave;
        // Nobody is paid for the weekly offs of a month in which they were never there.
        $paid += $paid > 0 && $rules['hr_weekly_off_paid'] === '1' ? $count(self::OFF) : 0;
        $unpaid = $monthDays - $paid;
        $rate = $salary / ($rules['hr_day_base'] === '30' ? 30 : $monthDays);
        $byDays = $unpaid > 0 && ($count(self::NOT_EMPLOYED) > 0 || $count(self::TO_COME) > 0 || $unpaid > $paid);
        $amount = $byDays ? min($salary, $paid * $rate) : $salary - $unpaid * $rate;

        return ['paid' => $paid, 'unpaid' => $unpaid, 'rate' => round($rate, 2), 'amount' => round(max(0, $amount)), 'by_days' => $byDays,
            'leave_taken' => $taken, 'leave_paid' => $onLeave, 'leave_left' => $leave - $onLeave];
    }

    /** "26 present, 1 half day, 4 weekly off" */
    public static function inWords(array $counts): string
    {
        return collect(self::WORDS)->filter(fn (string $word, string $state): bool => ($counts[$state] ?? 0) > 0)
            ->map(fn (string $word, string $state): string => $counts[$state].' '.($word === 'half day' && $counts[$state] > 1 ? 'half days' : $word))->implode(', ');
    }

    /** The name of the type of monthly bill that holds the salaries. */
    public static function type(): string
    {
        return ExpenseType::like('Salaries')?->name ?? 'Salaries';
    }

    /**
     * Marks days by hand. An empty status takes the mark away, so that the use of the ERP counts again.
     *
     * @param  array<int, array<string, string>>  $marks  employee id => date => status
     */
    public function mark(array $marks, CarbonImmutable $month, User $user): int
    {
        return DB::transaction(function () use ($marks, $month, $user): int {
            $employees = Employee::query()->whereKey(array_keys($marks))->get();
            $total = 0;

            foreach ($employees as $employee) {
                $done = [];
                foreach ($marks[$employee->id] as $date => $status) {
                    $day = CarbonImmutable::parse($date);
                    if (! $day->isSameMonth($month) || ! $employee->worksOn($day)) {
                        continue;
                    }
                    $row = EmployeeAttendance::query()->where('employee_id', $employee->id)->whereDate('date', $day)->first();
                    if ($status === '') {
                        $row?->delete();
                    } else {
                        ($row ?? new EmployeeAttendance(['employee_id' => $employee->id, 'date' => $day]))->fill(['status' => $status, 'entered_by' => $user->id])->save();
                    }
                    $done[] = $day->format('d M').' '.($status ?: 'mark taken away');
                }
                if ($done !== []) {
                    sort($done);
                    $employee->log('Attendance', "Attendance of {$employee->name}: ".implode(', ', $done).'.');
                    $total += count($done);
                }
            }

            return $total;
        });
    }

    /**
     * Makes one bill for each salary, which waits for the CEO like every monthly expense.
     *
     * @param  array<int, array{seen: float, extra: float, note: ?string}>  $chosen  by employee id
     * @return Collection<int, AccountBill>
     */
    public function send(array $chosen, CarbonImmutable $month, User $user): Collection
    {
        return DB::transaction(function () use ($chosen, $month, $user): Collection {
            // Two people pressing the button at once must not make two bills.
            Employee::query()->whereKey(array_keys($chosen))->orderBy('id')->lockForUpdate()->get();
            $rows = $this->month($month, array_keys($chosen));

            return collect($chosen)->map(fn (array $choice, int $id): AccountBill => $this->sendOne(
                $rows->get($id) ?? $this->refuse('This employee did not work here in '.$month->format('F Y').'.'), $choice, $month, $user))->values();
        });
    }

    private function sendOne(array $row, array $choice, CarbonImmutable $month, User $user): AccountBill
    {
        $name = $row['employee']->name;
        $amount = round($row['amount'] + $choice['extra'], 2);

        match (true) {
            $row['bill'] !== null => $this->refuse("The salary of {$name} is already sent as {$row['bill']->number}."),
            $row['salary'] <= 0 => $this->refuse("Enter the monthly salary of {$name} first."),
            ($row['counts'][self::TO_COME] ?? 0) > 0 => $this->refuse($month->format('F').' is not over. To send the salary of '.$name.' now, mark the days still to come first.'),
            ($row['counts'][self::EMPTY] ?? 0) > 0 => $this->refuse("{$name} has days without an entry in {$month->format('F Y')}. Mark them in the attendance first."),
            round($choice['seen'], 2) !== round($row['amount'], 2) => $this->refuse("The salary of {$name} changed after this page was opened. Please check it again."),
            $choice['extra'] != 0 && blank($choice['note']) => $this->refuse("Write what is added to or taken off the salary of {$name}."),
            $amount <= 0 => $this->refuse("There is nothing to pay to {$name}."),
            default => null,
        };

        $label = $month->format('F Y');
        $date = min(today()->toDateString(), $month->endOfMonth()->toDateString());
        $words = self::inWords($row['counts']).($row['leave_taken'] > 0 ? '. '.formatQuantity($row['leave_paid']).' of '.formatQuantity($row['leave_taken']).' days missed are paid leave' : '');
        $bill = $this->accounts->saveBill(new AccountBill, [
            'kind' => AccountBill::MONTHLY, 'category' => self::type(), 'employee_id' => $row['employee']->id, 'payee_name' => $name,
            'bill_date' => $date, 'due_date' => AccountsService::usualDueDate(now()->parse($date)), 'amount' => $amount,
            'description' => "Salary for {$label}: {$words}.".($choice['extra'] != 0 ? ' '.($choice['extra'] > 0 ? 'Added' : 'Taken off').': '.rupees(abs($choice['extra'])).', '.$choice['note'].'.' : ''),
            'created_by' => $user->id, 'checked_by' => $user->id, 'checked_at' => now(),
        ]);

        $parts = $row['by_days']
            ? [['name' => "Salary for {$label}, ".rupees($row['salary']).' a month', 'quantity' => $row['paid'], 'unit' => 'days', 'rate' => $row['rate'], 'amount' => $row['amount']]]
            : [['name' => "Salary for {$label}", 'amount' => $row['salary']],
                ['name' => 'Days not paid', 'quantity' => $row['unpaid'], 'unit' => 'days', 'rate' => $row['rate'], 'amount' => round($row['amount'] - $row['salary'], 2)]];
        $parts[] = ['name' => $choice['note'] ?: 'Other', 'amount' => $choice['extra']];
        $bill->parts()->createMany(array_values(array_filter($parts, fn (array $part): bool => (float) $part['amount'] !== 0.0)));

        EmployeeSalarySlip::create(['employee_id' => $row['employee']->id, 'month' => $month->startOfMonth(), 'account_bill_id' => $bill->id, 'monthly_salary' => $row['salary'],
            'days' => $row['counts'], 'worked_out' => $row['amount'], 'extra' => $choice['extra'], 'extra_note' => $choice['extra'] != 0 ? $choice['note'] : null]);

        return $bill;
    }

    /** A salary that was entered by hand belongs to this employee. Its amount stays as it is. */
    public function link(Employee $employee, CarbonImmutable $month): AccountBill
    {
        return DB::transaction(function () use ($employee, $month): AccountBill {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            $row = $this->month($month, [$employee->id])->first();
            $bill = $row['same'] ?? $this->refuse("No salary of {$employee->name} was entered by hand in {$month->format('F Y')}.");
            $bill->update(['employee_id' => $employee->id]);
            EmployeeSalarySlip::create(['employee_id' => $employee->id, 'month' => $month->startOfMonth(), 'account_bill_id' => $bill->id, 'monthly_salary' => $row['salary'], 'days' => [], 'worked_out' => $bill->amount]);

            return $bill;
        });
    }

    private static function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['salaries' => $message]);
    }
}
