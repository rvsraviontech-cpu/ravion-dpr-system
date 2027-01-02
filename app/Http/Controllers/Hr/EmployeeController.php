<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDesignation;
use App\Models\Labour;
use App\Models\User;
use App\Services\SalaryService;
use App\Services\TestingEntriesService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The company's own people, with their salary and personal details. */
class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $left = $request->input('show') === 'left';
        $search = trim((string) $request->input('search'));
        $employees = Employee::query()->with(['user', 'department', 'designation', 'salaries'])
            ->when($left, fn ($query) => $query->whereDate('exit_date', '<', today()), fn ($query) => $query->where(fn ($any) => $any->whereNull('exit_date')->orWhereDate('exit_date', '>=', today())))
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->where('name', 'like', "%{$search}%")->orWhere('mobile', 'like', "%{$search}%")))
            ->orderBy('name')->get();

        return view('hr.employees.index', [
            'employees' => $employees,
            'left' => $left,
            'month' => CarbonImmutable::today()->startOfMonth(),
            'logins' => $this->freeLogins()->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        // Most employees have an ERP login already, so what it says is filled in.
        $user = $request->filled('user') ? $this->freeLogins()->find($request->integer('user')) : null;

        return $this->form(new Employee($user ? [
            'user_id' => $user->id, 'name' => $user->name, 'mobile' => $user->mobile, 'email' => $user->email, 'joining_date' => $user->joining_date,
            'department_id' => $user->department_id, 'employee_designation_id' => $user->employee_designation_id,
        ] : []));
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = new Employee(['created_by' => $request->user()->id]);
        $data = $this->validated($request, $employee);
        DB::transaction(function () use ($employee, $data, $request): void {
            $employee->fill($data)->save();
            $this->setSalary($employee, (float) $request->input('salary'), $employee->joining_date->toImmutable()->startOfMonth());
        });

        return redirect()->route('hr.employees.show', $employee)->with('success', "{$employee->name} is added.");
    }

    public function show(Employee $employee, SalaryService $salaries): View
    {
        $month = CarbonImmutable::today()->startOfMonth();

        return view('hr.employees.show', [
            'employee' => $employee->load(['user', 'department', 'designation', 'salaries.creator', 'slips.bill']),
            'month' => $month,
            'now' => $salaries->month($month, [$employee->id])->first(),
            // Labour wages are paid from the attendance of the sites, so nobody should be in both lists.
            'labourer' => $employee->mobile ? Labour::query()->where('mobile', $employee->mobile)->first() : null,
        ]);
    }

    public function edit(Employee $employee): View
    {
        return $this->form($employee->load('salaries'));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $this->validated($request, $employee);
        DB::transaction(function () use ($employee, $data, $request): void {
            $employee->update($data);
            $from = CarbonImmutable::createFromFormat('!Y-m', $request->input('salary_from'));
            if (round((float) $request->input('salary'), 2) !== $employee->load('salaries')->salaryIn($from)) {
                $this->setSalary($employee, (float) $request->input('salary'), $from);
            }
        });

        return redirect()->route('hr.employees.show', $employee)->with('success', "{$employee->name} is saved.");
    }

    /** In testing mode only. Someone who left gets a last working day instead. */
    public function destroy(Request $request, Employee $employee, TestingEntriesService $testing): RedirectResponse
    {
        $testing->deleteEmployee($employee, $request->user());

        return redirect()->route('hr.employees.index')->with('success', "{$employee->name} is deleted.");
    }

    private function setSalary(Employee $employee, float $amount, CarbonImmutable $from): void
    {
        $salary = $employee->salaries()->whereDate('from_month', $from)->first() ?? $employee->salaries()->make(['from_month' => $from]);
        $salary->fill(['amount' => $amount, 'created_by' => auth()->id()])->save();
        $employee->log('Salary', "Salary of {$employee->name} set from {$from->format('F Y')}.");
    }

    /** Logins of people who are not in the list of employees yet. */
    private function freeLogins()
    {
        return User::query()->where('account_status', 'Active')->whereNotIn('id', Employee::query()->whereNotNull('user_id')->select('user_id'))->orderBy('name');
    }

    private function form(Employee $employee): View
    {
        return view('hr.employees.form', [
            'employee' => $employee,
            'logins' => $this->freeLogins()->get(['id', 'name', 'employee_code'])->when($employee->exists && $employee->user, fn ($logins) => $logins->prepend($employee->user)),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'designations' => EmployeeDesignation::query()->orderBy('name')->get(['id', 'name']),
            'salary' => $employee->exists ? $employee->salaryIn(today()->startOfMonth()) : null,
        ]);
    }

    private function validated(Request $request, Employee $employee): array
    {
        $tidy = fn (string $field): ?string => preg_replace('/[\s-]+/', '', (string) $request->input($field)) ?: null;
        $request->merge([
            'aadhaar_number' => $tidy('aadhaar_number'), 'account_number' => $tidy('account_number'), 'upi_id' => $tidy('upi_id') === null ? null : trim((string) $request->input('upi_id')),
            'pan_number' => mb_strtoupper((string) $tidy('pan_number')) ?: null, 'ifsc_code' => mb_strtoupper((string) $tidy('ifsc_code')) ?: null,
        ]);
        $mobile = ['nullable', 'regex:/^\+?[\d\s-]{10,18}$/'];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('employees')->ignore($employee->id)],
            'salary' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'salary_from' => $employee->exists ? ['required', 'date_format:Y-m'] : ['nullable'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'employee_designation_id' => ['nullable', 'exists:employee_designations,id'],
            'joining_date' => ['required', 'date'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
            'mobile' => $mobile,
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(Employee::GENDERS)],
            'blood_group' => ['nullable', Rule::in(Employee::BLOOD_GROUPS)],
            'emergency_name' => ['nullable', 'string', 'max:255'],
            'emergency_mobile' => $mobile,
            'aadhaar_number' => ['nullable', 'digits:12', Rule::unique('employees')->ignore($employee->id)],
            'pan_number' => ['nullable', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/', Rule::unique('employees')->ignore($employee->id)],
            'account_holder' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'regex:/^[0-9A-Za-z]{6,30}$/'],
            'ifsc_code' => ['nullable', 'required_with:account_number', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[A-Za-z][\w.\-]+$/'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Write the name.', 'salary.required' => 'Enter the monthly salary.', 'salary.gt' => 'Enter the monthly salary.', 'joining_date.required' => 'Enter the joining date.',
            'user_id.unique' => 'Another employee already has this login.', 'exit_date.after_or_equal' => 'The last working day cannot be before the joining date.',
            'mobile.regex' => 'A mobile number has 10 digits.', 'emergency_mobile.regex' => 'A mobile number has 10 digits.', 'aadhaar_number.digits' => 'An Aadhaar number has 12 digits.',
            'aadhaar_number.unique' => 'Another employee already has this Aadhaar number.', 'pan_number.unique' => 'Another employee already has this PAN.',
            'pan_number.regex' => 'A PAN has 10 characters, such as ABCDE1234F.', 'ifsc_code.regex' => 'An IFSC has 11 characters, such as HDFC0001234.',
            'ifsc_code.required_with' => 'Enter the IFSC of the bank account.', 'account_number.regex' => 'The account number has only digits and letters.', 'upi_id.regex' => 'A UPI ID looks like name@bank.',
        ]);

        return collect($data)->except(['salary', 'salary_from'])->all();
    }
}
