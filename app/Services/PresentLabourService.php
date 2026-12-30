<?php

namespace App\Services;

use App\Models\LabourAttendance;
use App\Models\LabourAttendanceDetail;
use App\Models\WorkDoneItemLabour;
use Illuminate\Support\Collection;

/**
 * Who was at a site on a day, for choosing the labour of each Work Done activity.
 *
 * Every attendance sheet of the day counts, Additional Work included, and so does a sheet
 * that still waits for approval: the engineer's report must not wait for it. A rejected
 * sheet does not count until it is corrected. No wage or overtime amounts leave this class.
 */
class PresentLabourService
{
    /** @return Collection<int, array{id: int, name: string, code: string, type: string, contractor: ?string, contractor_id: ?int, labour_group_id: ?int, note: ?string}> keyed by labour id */
    public function on(int $projectId, string $date): Collection
    {
        return LabourAttendanceDetail::query()
            ->where('is_active', true)
            ->whereIn('labour_attendance_id', $this->sheets($projectId, $date)->where('status', '!=', 'rejected')->select('id'))
            ->whereHas('attendanceStatus', fn ($status) => $status->where('counts_as_present', true))
            ->with([
                'attendance',
                'attendanceStatus',
                'contractor',
                'designationRole',
                'labour' => fn ($labour) => $labour->withTrashed(),
                'labour.labourGroup',
            ])
            ->get()
            ->filter(fn (LabourAttendanceDetail $detail): bool => $detail->labour !== null)
            ->groupBy('labour_id')
            ->map(function (Collection $details): array {
                $detail = $details->first();
                $labour = $detail->labour;

                return [
                    'id' => (int) $labour->id,
                    'name' => $labour->full_name,
                    'code' => $labour->labour_code,
                    'type' => $detail->designationRole?->name ?? $labour->labourGroup?->name ?? 'Other labour',
                    'contractor' => $detail->contractor?->contractor_name,
                    'contractor_id' => $detail->contractor_id,
                    'labour_group_id' => $labour->labour_group_id,
                    'note' => $details->map(fn (LabourAttendanceDetail $row): ?string => $this->note($row))
                        ->filter()->unique()->implode(', ') ?: null,
                ];
            })
            ->sortBy([['type', 'asc'], ['name', 'asc']])
            ->keyBy('id');
    }

    /** "none", "rejected", "waiting" or "approved": how far the attendance of the day has come. */
    public function attendanceState(int $projectId, string $date): string
    {
        $statuses = $this->sheets($projectId, $date)->pluck('status');
        $counted = $statuses->reject(fn (string $status): bool => $status === 'rejected');

        return match (true) {
            $statuses->isEmpty() => 'none',
            $counted->isEmpty() => 'rejected',
            $counted->every(fn (string $status): bool => $status === 'approved') => 'approved',
            default => 'waiting',
        };
    }

    /**
     * The other saved work of the day for each labourer.
     *
     * @return Collection<int, list<string>> activity names keyed by labour id
     */
    public function savedWork(int $projectId, string $date, ?int $exceptHeaderId = null): Collection
    {
        return WorkDoneItemLabour::query()
            ->whereNotNull('labour_id')
            ->whereHas('workDoneItem.header', fn ($header) => $header
                ->where('project_id', $projectId)
                ->whereDate('work_date', $date)
                ->when($exceptHeaderId, fn ($query) => $query->whereKeyNot($exceptHeaderId)))
            ->with(['workDoneItem.bibleOperation', 'workDoneItem.workActivity', 'workDoneItem.activityMapping', 'workDoneItem.activity'])
            ->get()
            ->groupBy('labour_id')
            ->map(fn (Collection $rows): array => $rows
                ->map(fn (WorkDoneItemLabour $row): string => $row->workDoneItem->activity_name ?? 'Other work')
                ->unique()->values()->all());
    }

    private function sheets(int $projectId, string $date)
    {
        return LabourAttendance::query()->active()->forProject($projectId)->forDate($date);
    }

    private function note(LabourAttendanceDetail $detail): ?string
    {
        $status = $detail->attendanceStatus;

        return collect([
            in_array($status->code, ['P', 'PRESENT'], true) ? null : $status->name,
            $detail->attendance->display_work_session,
        ])->filter()->implode(' · ') ?: null;
    }
}
