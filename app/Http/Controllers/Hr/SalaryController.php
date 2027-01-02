<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\SalaryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Sends the chosen salaries of a month to the CEO. They are shown under Salaries in Monthly Expenses. */
class SalaryController extends Controller
{
    public function link(Request $request, Employee $employee, SalaryService $salaries): RedirectResponse
    {
        $bill = $salaries->link($employee, EmployeeAttendanceController::month($request));

        return back()->with('success', "{$bill->number} is the salary of {$employee->name} now.");
    }

    public function store(Request $request, SalaryService $salaries): RedirectResponse
    {
        $month = EmployeeAttendanceController::month($request);
        $data = $request->validate([
            'month' => ['required'],
            'employees' => ['required', 'array'], 'employees.*' => ['integer', 'distinct'],
            'seen' => ['required', 'array'], 'seen.*' => ['numeric'],
            'extra' => ['nullable', 'array'], 'extra.*' => ['nullable', 'numeric', 'decimal:0,2', 'between:-9999999,9999999'],
            'note' => ['nullable', 'array'], 'note.*' => ['nullable', 'string', 'max:200'],
        ], ['employees.required' => 'Choose the employees.']);

        $bills = $salaries->send(collect($data['employees'])->mapWithKeys(fn ($id): array => [(int) $id => [
            'seen' => (float) ($data['seen'][$id] ?? -1), 'extra' => round((float) ($data['extra'][$id] ?? 0), 2), 'note' => trim((string) ($data['note'][$id] ?? '')) ?: null,
        ]])->all(), $month, $request->user());

        return redirect()->route('accounts.monthly.index', ['month' => $month->format('Y-m'), 'topic' => SalaryService::type()])
            ->with('success', $bills->count().' '.($bills->count() === 1 ? 'salary' : 'salaries').', '.rupees($bills->sum('amount')).', sent to the CEO for approval.');
    }
}
