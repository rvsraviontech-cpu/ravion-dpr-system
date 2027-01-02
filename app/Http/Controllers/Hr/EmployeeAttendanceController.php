<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AccountSetting;
use App\Models\EmployeeAttendance;
use App\Services\SalaryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** One month, a row for each employee and a column for each day. */
class EmployeeAttendanceController extends Controller
{
    public function __construct(private SalaryService $salaries) {}

    public function index(Request $request): View
    {
        $month = self::month($request);

        return view('hr.attendance', [
            'month' => $month,
            'rows' => $this->salaries->month($month),
            'keptFrom' => ($date = AccountSetting::salaryRules()['hr_use_kept_from']) ? CarbonImmutable::parse($date) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $month = self::month($request);
        $marks = json_decode((string) $request->input('marks'), true);

        foreach (is_array($marks) ? $marks : [null] as $days) {
            foreach (is_array($days) ? $days : [0 => null] as $date => $status) {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || ($status !== '' && ! isset(EmployeeAttendance::STATUSES[$status ?? '-']))) {
                    throw ValidationException::withMessages(['marks' => 'These days could not be read. Please mark them again.']);
                }
            }
        }
        $count = $this->salaries->mark($marks, $month, $request->user());

        return back()->with('success', $count.' '.($count === 1 ? 'day is' : 'days are').' saved.');
    }

    public static function month(Request $request): CarbonImmutable
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? null;

        return $month ? CarbonImmutable::createFromFormat('!Y-m', $month) : CarbonImmutable::today()->startOfMonth();
    }
}
