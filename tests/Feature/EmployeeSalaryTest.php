<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\AccountSetting;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeSalarySlip;
use App\Models\Role;
use App\Models\User;
use App\Models\UserActiveDay;
use App\Services\AccountsService;
use App\Services\SalaryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

class EmployeeSalaryTest extends TestCase
{
    use CreatesSimpleTables;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->travelTo('2027-01-02 10:00');
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token', 'mobile', 'employee_code', 'joining_date'], ['role_id', 'must_change_password', 'department_id', 'employee_designation_id']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'status'], []],
            'departments' => [['name'], []],
            'employee_designations' => [['name'], []],
            'vendors' => [['vendor_name'], ['credit_days']],
            'contractors' => [['contractor_name', 'mobile'], []],
            'labours' => [['full_name', 'mobile', 'wage_basis', 'deleted_at'], ['current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'material_receiveds' => [['receipt_number', 'vendor_name', 'bill_number', 'received_date', 'status'], ['project_id', 'user_id', 'vendor_id']],
            'material_received_charges' => [['name', 'paid_by'], ['material_received_id', 'amount']],
            'weekly_labour_payment_registers' => [['register_number', 'status'], []],
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
        ]);
        DB::table('roles')->insert([['name' => 'Admin'], ['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'PMO'], ['name' => 'Engineer']]);
        $this->accountant = $this->user('Accountant');
        DB::table('audit_logs')->insert([['user_id' => 1, 'created_at' => '2026-12-30 09:00:00'], ['user_id' => 1, 'created_at' => '2026-12-30 18:00:00'], ['user_id' => null, 'created_at' => '2026-12-31 09:00:00']]);
        foreach (['2027_01_02_100000_create_accounts_tables', '2027_01_02_150000_create_contractor_work_tables', '2027_01_02_220000_create_vendor_releases', '2027_01_02_240000_send_every_expense_to_the_ceo',
            '2027_01_03_140000_create_expense_types', '2027_01_03_160000_add_pay_by_and_sites_to_account_bills', '2027_01_03_200000_create_hr_tables'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->actingAs($this->accountant);
    }

    public function test_salary_follows_the_days_of_the_month_and_the_leave(): void
    {
        $rules = AccountSetting::salaryRules();
        $pay = fn (float $salary, array $counts, int $days, float $leave = 1.5, array $change = []): float => SalaryService::workOut($salary, $counts, $days, $change + $rules, $leave)['amount'];

        // The example given to the user: 3 days absent in January on 31,000.
        $this->assertSame(29500.0, $pay(31000, ['Present' => 23, 'Absent' => 3, 'Weekly off' => 5], 31));
        $this->assertSame(31000.0, $pay(31000, ['Present' => 25, 'Half day' => 1, 'Weekly off' => 5], 31));
        $this->assertSame(30500.0, $pay(31000, ['Present' => 23, 'Half day' => 1, 'Absent' => 2, 'Weekly off' => 5], 31, 2));
        $this->assertSame(28000.0, $pay(28000, ['Present' => 24, 'Weekly off' => 4], 28));
        $this->assertSame(10000.0, $pay(31000, ['Present' => 8, 'Weekly off' => 2, 'Not employed' => 21], 31));
        $this->assertSame(0.0, $pay(31000, ['Absent' => 26, 'Weekly off' => 5], 31, 0));
        $this->assertSame(26000.0, $pay(31000, ['Present' => 26, 'Weekly off' => 5], 31, 0, ['hr_weekly_off_paid' => '0']));
        // Divided by 30, a full month of any length is still the full salary.
        $this->assertSame([30000.0, 29000.0, 30000.0, 1000.0], [
            $pay(30000, ['Present' => 31], 31, 0, ['hr_day_base' => '30']), $pay(30000, ['Present' => 30, 'Absent' => 1], 31, 0, ['hr_day_base' => '30']),
            $pay(30000, ['Present' => 28], 28, 0, ['hr_day_base' => '30']), $pay(30000, ['Present' => 1, 'Absent' => 30], 31, 0, ['hr_day_base' => '30']),
        ]);
    }

    public function test_using_the_erp_counts_as_present_and_a_mark_by_hand_counts_first(): void
    {
        $this->assertSame(['2026-12-30'], UserActiveDay::all()->map(fn ($day) => $day->date->toDateString())->all());
        $asha = $this->employee('Asha Rao', 31000, '2026-12-01', $this->user('Engineer'));
        $this->assertSame(['No entry', 'No entry', 'To come', 'To come'], array_column(array_slice($this->days($asha), 0, 4), 'state'));

        // Staying signed in: the second day has no new login, only a page that is opened.
        $this->actingAs($asha->user)->get(route('mobile-app.session'))->assertOk();
        $this->assertSame('No entry', $this->days($asha)['2027-01-02']['state']);
        $this->get(route('hr.employees.index'))->assertForbidden();
        $this->travelTo('2027-01-04 09:30');
        $this->get('/app');
        $this->travelTo('2027-01-04 18:45');
        $this->get('/app');
        $days = $this->days($asha);
        $this->assertSame(['Present', 'Weekly off', 'Present'], [$days['2027-01-02']['state'], $days['2027-01-03']['state'], $days['2027-01-04']['state']]);
        $this->assertSame(['09:30', '18:45'], [$days['2027-01-04']['used']->first_used_at->format('H:i'), $days['2027-01-04']['used']->last_used_at->format('H:i')]);

        $this->actingAs($this->accountant);
        $this->mark([$asha->id => ['2027-01-04' => 'Half day', '2027-01-01' => 'Holiday', '2027-02-01' => 'Present']])->assertSessionHas('success', '2 days are saved.');
        $this->assertSame(['Holiday', 'Half day'], [$this->days($asha)['2027-01-01']['state'], $this->days($asha)['2027-01-04']['state']]);
        $this->mark([$asha->id => ['2027-01-04' => '']]);
        $this->assertSame('Present', $this->days($asha)['2027-01-04']['state']);
        $this->mark([$asha->id => ['2027-01-04' => 'Nonsense']])->assertSessionHasErrors('marks');
        $this->post(route('hr.attendance.store'), ['month' => '2027-01', 'marks' => 'x'])->assertSessionHasErrors('marks');
        $this->get(route('hr.attendance.index'))->assertOk()->assertSee('Asha Rao')->assertSee('used the ERP 09:30 AM to 06:45 PM');
    }

    public function test_leave_not_taken_moves_to_the_next_month_until_the_year_ends(): void
    {
        $asha = $this->employee('Asha Rao', 31000, '2026-12-01');
        $left = fn (string $month): float => app(SalaryService::class)->month(CarbonImmutable::parse($month))[$asha->id]['leave_left'];
        $this->travelTo('2027-03-31 10:00');
        $this->mark([$asha->id => ['2027-01-05' => 'Half day']]);
        $this->mark([$asha->id => ['2027-02-02' => 'Absent', '2027-02-03' => 'Absent', '2027-02-04' => 'Absent']], '2027-02');

        $this->assertSame([1.5, 1.0, 0.0, 1.5], [$left('2026-12-01'), $left('2027-01-01'), $left('2027-02-01'), $left('2027-03-01')]);
        $this->assertSame([1.5, 15.0], [$left('2028-01-01'), $left('2027-12-01')]);
        $this->rules(['hr_leave_carried' => 'always']);
        $this->assertSame(16.5, $left('2028-01-01'));
        $this->rules(['hr_leave_carried' => 'no', 'hr_paid_leave' => '2']);
        $this->assertSame(2.0, $left('2027-03-01'));
        $this->patch(route('hr.rules.update'), ['hr_paid_leave' => '1.3'])->assertSessionHasErrors('hr_paid_leave');
    }

    public function test_chosen_salaries_go_to_the_ceo_from_monthly_expenses(): void
    {
        $asha = $this->employee('Asha Rao', 31000, '2026-12-01');
        $vikram = $this->employee('Vikram Singh', 62000, '2027-01-25');
        $this->mark([$asha->id => $this->all('2027-01', 1, 29, ['05', '06', '07'])]);
        $this->mark([$vikram->id => $this->all('2027-01', 25, 30)]);
        $this->send([$asha->id => 29500])->assertSessionHasErrors('salaries');

        $this->travelTo('2027-02-01 11:00');
        $this->send([$asha->id => 29500])->assertSessionHasErrors('salaries');
        $this->assertSame(0, AccountBill::count());
        $this->mark([$asha->id => ['2027-01-30' => 'Present']]);
        $page = $this->get(route('accounts.monthly.index', ['month' => '2027-01', 'topic' => 'Salaries']));
        // 31 January is a Sunday, so nothing is open.
        $page->assertOk()->assertSee('Asha Rao')->assertSee('1.5 paid leave used')->assertSee('Vikram Singh')->assertSee('₹29,500.00')->assertSee('₹14,000.00')->assertDontSee('no entry');

        $this->send([$asha->id => 29500, $vikram->id => 13000])->assertSessionHasErrors('salaries');
        $this->send([$asha->id => 29500], ['extra' => [$asha->id => -2000]])->assertSessionHasErrors('salaries');
        $this->assertSame(0, AccountBill::count());
        $this->send([$asha->id => 29500, $vikram->id => 14000], ['extra' => [$asha->id => -2000], 'note' => [$asha->id => 'Advance']])->assertSessionHas('success', '2 salaries, ₹41,500.00, sent to the CEO for approval.');

        [$first, $second] = AccountBill::orderBy('id')->get()->all();
        $this->assertSame(['Monthly expense', 'Salaries', 'Asha Rao', '2027-01-31', 27500.0, 'Waiting'], [$first->kind, $first->category, $first->payee_name, $first->bill_date->toDateString(), (float) $first->amount, $first->approval]);
        $this->assertStringContainsString('1.5 of 3 days missed are paid leave', $first->description);
        $this->assertSame([[31000.0, -1500.0, -2000.0], [14000.0]], [$first->parts->map(fn ($part) => (float) $part->amount)->all(), $second->parts->map(fn ($part) => (float) $part->amount)->all()]);
        $this->assertSame("employee-{$asha->id}", $first->payee_key);
        $this->get(route('accounts.bills.edit', $first))->assertStatus(422);
        $this->get(route('accounts.bills.show', $first))->assertOk()->assertSee('Advance');

        // Not twice, and a correction after it was sent is shown.
        $this->send([$asha->id => 29500])->assertSessionHasErrors('salaries');
        $this->mark([$asha->id => ['2027-01-07' => 'Present']], '2027-01');
        $this->get(route('accounts.monthly.index', ['month' => '2027-01', 'topic' => 'Salaries']))->assertSee('changed after this was sent')->assertSee('₹30,500.00');
        $this->patch(route('accounts.bills.cancel', $first), ['reason' => 'Attendance corrected'])->assertSessionHas('success');
        $this->send([$asha->id => 30500])->assertSessionHas('success');

        // The CEO approves, and the bank details are shown when it is paid.
        $ceo = $this->user('CEO');
        $this->actingAs($ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('Salary for January 2027');
        app(AccountsService::class)->approve($second, $ceo);
        $vikram->update(['upi_id' => 'vikram@okbank']);
        $this->actingAs($this->accountant)->get(route('accounts.payments.create', ['bill' => $second->id]))->assertOk()->assertSee('vikram@okbank');
        $this->get(route('hr.employees.show', $asha))->assertOk()->assertSee('Cancelled');
        $this->get(route('accounts.balances'))->assertOk()->assertSee('Staff');
    }

    public function test_a_salary_entered_by_hand_is_linked_instead_of_paid_twice(): void
    {
        $asha = $this->employee('Asha Rao', 25000, '2026-12-01');
        $bill = app(AccountsService::class)->saveBill(new AccountBill, ['kind' => 'Monthly expense', 'category' => 'Salaries', 'payee_name' => 'asha rao', 'bill_date' => '2027-01-02', 'due_date' => '2027-01-09', 'amount' => 25000]);
        $this->get(route('accounts.monthly.index', ['topic' => 'Salaries']))->assertOk()->assertSee('Already entered as')->assertSee('It is this salary')->assertSee('Salaries entered without an employee');
        $this->post(route('hr.salaries.link', $asha), ['month' => '2027-01'])->assertSessionHas('success');
        $this->assertSame([$asha->id, 25000.0], [$bill->fresh()->employee_id, (float) $bill->fresh()->amount]);
        $this->assertSame(1, EmployeeSalarySlip::count());
        $this->get(route('accounts.monthly.index', ['topic' => 'Salaries']))->assertDontSee('Already entered as')->assertDontSee('changed after this was sent')->assertDontSee('Salaries entered without an employee');
        $this->post(route('hr.salaries.link', $asha), ['month' => '2027-01'])->assertSessionHasErrors('salaries');

        // Nobody adds another one by hand.
        $this->post(route('accounts.monthly.add'), ['month' => '2027-01', 'topic' => 'Salaries', 'bill_date' => '2027-01-02', 'rows' => [['name' => 'Ravi', 'amount' => 100]]])->assertSessionHasErrors('topic');
        $this->post(route('accounts.bills.store'), ['kind' => 'Monthly expense', 'expense_type' => 'Salaries', 'payee_name' => 'Ravi', 'amount' => 100, 'bill_date' => '2027-01-02'])->assertSessionHasErrors('expense_type');
    }

    public function test_employees_are_added_changed_and_kept_private(): void
    {
        $login = $this->user('Engineer', ['name' => 'Meena Kumari', 'mobile' => '9000000001', 'employee_code' => 'RVS-0007']);
        DB::table('labours')->insert(['full_name' => 'Meena K', 'mobile' => '9000000001']);
        $this->get(route('hr.employees.index'))->assertOk()->assertSee('+ Meena Kumari');
        $this->get(route('hr.employees.create', ['user' => $login->id]))->assertOk()->assertSee('9000000001');

        $form = ['name' => 'Meena Kumari', 'user_id' => $login->id, 'salary' => 20000, 'joining_date' => '2026-11-15', 'mobile' => '9000000001', 'aadhaar_number' => '1234 5678 9012', 'pan_number' => 'abcde1234f'];
        $this->post(route('hr.employees.store'), ['salary' => 0] + $form)->assertSessionHasErrors('salary');
        $this->post(route('hr.employees.store'), $form)->assertSessionHasNoErrors();
        $employee = Employee::sole();
        $this->assertSame(['RVS-0007', '123456789012', 'ABCDE1234F'], [$employee->code, $employee->aadhaar_number, $employee->pan_number]);
        $this->get(route('hr.employees.show', $employee))->assertOk()->assertSee('XXXX XXXX 9012')->assertDontSee('123456789012')->assertSee('Labour Master');
        $this->post(route('hr.employees.store'), $form)->assertSessionHasErrors('user_id');

        // A raise counts from its month. Older months keep the old salary.
        $this->get(route('hr.employees.edit', $employee))->assertOk();
        $this->put(route('hr.employees.update', $employee), ['salary' => 24000, 'salary_from' => '2027-01', 'exit_date' => '2027-01-31'] + $form)->assertSessionHasNoErrors();
        $in = fn (string $month): float => $employee->fresh()->salaryIn(CarbonImmutable::parse($month));
        $this->assertSame([20000.0, 20000.0, 24000.0], [$in('2026-11-01'), $in('2026-12-01'), $in('2027-01-01')]);
        $this->assertCount(0, app(SalaryService::class)->month(CarbonImmutable::parse('2027-02-01')));

        // The Audit Trail names what was changed, without the private values.
        $log = AuditLog::where('module', 'HR')->get();
        $this->assertStringContainsString('exit date', $log->pluck('description')->implode(' '));
        $this->assertStringNotContainsString('24000', $log->toJson());
        $this->assertStringNotContainsString('9012', $log->toJson());

        foreach (['PMO', 'Engineer'] as $role) {
            $this->actingAs($this->user($role));
            foreach ([route('hr.employees.index'), route('hr.employees.show', $employee), route('hr.attendance.index'), route('hr.rules.edit'), route('accounts.monthly.index')] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->user('CEO'))->get(route('hr.employees.show', $employee))->assertOk();
        $this->get(route('hr.employees.edit', $employee))->assertForbidden();
        $this->post(route('hr.salaries.store'), [])->assertForbidden();
    }

    public function test_in_testing_mode_salaries_and_employees_can_be_changed_and_deleted(): void
    {
        config(['accounts.testing_mode' => true]);
        $asha = $this->employee('Asha Rao', 31000, '2027-01-01', $this->user('Engineer'));
        $this->travelTo('2027-01-31 10:00');
        $this->mark([$asha->id => $this->all('2027-01', 1, 31)]);
        $this->send([$asha->id => 31000])->assertSessionHasNoErrors();
        $bill = AccountBill::sole();
        app(AccountsService::class)->approve($bill, $this->user('CEO'));
        $this->post(route('accounts.payments.store'), ['amounts' => [$bill->id => 31000], 'paid_on' => '2027-01-31', 'method' => 'Cash', 'money_account_id' => 1])->assertSessionHas('success');
        $this->get(route('accounts.monthly.index', ['topic' => 'Salaries']))->assertOk()->assertSee(route('accounts.bills.destroy', $bill));

        $save = fn (array $values) => $this->put(route('accounts.bills.update', $bill), $values + ['amount' => 30000, 'bill_date' => '2027-01-31', 'due_date' => '2027-02-05']);
        $save(['bill_date' => '2026-12-31'])->assertSessionHasErrors('bill_date');
        $save([])->assertSessionHasNoErrors();
        $slip = EmployeeSalarySlip::sole();
        $this->assertEquals([30000, 30000, -1000, 'Corrected by hand'], [$bill->fresh()->amount, $bill->fresh()->paid_amount, $slip->extra, $slip->extra_note]);
        $this->get(route('accounts.monthly.index', ['topic' => 'Salaries']))->assertOk()->assertSee('Taken off');

        // The attendance stays, so the salary can be sent again.
        $this->delete(route('accounts.bills.destroy', $bill))->assertSessionHas('success');
        $this->assertSame([0, 0], [AccountBill::count(), EmployeeSalarySlip::count()]);
        $this->send([$asha->id => 31000])->assertSessionHasNoErrors();

        // A salary that was only linked stays as a bill.
        $linked = AccountBill::create(['kind' => 'Monthly expense', 'category' => 'Salaries', 'employee_id' => $asha->id, 'payee_name' => 'Asha Rao', 'amount' => 5000, 'bill_date' => '2026-12-31', 'due_date' => '2027-01-07']);
        EmployeeSalarySlip::create(['employee_id' => $asha->id, 'month' => '2026-12-01', 'account_bill_id' => $linked->id, 'monthly_salary' => 5000, 'days' => [], 'worked_out' => 5000, 'extra' => 0]);

        $this->get(route('hr.employees.index'))->assertOk()->assertSee('testing-delete');
        $this->get(route('hr.employees.show', $asha))->assertOk()->assertSee('testing-delete');
        $this->actingAs($this->user('CEO'))->delete(route('hr.employees.destroy', $asha))->assertForbidden();
        $this->actingAs($this->accountant)->delete(route('hr.employees.destroy', $asha))->assertRedirect(route('hr.employees.index'));
        $this->assertSame([0, 0, 0, null], [Employee::count(), DB::table('employee_attendances')->count(), DB::table('employee_salaries')->count(), AccountBill::sole()->employee_id]);
        $this->assertNotNull($asha->user->fresh());
        $this->assertStringNotContainsString('31000', AuditLog::where('module', 'HR')->where('action', 'Deleted')->get()->toJson());
    }


    /* ------------------------------------------------------------ Helpers */

    private function user(string $role, array $values = []): User
    {
        $user = new User();
        $user->forceFill($values + ['name' => $role, 'email' => uniqid().'@example.test', 'password' => 'x', 'account_status' => 'Active', 'must_change_password' => false, 'role_id' => Role::where('name', $role)->value('id')])->save();

        return $user;
    }

    private function employee(string $name, float $salary, string $joined, ?User $user = null): Employee
    {
        $employee = Employee::create(['name' => $name, 'joining_date' => $joined, 'user_id' => $user?->id]);
        $employee->salaries()->create(['from_month' => CarbonImmutable::parse($joined)->startOfMonth(), 'amount' => $salary]);

        return $employee;
    }

    private function days(Employee $employee): array
    {
        return app(SalaryService::class)->month(CarbonImmutable::parse('2027-01-01'))[$employee->id]['days'];
    }

    /** Every day but Sundays. */
    private function all(string $month, int $from, int $to, array $absent = []): array
    {
        return collect(range($from, $to))->map(fn (int $day): CarbonImmutable => CarbonImmutable::parse($month.'-'.$day))->reject->isSunday()
            ->mapWithKeys(fn (CarbonImmutable $day): array => [$day->toDateString() => in_array($day->format('d'), $absent, true) ? 'Absent' : 'Present'])->all();
    }

    private function mark(array $marks, string $month = '2027-01'): TestResponse
    {
        return $this->post(route('hr.attendance.store'), ['month' => $month, 'marks' => json_encode($marks)]);
    }

    private function rules(array $change): void
    {
        $this->patch(route('hr.rules.update'), $change + AccountSetting::salaryRules())->assertSessionHasNoErrors();
    }

    private function send(array $seen, array $more = []): TestResponse
    {
        return $this->post(route('hr.salaries.store'), ['month' => '2027-01', 'employees' => array_keys($seen), 'seen' => $seen] + $more);
    }
}
