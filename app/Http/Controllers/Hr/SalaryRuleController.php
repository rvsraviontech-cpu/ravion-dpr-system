<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AccountSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** One day's salary, the weekly off and paid leave. */
class SalaryRuleController extends Controller
{
    public const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function edit(): View
    {
        return view('hr.rules', ['rules' => AccountSetting::salaryRules(), 'weekdays' => self::WEEKDAYS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hr_day_base' => ['required', Rule::in(['30', 'month'])],
            'hr_weekly_off' => ['nullable', 'integer', 'between:0,6'],
            'hr_weekly_off_paid' => ['required', 'boolean'],
            'hr_paid_leave' => ['required', 'numeric', 'multiple_of:0.5', 'between:0,31'],
            'hr_leave_carried' => ['required', Rule::in(['year', 'always', 'no'])],
        ], ['hr_paid_leave.multiple_of' => 'Write whole or half days, such as 1.5.']);
        DB::transaction(function () use ($data): void {
            foreach ($data as $name => $value) {
                AccountSetting::query()->firstOrNew(['name' => $name])->fill(['value' => (string) $value])->save();
            }
        });

        return back()->with('success', 'Saved. Salaries that are already sent to the CEO stay as they are.');
    }
}
