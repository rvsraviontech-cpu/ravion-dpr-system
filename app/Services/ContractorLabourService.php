<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\AccountBill;
use App\Models\Contractor;
use App\Models\ContractorJob;
use App\Models\ContractorLabourDay;
use App\Models\Labour;
use App\Models\LabourAttendanceDetail;
use App\Models\LabourRate;
use App\Models\WeeklyLabourPaymentAllocation;
use App\Models\WeeklyLabourPaymentRegister;
use App\Models\WeeklyWageSheetDetail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Turns approved attendance into contractor bills: each labourer's days at their own rate, plus overtime. */
class ContractorLabourService
{
    public function __construct(private AccountsService $accounts) {}

    /**
     * Every approved day of a contractor's labour on a project: "labour" holds the days still to bill,
     * "changed" the ones whose attendance was corrected after billing, "paidDirectly" the ones on a
     * Labour Payment Register, and "twice" people marked present at two projects on one day.
     *
     * @return array{labour: Collection, changed: Collection, paidDirectly: Collection, twice: Collection}
     */
    public function attendance(int $contractorId, int $projectId, string $from, string $to): array
    {
        $here = $this->details($from, $to)->where('contractor_id', $contractorId)
            ->whereHas('attendance', fn (Builder $query) => $query->where('project_id', $projectId))
            ->distinct()->pluck('labour_id');

        // The labourer's other projects are needed too, because a person has only one day's wage in a day.
        $details = $this->details($from, $to)->whereIn('labour_id', $here)->with(['attendance', 'attendanceStatus'])->get();
        $labours = Labour::withTrashed()->whereKey($here)->orderBy('full_name')->get()->keyBy('id');
        $rates = LabourRate::query()->whereIn('labour_id', $here)->orderByDesc('starts_on')->get()->groupBy('labour_id');
        $taken = ContractorLabourDay::query()->whereNotNull('active_key')->where('project_id', $projectId)
            ->whereIn('labour_id', $here)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->get()->keyBy('active_key');
        $paidKeys = $this->paidDirectlyKeys($here, $from, $to);

        $open = collect();
        $changed = collect();
        $paidDirectly = collect();
        $twice = collect();

        foreach ($details->groupBy(fn (LabourAttendanceDetail $detail): string => $detail->labour_id.'|'.$detail->attendance->attendance_date->format('Y-m-d')) as $same) {
            $labour = $labours[$same->first()->labour_id];
            $date = $same->first()->attendance->attendance_date->format('Y-m-d');
            $regular = $same->filter(fn (LabourAttendanceDetail $detail): bool => $detail->attendance->attendance_type !== 'additional_work'
                    && (float) $detail->attendanceStatus?->payable_factor > 0)
                ->sortBy(fn (LabourAttendanceDetail $detail): array => [(float) $detail->normal_hours > 0 ? 0 : 1, $detail->labour_attendance_id])->values();
            $mine = $same->filter(fn (LabourAttendanceDetail $detail): bool => $detail->attendance->project_id === $projectId && $detail->contractor_id === $contractorId);

            if ($mine->isEmpty()) {
                continue;
            }

            // Half a day at two sites is one day. A full day at two sites is a mistake, and pays one day.
            $left = 1.0;
            $share = [];
            foreach (($regular->where('normal_hours', '>', 0)->isNotEmpty() ? $regular->where('normal_hours', '>', 0) : $regular)->unique('attendance.project_id') as $detail) {
                $factor = (float) $detail->attendanceStatus->payable_factor;
                if ($factor > $left) {
                    $twice->push($labour->full_name.', '.$same->first()->attendance->attendance_date->format('d M Y'));
                }
                $share[$detail->id] = min($factor, $left);
                $left -= $share[$detail->id];
            }

            $rate = (float) ($rates->get($labour->id)?->first(fn (LabourRate $rate): bool => $rate->starts_on->format('Y-m-d') <= $date)?->day_rate);
            $days = round($mine->sum(fn (LabourAttendanceDetail $detail): float => $share[$detail->id] ?? 0.0), 2);
            $overtime = $mine->filter(fn (LabourAttendanceDetail $detail): bool => (bool) $detail->attendanceStatus?->allows_ot_hours);
            $hours = round((float) $overtime->sum('ot_hours'), 2);
            // The amount entered with the attendance counts. It is empty when the rate was not known that day.
            $overtimeAmount = round($overtime->sum(fn (LabourAttendanceDetail $detail): float => (float) $detail->ot_amount > 0
                ? (float) $detail->ot_amount : (float) $detail->ot_hours * $rate / 8), 2);

            $row = [
                'labour' => $labour, 'date' => $date, 'days' => $days, 'rate' => $rate, 'hours' => $hours, 'overtime' => $overtimeAmount,
                'amount' => round($days * $rate + $overtimeAmount, 2), 'key' => ContractorLabourDay::key($labour->id, $date, $projectId),
            ];

            if ($billed = $taken->pull($row['key'])) {
                if ($billed->account_bill_id && ((float) $billed->days !== $days || (float) $billed->ot_hours !== $hours)) {
                    $changed->push($row + ['billed' => $billed]);
                }
            } elseif ($paidKeys->has($row['key'])) {
                $paidDirectly->push($row);
            } elseif ($days > 0 || $hours > 0 || $overtimeAmount > 0) {
                $open->push($row);
            }
        }

        // Billed, but the attendance was taken away afterwards.
        foreach ($taken->where('contractor_id', $contractorId)->whereNotNull('account_bill_id') as $billed) {
            $changed->push(['labour' => $labours[$billed->labour_id], 'date' => $billed->work_date->format('Y-m-d'), 'days' => 0.0, 'hours' => 0.0, 'billed' => $billed]);
        }

        $people = $open->sortBy('date')->groupBy(fn (array $row): int => $row['labour']->id)->map(fn (Collection $days): array => [
            'id' => $days[0]['labour']->id,
            'name' => $days[0]['labour']->full_name,
            'code' => $days[0]['labour']->labour_code,
            'days' => round($days->sum('days'), 2),
            'hours' => round($days->sum('hours'), 2),
            'wages' => round($days->sum('amount') - $days->sum('overtime'), 2),
            'overtime' => round($days->sum('overtime'), 2),
            'amount' => round($days->sum('amount'), 2),
            'rates' => $days->where('days', '>', 0)->pluck('rate')->unique()->values()->all(),
            'missing' => $days->contains(fn (array $day): bool => $day['rate'] <= 0 && ($day['days'] > 0 || $day['overtime'] <= 0)),
            'rows' => $days->values(),
        ])->sortBy('name')->values();

        return ['labour' => $people, 'changed' => $changed->sortBy('date')->values(), 'paidDirectly' => $paidDirectly, 'twice' => $twice->unique()->values()];
    }

    /** @param array{labour: list<int>, total: float|string, commission_percent?: mixed, adjustment?: mixed, adjustment_reason?: ?string, hold_percent?: mixed} $data */
    public function bill(Contractor $contractor, int $projectId, string $from, string $to, array $data, array $values): AccountBill
    {
        return DB::transaction(function () use ($contractor, $projectId, $from, $to, $data, $values): AccountBill {
            Contractor::query()->whereKey($contractor->id)->lockForUpdate()->first();
            $people = $this->chosen($contractor->id, $projectId, $from, $to, $data['labour']);

            if ($missing = $people->where('missing', true)->pluck('name')->implode(', ')) {
                $this->refuse('labour', "Enter the day rate of {$missing} first.");
            }

            $wages = round($people->sum('wages'), 2);
            $overtime = round($people->sum('overtime'), 2);
            $percent = round((float) ($data['commission_percent'] ?? 0), 2);
            $commission = round(($wages + $overtime) * $percent / 100, 2);
            $adjustment = round((float) ($data['adjustment'] ?? 0), 2);
            $total = round($wages + $overtime + $commission + $adjustment, 2);

            if (abs($total - (float) $data['total']) >= 0.01) {
                $this->refuse('labour', 'The attendance or a rate changed after you opened this page. It now comes to '.rupees($total).'. Please check it and save again.');
            }

            $lines = [
                ['name' => 'Labour, '.$people->count().' '.($people->count() === 1 ? 'person' : 'people'), 'quantity' => $people->sum('days'), 'unit' => 'days', 'amount' => $wages],
                ['name' => 'Overtime', 'quantity' => $people->sum('hours'), 'unit' => 'hours', 'amount' => $overtime],
                ['name' => "Commission, {$percent}%", 'amount' => $commission],
                ['name' => 'Correction: '.($data['adjustment_reason'] ?? ''), 'amount' => $adjustment],
            ];
            $bill = $this->accounts->contractorBill($contractor, $projectId, $lines, (float) ($data['hold_percent'] ?? 0), $values + [
                'category' => 'Labour supplied',
                'description' => 'Labour from '.date('d M Y', strtotime($from)).' to '.date('d M Y', strtotime($to)),
            ]);
            $this->take($people, $contractor->id, $projectId, ['account_bill_id' => $bill->id]);

            return $bill;
        });
    }

    /** Labour working under a fixed or measured contract is present, but the contract already pays for it. */
    public function cover(ContractorJob $job, string $from, string $to, array $labourIds): int
    {
        return DB::transaction(function () use ($job, $from, $to, $labourIds): int {
            $people = $this->chosen($job->contractor_id, $job->project_id, $from, $to, $labourIds);
            $this->take($people, $job->contractor_id, $job->project_id, ['contractor_job_id' => $job->id]);
            AuditHelper::log('Accounts', 'Changed', 'ContractorJob', $job->id, "Labour days from {$from} to {$to} are covered by {$job->name}.", null, ['labour' => $people->pluck('name')->all()]);

            return (int) $people->sum(fn (array $person): int => $person['rows']->count());
        });
    }

    public function uncover(ContractorJob $job, string $from, string $to): int
    {
        $count = ContractorLabourDay::query()->where('contractor_job_id', $job->id)->whereNotNull('active_key')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->update(['active_key' => null]);

        if ($count) {
            AuditHelper::log('Accounts', 'Changed', 'ContractorJob', $job->id, "Labour days from {$from} to {$to} are no longer covered by {$job->name}.");
        }

        return $count;
    }

    public function rateMissing(Labour $labour): bool
    {
        return (float) LabourRate::query()->where('labour_id', $labour->id)->latest('starts_on')->value('day_rate') <= 0;
    }

    /** Days of contractor labour nobody has billed yet, by contractor and project. */
    public function unbilled(?int $contractorId = null): Collection
    {
        // One row per person, project and day first: overtime is often a second entry of the same day.
        $days = DB::table('labour_attendance_details as detail')
            ->join('labour_attendances as attendance', 'attendance.id', '=', 'detail.labour_attendance_id')
            ->join('attendance_statuses as status', 'status.id', '=', 'detail.attendance_status_id')
            ->where('attendance.status', 'approved')->where('attendance.is_active', true)->whereNull('attendance.deleted_at')
            ->where('detail.is_active', true)->whereNull('detail.deleted_at')
            ->where('attendance.attendance_date', '>=', config('accounts.starts_on'))
            ->where(fn ($query) => $query->where('status.payable_factor', '>', 0)->orWhere('detail.ot_hours', '>', 0))
            ->whereNotNull('detail.contractor_id')
            ->when($contractorId, fn ($query) => $query->where('detail.contractor_id', $contractorId))
            ->whereNotExists(fn ($query) => $query->from('contractor_labour_days as day')->whereNotNull('day.active_key')
                ->whereColumn('day.labour_id', 'detail.labour_id')->whereColumn('day.project_id', 'attendance.project_id')
                ->whereRaw('date(day.work_date) = date(attendance.attendance_date)'))
            ->whereNotExists(fn ($query) => $query->from('weekly_labour_payment_details as paid')
                ->join('weekly_labour_payment_registers as register', 'register.id', '=', 'paid.weekly_labour_payment_register_id')
                ->whereColumn('paid.labour_id', 'detail.labour_id')->where('paid.gross_wage', '>', 0)->whereNull('paid.deleted_at')
                ->whereIn('register.status', ['submitted', 'approved', 'paid'])->whereNull('register.deleted_at')
                ->whereColumn('register.week_start_date', '<=', 'attendance.attendance_date')->whereColumn('register.week_end_date', '>=', 'attendance.attendance_date'))
            ->distinct()->select(['detail.contractor_id', 'attendance.project_id', 'detail.labour_id', 'attendance.attendance_date']);

        return DB::query()->fromSub($days, 'open_days')->join('projects', 'projects.id', '=', 'open_days.project_id')
            ->groupBy('open_days.contractor_id', 'open_days.project_id', 'projects.project_name')
            ->orderBy('projects.project_name')
            ->get(['open_days.contractor_id', 'open_days.project_id', 'projects.project_name', DB::raw('count(*) as days'),
                DB::raw('min(open_days.attendance_date) as first_day'), DB::raw('max(open_days.attendance_date) as last_day')]);
    }

    /* ------------------------------------------------------------ The same day is never paid in two ways */

    /** For the Labour Payment Register: a contractor is paid for the contractor's own labour, never the company twice. */
    public static function companyLabourOnly(Collection $details): Collection
    {
        if ($details->isEmpty()) {
            return $details;
        }

        $date = fn (LabourAttendanceDetail $detail): string => $detail->attendance->attendance_date->format('Y-m-d');
        $taken = ContractorLabourDay::query()->whereNotNull('active_key')->whereIn('labour_id', $details->pluck('labour_id')->unique())->pluck('active_key')->flip();

        return $details->reject(fn (LabourAttendanceDetail $detail): bool => ($detail->contractor_id && $date($detail) >= config('accounts.starts_on'))
            || $taken->has(ContractorLabourDay::key($detail->labour_id, $date($detail), $detail->attendance->project_id)))->values();
    }

    /** Names of labourers on the register whose days a contractor has billed since it was calculated. */
    public static function alsoBilled(WeeklyLabourPaymentRegister $register): Collection
    {
        $keys = $register->details()->where('gross_wage', '>', 0)->with(['allocations', 'labour'])->get()
            ->flatMap(fn ($detail) => $detail->allocations->flatMap(fn ($allocation) => collect($allocation->attendance_dates)
                ->mapWithKeys(fn (string $date): array => [ContractorLabourDay::key($detail->labour_id, $date, $allocation->project_id) => $detail->labour?->full_name])));

        return ContractorLabourDay::query()->whereNotNull('active_key')
            ->whereDate('work_date', '>=', $register->week_start_date)->whereDate('work_date', '<=', $register->week_end_date)
            ->pluck('active_key')->map(fn (string $key) => $keys->get($key))->filter()->unique()->values();
    }

    private function paidDirectlyKeys(Collection $labourIds, string $from, string $to): Collection
    {
        $week = fn (Builder $query) => $query->whereDate('week_start_date', '<=', $to)->whereDate('week_end_date', '>=', $from);

        $register = WeeklyLabourPaymentAllocation::query()
            ->whereHas('detail', fn (Builder $query) => $query->whereIn('labour_id', $labourIds)->where('gross_wage', '>', 0)
                ->whereHas('register', fn (Builder $register) => $week($register)->whereIn('status', ['submitted', 'approved', 'paid'])))
            ->with('detail')->get()
            ->flatMap(fn (WeeklyLabourPaymentAllocation $allocation) => collect($allocation->attendance_dates)
                ->map(fn (string $date): string => ContractorLabourDay::key($allocation->detail->labour_id, $date, $allocation->project_id)));

        $sheets = WeeklyWageSheetDetail::query()->whereIn('labour_id', $labourIds)->where('gross_wage', '>', 0)
            ->whereHas('weeklyWageSheet', fn (Builder $sheet) => $week($sheet)->where('status', 'paid'))->with('weeklyWageSheet')->get()
            ->flatMap(fn (WeeklyWageSheetDetail $detail) => collect($detail->weeklyWageSheet->week_start_date->daysUntil($detail->weeklyWageSheet->week_end_date))
                ->map(fn ($date): string => ContractorLabourDay::key($detail->labour_id, $date->format('Y-m-d'), $detail->weeklyWageSheet->project_id)));

        return $register->merge($sheets)->flip();
    }

    /* ------------------------------------------------------------ */

    private function chosen(int $contractorId, int $projectId, string $from, string $to, array $labourIds): Collection
    {
        $people = $this->attendance($contractorId, $projectId, $from, $to)['labour']->whereIn('id', array_map('intval', $labourIds))->values();

        if ($people->isEmpty()) {
            $this->refuse('labour', 'Choose at least one labourer with days to bill.');
        }

        return $people;
    }

    private function take(Collection $people, int $contractorId, int $projectId, array $where): void
    {
        foreach ($people as $person) {
            foreach ($person['rows'] as $row) {
                ContractorLabourDay::create($where + [
                    'contractor_id' => $contractorId, 'project_id' => $projectId, 'labour_id' => $person['id'], 'work_date' => $row['date'],
                    'days' => $row['days'], 'day_rate' => $row['rate'], 'ot_hours' => $row['hours'], 'ot_amount' => $row['overtime'],
                    'amount' => $row['amount'], 'active_key' => $row['key'],
                ]);
            }
        }
    }

    private function details(string $from, string $to): Builder
    {
        return LabourAttendanceDetail::query()->where('is_active', true)
            ->whereHas('attendance', fn (Builder $query) => $query->where('status', 'approved')->where('is_active', true)
                ->whereDate('attendance_date', '>=', $from)->whereDate('attendance_date', '<=', $to));
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
