<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\ContractorJob;
use App\Models\ContractorLabourDay;
use App\Models\ContractType;
use App\Models\Labour;
use App\Models\LabourRate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WeeklyLabourPaymentRegister;
use App\Services\ContractorLabourService;
use App\Services\ProjectCostService;
use App\Services\WeeklyLabourPaymentCalculationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

class ContractorBillsTest extends TestCase
{
    use CreatesSimpleTables;

    private User $accountant;

    private User $ceo;

    private User $pmo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        Carbon::setTestNow('2027-01-12 10:00');
        $products = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
            'projects' => [['project_name', 'project_code', 'status'], ['contract_value']],
            'project_user' => [[], ['project_id', 'user_id']],
            'vendors' => [['vendor_name'], ['credit_days']],
            'contractors' => [['contractor_name', 'mobile'], []],
            'labour_groups' => [['name'], ['sort_order']],
            'labours' => [['labour_code', 'full_name', 'wage_basis', 'ot_calculation_type', 'deleted_at'], ['contractor_id', 'labour_group_id', 'designation_role_id', 'labour_category_id', 'current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'current_ot_rate', 'ot_multiplier', 'normal_shift_hours', 'updated_by']],
            'attendance_statuses' => [['code', 'name', 'short_name'], ['payable_factor', 'counts_as_present', 'counts_as_absent', 'allows_normal_hours', 'allows_ot_hours']],
            'labour_attendances' => [['attendance_date', 'attendance_type', 'work_session_name', 'status', 'deleted_at'], ['project_id']],
            'labour_attendance_details' => [['attendance_source', 'deleted_at'], ['labour_attendance_id', 'labour_id', 'contractor_id', 'attendance_status_id', 'normal_hours', 'ot_hours', 'ot_amount']],
            'weekly_labour_payment_registers' => [['register_number', 'week_start_date', 'week_end_date', 'status', 'generated_at', 'submitted_at', 'approved_at', 'rejected_at', 'paid_at', 'rejection_reason', 'payment_date', 'payment_method', 'payment_reference', 'remarks', 'deleted_at'], ['total_labours', 'total_full_days', 'total_half_days', 'total_payable_days', 'total_normal_wages', 'total_ot_hours', 'total_ot_wages', 'total_additions', 'total_deductions', 'gross_wages', 'net_payable', 'generated_by', 'submitted_by', 'approved_by', 'rejected_by', 'paid_by']],
            'weekly_labour_payment_details' => [['wage_basis', 'adjustment_reason', 'remarks', 'deleted_at'], ['weekly_labour_payment_register_id', 'labour_id', 'labour_group_id', 'designation_role_id', 'labour_category_id', 'contractor_id', 'full_days', 'half_days', 'payable_days', 'absent_days', 'leave_days', 'weekly_off_days', 'holiday_days', 'normal_hours', 'ot_hours', 'daily_wage_rate', 'standard_hours_per_day', 'ot_hourly_rate', 'normal_wage', 'ot_wage', 'gross_wage', 'additions', 'deductions', 'net_payable']],
            'weekly_labour_payment_allocations' => [['project_name', 'project_code', 'attendance_dates', 'deleted_at'], ['weekly_labour_payment_detail_id', 'project_id', 'full_days', 'half_days', 'payable_days', 'normal_hours', 'ot_hours', 'normal_wage', 'ot_wage', 'total_wage']],
            'weekly_wage_sheets' => [['week_start_date', 'week_end_date', 'status', 'deleted_at'], ['project_id']],
            'weekly_wage_sheet_details' => [['deleted_at'], ['weekly_wage_sheet_id', 'labour_id', 'gross_wage']],
            'work_done_headers' => [['work_date', 'status'], ['project_id']],
            'work_done_items' => [['unit'], ['work_done_header_id', 'contractor_id', 'bible_operation_id', 'work_activity_id', 'activity_mapping_id', 'activity_id', 'quantity_completed', 'sort_order']],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'vendor_name', 'bill_number', 'received_date', 'status', 'accountant_verification_status'], ['project_id', 'user_id', 'vendor_id', 'subtotal', 'tax_amount', 'other_charges', 'grand_total']],
            'material_received_items' => [[], ['material_received_id', ...$products, 'accepted_quantity', 'rate', 'line_amount', 'sort_order']],
            'material_received_charges' => [['name', 'paid_to', 'paid_by'], ['material_received_id', 'paid_separately', 'amount', 'tax_percent', 'tax_amount']],
            'material_dispatches' => [['dispatch_number', 'source_type', 'dispatch_date', 'status'], ['project_id', 'source_project_id']],
            'material_dispatch_items' => [['product_name'], ['material_dispatch_id', ...$products, 'accepted_quantity', 'sort_order']],
            'project_floors' => [['name'], ['project_id', 'project_block_id', 'sequence']],
            'project_blocks' => [['name'], ['project_id']],
            'client_payment_contracts' => [['status'], ['project_id', 'agreed_amount', 'approved_variations']],
        ]);
        DB::table('roles')->insert([['name' => 'Admin'], ['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'PMO'], ['name' => 'Engineer']]);
        DB::table('projects')->insert([['project_name' => 'Lotus Villas', 'status' => 'Active', 'contract_value' => 1000000], ['project_name' => 'Green Heights', 'status' => 'Active', 'contract_value' => null]]);
        DB::table('contractors')->insert([['contractor_name' => 'Ramesh Labour'], ['contractor_name' => 'Khan Plastering']]);
        DB::table('labours')->insert([
            ['full_name' => 'Mahesh', 'contractor_id' => 1, 'wage_basis' => 'daily', 'current_daily_rate' => 800],
            ['full_name' => 'Suresh', 'contractor_id' => 1, 'wage_basis' => 'contractor_managed', 'current_daily_rate' => null],
            ['full_name' => 'Anil', 'contractor_id' => null, 'wage_basis' => 'daily', 'current_daily_rate' => 600],
        ]);
        DB::table('attendance_statuses')->insert([
            ['code' => 'P', 'payable_factor' => 1, 'counts_as_present' => 1, 'counts_as_absent' => 0, 'allows_normal_hours' => 1, 'allows_ot_hours' => 1],
            ['code' => 'HD', 'payable_factor' => .5, 'counts_as_present' => 1, 'counts_as_absent' => 0, 'allows_normal_hours' => 1, 'allows_ot_hours' => 1],
            ['code' => 'A', 'payable_factor' => 0, 'counts_as_present' => 0, 'counts_as_absent' => 1, 'allows_normal_hours' => 0, 'allows_ot_hours' => 0],
        ]);
        (require database_path('migrations/2027_01_02_100000_create_accounts_tables.php'))->up();
        (require database_path('migrations/2027_01_02_150000_create_contractor_work_tables.php'))->up();
        (require database_path('migrations/2027_01_02_200000_create_contract_types.php'))->up();
        (require database_path('migrations/2027_01_02_220000_create_vendor_releases.php'))->up();
        (require database_path('migrations/2027_01_02_240000_send_every_expense_to_the_ceo.php'))->up();
        (require database_path('migrations/2027_01_03_160000_add_pay_by_and_sites_to_account_bills.php'))->up();
        DB::table('project_floors')->insert([['name' => 'Parking', 'project_id' => 1, 'project_block_id' => null, 'sequence' => 1], ['name' => 'First', 'project_id' => 1, 'project_block_id' => null, 'sequence' => 2]]);
        foreach (['approve', 'reject', 'submit', 'view', 'mark_paid'] as $action) {
            $permission = Permission::create(['name' => "weekly_labour_payments.{$action}", 'is_active' => true]);
            $permission->roles()->attach(Role::whereIn('name', ['CEO', 'Accountant'])->pluck('id'));
        }
        $this->accountant = $this->user('Accountant');
        $this->ceo = $this->user('CEO');
        $this->pmo = $this->user('PMO');
        Storage::fake('local');
        $this->actingAs($this->accountant);
    }

    public function test_a_labour_bill_counts_each_day_once_at_the_rate_of_that_day(): void
    {
        $this->present(1, '2027-01-04');
        $this->present(1, '2027-01-05', 'HD', ot: 2);
        $this->present(1, '2027-01-08');
        $this->present(2, '2027-01-04');
        $this->present(1, '2027-01-09', status: 'submitted');
        $this->present(1, '2027-01-06', 'A');

        // A raise from the 8th leaves the earlier days as they were.
        $mahesh = Labour::find(1);
        $mahesh->rateStartsOn = '2027-01-08';
        $mahesh->update(['current_daily_rate' => 900]);
        $this->assertEquals([800, 900], LabourRate::where('labour_id', 1)->orderBy('starts_on')->pluck('day_rate')->map(fn ($rate) => (float) $rate)->all());

        $page = $this->get(route('accounts.contractors.attendance', [1, 'project_id' => 1]))->assertOk()->assertSee('Mahesh')->assertSee('Rate missing');
        $this->assertSame(['2027-01-04', '2027-01-08'], [$page['from'], $page['to']]);
        // 800 + 400 + 2 hours at 100 + 900
        $person = $page['labour']->firstWhere('id', 1);
        $this->assertEquals([2.5, 2100.0, 200.0, 2300.0], [$person['days'], $person['wages'], $person['overtime'], $person['amount']]);

        // Without a rate nobody can be billed. Once entered, it is in Labour Master as well.
        $this->bill([1, 2], 2300)->assertSessionHasErrors('labour');
        $this->patch(route('accounts.contractors.rates', 1), ['rates' => [2 => 700, 1 => 5]])->assertSessionHas('success');
        $this->assertEquals([900, 700], Labour::orderBy('id')->take(2)->pluck('current_daily_rate')->map(fn ($rate) => (float) $rate)->all());

        // The total on the screen has to be the one saved: 3,000 + 10% - 100
        $this->bill([1, 2], 9999, ['commission_percent' => 10])->assertSessionHasErrors('labour');
        $this->bill([1, 2], 3200, ['commission_percent' => 10, 'adjustment' => -100])->assertSessionHasErrors('adjustment_reason');
        $this->bill([1, 2], 3200, ['commission_percent' => 10, 'adjustment' => -100, 'adjustment_reason' => 'Left early', 'hold_percent' => 10])->assertSessionHas('success');
        $bill = AccountBill::sole();
        $this->assertEquals([3200, 320, 2880, 0, 'Waiting', 1], [(float) $bill->amount, (float) $bill->held_amount, $bill->due_now, $bill->payable_now, $bill->approval, $bill->project_id]);
        $this->assertEquals([2800, 200, 300, -100], $bill->parts->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('How it was worked out')->assertSee('Suresh')->assertDontSee('>Edit<', false);
        $this->get(route('accounts.bills.edit', $bill))->assertStatus(422);

        // The same days cannot be billed again until the bill is cancelled.
        $this->bill([1, 2], 3000)->assertSessionHasErrors('labour');
        $this->assertCount(0, app(ContractorLabourService::class)->unbilled());
        $this->patch(route('accounts.bills.cancel', $bill), ['reason' => 'Wrong dates'])->assertSessionHas('success');
        $this->assertEquals(4, app(ContractorLabourService::class)->unbilled()->sum('days'));
        $this->bill([1], 2300)->assertSessionHas('success');

        // Attendance corrected after billing is pointed out.
        DB::table('labour_attendance_details')->where('labour_id', 1)->limit(1)->update(['attendance_status_id' => 3]);
        $this->get(route('accounts.contractors.attendance', [1, 'project_id' => 1, 'from' => '2027-01-04', 'to' => '2027-01-08']))
            ->assertOk()->assertSee('corrected after it was billed')->assertSee('Mahesh, 04 Jan 2027');
    }

    public function test_two_sites_on_one_day_never_pay_more_than_one_day(): void
    {
        $this->present(1, '2027-01-04', project: 1);
        $this->present(1, '2027-01-04', project: 2);
        $this->present(1, '2027-01-05', 'HD', project: 1);
        $this->present(1, '2027-01-05', 'HD', project: 2);
        $days = fn (int $project) => app(ContractorLabourService::class)->attendance(1, $project, '2027-01-01', '2027-01-31');

        $this->assertEquals([1.5, 0.5], [$days(1)['labour'][0]['days'], $days(2)['labour'][0]['days']]);
        $this->assertSame(['Mahesh, 04 Jan 2027'], $days(1)['twice']->all());
    }

    public function test_held_money_waits_for_the_pmo(): void
    {
        $this->present(1, '2027-01-04');
        $this->bill([1], 800, ['hold_percent' => 10]);
        $bill = AccountBill::sole();

        $this->pay([$bill->id => 720])->assertSessionHasErrors('amounts');
        $this->actingAs($this->ceo)->patch(route('accounts.approvals.approve'), ['only' => $bill->id, 'amounts' => [$bill->id => 800], 'left' => [$bill->id => 800]])->assertSessionHas('success');
        $this->actingAs($this->accountant)->pay([$bill->id => 800])->assertSessionHasErrors('amounts');
        $this->pay([$bill->id => 720])->assertSessionHas('success');
        $this->assertSame('Held back', $bill->fresh()->state);
        $this->get(route('accounts.bills.index', ['tab' => 'pay']))->assertOk()->assertDontSee('Ramesh Labour</td>', false);
        $this->get(route('accounts.bills.index', ['tab' => 'held']))->assertOk()->assertSee('Ramesh Labour');
        $this->pay([$bill->id => 80], 'UPI-2')->assertSessionHasErrors('amounts');

        $this->patch(route('accounts.contractors.release', $bill))->assertForbidden();
        $this->actingAs($this->pmo)->get(route('accounts.contractors.show', 1))->assertOk()->assertSee('Release it')->assertDontSee('Make the bill');
        $this->get(route('accounts.bills.index'))->assertForbidden();
        $this->patch(route('accounts.contractors.release', $bill))->assertSessionHas('success');
        $this->actingAs($this->accountant);
        $this->pay([$bill->id => 80], 'UPI-2')->assertSessionHas('success');
        $this->assertSame('Paid', $bill->fresh()->state);
    }

    public function test_bills_stop_at_the_agreed_quantity_and_amount(): void
    {
        $masonry = ContractType::where('name', 'Masonry')->value('id');
        $data = ['contractor_id' => 2, 'project_id' => 1, 'contract_type_id' => $masonry, 'basis' => 'Slab area', 'hold_percent' => 5,
            'items' => [['name' => 'Ground floor', 'unit' => 'sq ft', 'quantity' => 1000, 'rate' => 50], ['name' => 'First floor', 'unit' => 'sq ft', 'quantity' => 500, 'rate' => 50]]];
        $this->get(route('accounts.contracts.create', ['contractor' => 2]))->assertOk()->assertSee('Parking')->assertSee('Masonry');
        $this->post(route('accounts.contracts.store'), ['items' => [['name' => 'Ground floor', 'rate' => 50]]] + $data)->assertSessionHasErrors(['items.0.quantity', 'items.0.unit']);
        $this->post(route('accounts.contracts.store'), $data)->assertSessionHas('success');
        $job = ContractorJob::sole();
        [$ground, $first] = $job->items->pluck('id')->all();
        $this->assertSame(['Masonry', 'Draft', 'CON-0001'], [$job->name, $job->status, $job->number]);
        $approve = fn (array $quantities) => $this->actingAs($this->pmo)->patch(route('accounts.contracts.approve', $job), ['approved' => $quantities]);
        $bill = fn (array $quantities, array $more = []) => $this->actingAs($this->accountant)->post(route('accounts.contracts.bill', $job), $more + ['quantities' => $quantities, 'bill_date' => '2027-01-12']);

        // A draft can be changed. An award fixes the figures, until work is approved it can be taken back.
        $approve([$ground => 1])->assertStatus(422);
        $this->actingAs($this->accountant)->put(route('accounts.contracts.update', $job), ['items' => [['id' => $ground, 'name' => 'Ground floor', 'unit' => 'sq ft', 'quantity' => 1000, 'rate' => 50]], 'award' => 1] + $data)->assertSessionHas('success');
        $this->assertSame(['Open', 50000.0], [$job->fresh()->status, $job->fresh()->agreed_amount]);
        $this->put(route('accounts.contracts.update', $job), $data)->assertStatus(422);
        $this->actingAs($this->pmo)->patch(route('accounts.contracts.reopen', $job))->assertRedirect(route('accounts.contracts.edit', $job));
        $this->patch(route('accounts.contracts.award', $job))->assertSessionHas('success');

        // Never more than agreed, over all bills together.
        $bill([$ground => 100])->assertSessionHasErrors('quantities');
        $approve([$ground => 1200])->assertSessionHasErrors('approved');
        $approve([$ground => 600])->assertSessionHas('success');
        $this->patch(route('accounts.contracts.reopen', $job))->assertSessionHasErrors('status');
        $this->assertSame(1, ContractorJob::withWorkToBill()->count());
        $bill([$ground => 601])->assertSessionHasErrors('quantities');
        $bill([$ground => 600], ['deduction' => 1000])->assertSessionHasErrors('deduction_reason');
        $bill([$ground => 600], ['deduction' => 1000, 'deduction_reason' => 'Water'])->assertSessionHas('success');
        $made = AccountBill::sole();
        $this->assertEquals([29000, 1450, 'Masonry'], [(float) $made->amount, (float) $made->held_amount, $made->category]);
        $this->assertSame(0, ContractorJob::withWorkToBill()->count());
        $approve([$ground => 599])->assertSessionHasErrors('approved');
        $approve([$ground => 1000])->assertSessionHas('success');
        $bill([$ground => 400])->assertSessionHas('success');
        $bill([$ground => 1])->assertSessionHasErrors('quantities');

        // A bill typed by hand cannot go around the contract.
        $typed = ['kind' => 'Contractor bill', 'contractor_id' => 2, 'project_id' => 1, 'bill_date' => '2027-01-12', 'due_date' => '2027-01-20', 'amount' => 500];
        $this->post(route('accounts.bills.store'), $typed)->assertSessionHasErrors('contractor_id');
        $this->post(route('accounts.bills.store'), ['project_id' => 2] + $typed)->assertSessionHas('success');

        // Extra work sits beside the agreement and needs the CEO.
        $extra = ['name' => 'Terrace', 'quantity' => 200, 'unit' => 'sq ft', 'rate' => 50, 'reason' => 'Area grew'];
        $this->post(route('accounts.contracts.extra', $job), ['reason' => ''] + $extra)->assertSessionHasErrors('reason');
        $this->post(route('accounts.contracts.extra', $job), $extra)->assertSessionHas('success');
        $item = $job->items()->where('extra_status', 'Waiting')->sole();
        $approve([$item->id => 200])->assertSessionHas('error');
        $this->patch(route('accounts.contracts.extra.decide', [$job, $item]), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->ceo)->get(route('accounts.contracts.index', ['status' => 'extra']))->assertOk()->assertSee('CON-0001');
        $this->get(route('accounts.contracts.show', $job))->assertOk()->assertSee('Area grew')->assertSee('needed to reject');
        $this->patch(route('accounts.contracts.extra.decide', [$job, $item]), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->patch(route('accounts.contracts.extra.decide', [$job, $item]), ['decision' => 'approve'])->assertSessionHas('success');
        $this->assertSame([50000.0, 10000.0, 60000.0], [$job->fresh()->agreed_amount, $job->fresh()->extra_amount, $job->fresh()->limit]);
        $approve([$item->id => 200])->assertSessionHas('success');
        $this->actingAs($this->accountant)->get(route('accounts.contracts.show', $job))->assertOk()->assertSee('Make the bill');
        $bill([$item->id => 200])->assertSessionHas('success');
        $this->assertEquals([59000, 0], [$job->fresh()->billed_amount, ContractorJob::withWorkToBill()->count()]);

        // Cancelling a bill makes its work billable again. A closed contract takes no more.
        $this->patch(route('accounts.bills.cancel', $made), ['reason' => 'Wrong'])->assertSessionHas('success');
        $this->assertEquals(600, $job->fresh()->items[0]->to_bill);
        $this->actingAs($this->pmo)->patch(route('accounts.contracts.close', $job))->assertSessionHas('success');
        $bill([$ground => 600])->assertStatus(422);
    }

    public function test_a_lump_sum_is_billed_in_percent_up_to_its_amount(): void
    {
        $data = ['contractor_id' => 2, 'project_id' => 1, 'contract_type_id' => 1, 'name' => 'Plumbing, whole building', 'basis' => 'Lump sum', 'award' => 1, 'items' => [['name' => 'Whole building', 'rate' => 100000.01]]];
        $this->post(route('accounts.contracts.store'), $data)->assertSessionHas('success');
        $job = ContractorJob::sole();
        $item = $job->items[0]->id;
        foreach ([33.3, 66.6, 100] as $percent) {
            $this->actingAs($this->pmo)->patch(route('accounts.contracts.approve', $job), ['approved' => [$item => $percent]])->assertSessionHas('success');
            $left = round($job->fresh()->items[0]->to_bill * 100, 1);
            $this->actingAs($this->accountant)->post(route('accounts.contracts.bill', $job), ['quantities' => [$item => $left], 'bill_date' => '2027-01-12'])->assertSessionHas('success');
        }
        $this->assertSame(100000.01, $job->fresh()->billed_amount);
        $this->actingAs($this->pmo)->patch(route('accounts.contracts.approve', $job), ['approved' => [$item => 101]])->assertSessionHasErrors('approved');
        $this->get(route('accounts.contracts.index'))->assertOk()->assertSee('Plumbing, whole building');
    }

    public function test_a_labour_contract_is_billed_by_days_without_attendance(): void
    {
        $type = ContractType::where('name', 'Labour contract')->value('id');
        $this->post(route('accounts.contracts.store'), ['contractor_id' => 1, 'project_id' => 1, 'contract_type_id' => $type, 'basis' => 'Labour days', 'award' => 1,
            'items' => [['name' => 'Mason', 'unit' => 'days', 'quantity' => 100, 'rate' => 900], ['name' => 'Helper', 'unit' => 'days', 'quantity' => 200, 'rate' => 600]]])->assertSessionHas('success');
        $job = ContractorJob::sole();
        [$mason, $helper] = $job->items->pluck('id')->all();
        $this->actingAs($this->pmo)->patch(route('accounts.contracts.approve', $job), ['approved' => [$mason => 24, $helper => 48.5]])->assertSessionHas('success');
        $this->actingAs($this->accountant)->post(route('accounts.contracts.bill', $job), ['quantities' => [$mason => 24, $helper => 48.5], 'bill_date' => '2027-01-12'])->assertSessionHas('success');
        $this->assertEquals(50700, AccountBill::sole()->amount);
    }

    public function test_contract_types_can_be_added_and_hidden(): void
    {
        $this->post(route('accounts.contracts.types.store'), ['name' => 'Masonry'])->assertSessionHasErrors('name');
        $this->post(route('accounts.contracts.types.store'), ['name' => 'Lift work'])->assertSessionHas('success');
        $type = ContractType::where('name', 'Lift work')->sole();
        $this->get(route('accounts.contracts.types.index'))->assertOk()->assertSee('Lift work');
        $this->put(route('accounts.contracts.types.update', $type), ['name' => 'Lift work'])->assertSessionHas('success');
        $this->get(route('accounts.contracts.create'))->assertOk()->assertDontSee('Lift work');
    }

    public function test_labour_under_a_contract_is_not_billed_by_the_day(): void
    {
        $job = ContractorJob::create(['contractor_id' => 1, 'project_id' => 1, 'name' => 'Shuttering', 'status' => 'Open']);
        $this->present(1, '2027-01-04');
        $choice = ['project_id' => 1, 'from' => '2027-01-01', 'to' => '2027-01-31', 'labour' => [1]];
        $this->post(route('accounts.contractors.attendance.cover', 1), $choice + ['job_id' => $job->id])->assertSessionHas('success');
        $this->assertCount(0, app(ContractorLabourService::class)->unbilled());
        $this->get(route('accounts.contracts.show', $job))->assertOk()->assertSee('Labour days covered');
        $this->bill([1], 800)->assertSessionHasErrors('labour');

        $this->patch(route('accounts.contracts.uncover', $job), ['from' => '2027-01-04', 'to' => '2027-01-04'])->assertSessionHas('success');
        $this->bill([1], 800)->assertSessionHas('success');
    }

    public function test_company_labour_is_paid_once_through_its_register(): void
    {
        $this->present(1, '2027-01-04');
        $this->present(3, '2027-01-04', project: 1);
        $this->present(3, '2027-01-05', project: 2);
        $this->present(3, '2027-01-06', project: 2);
        $register = WeeklyLabourPaymentRegister::create(['register_number' => 'WLP-1', 'week_start_date' => '2027-01-03', 'week_end_date' => '2027-01-09', 'status' => 'draft', 'is_active' => true]);

        // Mahesh belongs to a contractor, so only Anil is on the register.
        app(WeeklyLabourPaymentCalculationService::class)->generate($register);
        $this->assertSame([3], $register->details()->pluck('labour_id')->all());
        $detail = $register->details()->first();
        $detail->update(['deductions' => 300, 'net_payable' => 1500]);

        $this->post(route('weekly-labour-payments.submit', $register))->assertSessionHas('success');
        $this->actingAs($this->ceo)->post(route('weekly-labour-payments.approve', $register))->assertSessionHas('success');
        $this->post(route('weekly-labour-payments.approve', $register))->assertSessionHas('error');
        $bills = AccountBill::orderBy('project_id')->get();
        $this->assertEquals([1 => 500, 2 => 1000], $bills->pluck('amount', 'project_id')->map(fn ($amount) => (float) $amount)->all());

        $this->actingAs($this->accountant)->post(route('weekly-labour-payments.mark-paid', $register), ['payment_date' => '2027-01-12', 'payment_method' => 'upi'])->assertSessionHas('error');
        $this->get(route('accounts.payments.create', ['bill' => $bills[0]->id]))->assertOk()->assertSee($bills[1]->number);
        $this->pay([$bills[0]->id => 500])->assertSessionHas('success');
        $this->assertSame('approved', $register->fresh()->status);
        $this->pay([$bills[1]->id => 1000], 'UPI-2')->assertSessionHas('success');
        $this->assertSame(['paid', 'upi', 'UPI-2'], [$register->fresh()->status, $register->fresh()->payment_method, $register->fresh()->payment_reference]);
        $this->get(route('weekly-labour-payments.show', $register))->assertOk()->assertSee('Payment in Accounts');

        // Taking a payment back opens the week again, and cancelling the week sends it back for correction.
        $this->patch(route('accounts.bills.cancel', $bills[0]), ['reason' => 'Wrong'])->assertSessionHasErrors('reason');
        foreach ([1, 2] as $payment) {
            $this->patch(route('accounts.payments.cancel', $payment), ['reason' => 'Wrong'])->assertSessionHas('success');
        }
        $this->assertSame('approved', $register->fresh()->status);
        $this->patch(route('accounts.bills.cancel', $bills[0]), ['reason' => 'Wrong week'])->assertSessionHas('success');
        $this->assertSame(['rejected', 2], [$register->fresh()->status, AccountBill::where('status', 'Cancelled')->count()]);
    }

    public function test_a_day_on_a_sent_register_is_not_billed_by_the_contractor_too(): void
    {
        $this->present(1, '2026-12-31');
        $register = WeeklyLabourPaymentRegister::create(['register_number' => 'WLP-0', 'week_start_date' => '2026-12-27', 'week_end_date' => '2027-01-02', 'status' => 'draft', 'is_active' => true]);
        app(WeeklyLabourPaymentCalculationService::class)->generate($register);

        // Billed by the contractor after the register was calculated.
        $this->bill([1], 800, ['from' => '2026-12-31'])->assertSessionHas('success');
        $this->post(route('weekly-labour-payments.submit', $register))->assertSessionHas('error');
        $this->patch(route('accounts.bills.cancel', AccountBill::sole()), ['reason' => 'x'])->assertSessionHas('success');
        $this->post(route('weekly-labour-payments.submit', $register))->assertSessionHas('success');
        $this->bill([1], 800, ['from' => '2026-12-31'])->assertSessionHasErrors('labour');
        $this->assertSame(0, ContractorLabourDay::whereNotNull('active_key')->count());
    }

    public function test_project_cost_follows_verified_bills_and_moved_material(): void
    {
        $bill = AccountBill::create(['kind' => 'Vendor bill', 'payee_name' => 'Cement House', 'bill_date' => '2027-01-05', 'due_date' => '2027-01-12', 'amount' => 5000]);
        DB::table('material_receiveds')->insert([
            ['project_id' => 1, 'status' => 'Approved', 'grand_total' => 4000, 'received_date' => '2027-01-05', 'account_bill_id' => $bill->id, 'receipt_source' => 'x'],
            ['project_id' => 2, 'status' => 'Approved', 'grand_total' => 1000, 'received_date' => '2027-01-05', 'account_bill_id' => $bill->id, 'receipt_source' => 'x'],
            ['project_id' => 2, 'status' => 'Approved', 'grand_total' => null, 'received_date' => '2027-01-06', 'account_bill_id' => null, 'receipt_source' => 'x'],
        ]);
        DB::table('material_received_items')->insert(['material_received_id' => 1, 'material_type_id' => 1, 'accepted_quantity' => 10, 'line_amount' => 4000]);
        DB::table('material_dispatches')->insert(['dispatch_number' => 'D-1', 'source_type' => 'SITE', 'source_project_id' => 1, 'project_id' => 2, 'dispatch_date' => '2027-01-07', 'status' => 'Received']);
        DB::table('material_dispatch_items')->insert(['material_dispatch_id' => 1, 'material_type_id' => 1, 'accepted_quantity' => 2, 'product_name' => 'Cement']);
        $this->present(1, '2027-01-04');
        $this->bill([1], 800);
        foreach ([['Other', null, 300, 'Open'], ['Engineer expense', 1, 200, 'To check'], ['Contractor advance', 1, 9000, 'Open']] as [$kind, $project, $amount, $status]) {
            AccountBill::create(['kind' => $kind, 'payee_name' => 'X', 'project_id' => $project, 'amount' => $amount, 'status' => $status, 'bill_date' => '2027-01-05', 'due_date' => '2027-01-12']);
        }

        $costs = app(ProjectCostService::class);
        $rows = $costs->summary($costs->entries('2027-01-01', '2027-01-31'))->keyBy(fn ($row) => $row['project']?->project_name ?? 'Head Office');
        $this->assertEquals([3200, 800, 4000, 1000000], [$rows['Lotus Villas']['materials'], $rows['Lotus Villas']['contractors'], $rows['Lotus Villas']['total'], $rows['Lotus Villas']['contract']]);
        $this->assertEquals([1800, 300], [$rows['Green Heights']['total'], $rows['Head Office']['total']]);

        $this->get(route('accounts.costs.index'))->assertOk()->assertSee('Head Office')->assertSee('1 delivery whose bill is not verified, 1 expense not checked');
        $this->get(route('accounts.costs.show', 2))->assertOk()->assertSee('Material from another site, D-1');
        $this->get(route('accounts.costs.show', 0))->assertOk();
        $this->actingAs($this->pmo)->get(route('accounts.costs.index'))->assertForbidden();
    }

    /* ------------------------------------------------------------ */

    public function test_in_testing_mode_a_contract_goes_with_its_bills(): void
    {
        $this->testingMode();
        $data = ['contractor_id' => 2, 'project_id' => 1, 'contract_type_id' => ContractType::where('name', 'Masonry')->value('id'), 'basis' => 'Slab area', 'hold_percent' => 5,
            'items' => [['name' => 'Ground floor', 'unit' => 'sq ft', 'quantity' => 1000, 'rate' => 50]]];
        $this->post(route('accounts.contracts.store'), $data + ['award' => 1])->assertSessionHas('success');
        $job = ContractorJob::sole();
        $ground = $job->items()->value('id');
        $this->actingAs($this->pmo)->patch(route('accounts.contracts.approve', $job), ['approved' => [$ground => 1000]])->assertSessionHas('success');
        $this->delete(route('accounts.contracts.destroy', $job))->assertForbidden();
        $this->actingAs($this->accountant)->post(route('accounts.contracts.bill', $job), ['quantities' => [$ground => 600], 'bill_date' => '2027-01-12'])->assertSessionHas('success');
        $bill = AccountBill::sole();

        // The amount is corrected by hand, within the contract.
        $this->get(route('accounts.bills.edit', $bill))->assertOk()->assertSee('The ERP worked out this amount');
        $save = fn (float $amount) => $this->put(route('accounts.bills.update', $bill), ['amount' => $amount, 'bill_date' => '2027-01-12', 'due_date' => '2027-01-20']);
        $save(50001)->assertSessionHasErrors('amount');
        $save(29000)->assertSessionHasNoErrors();
        $this->assertEquals([29000, 1450, 29000, -1000], [$bill->fresh()->amount, $bill->fresh()->held_amount, $bill->parts()->sum('amount'), $bill->parts()->where('name', 'Corrected by hand')->value('amount')]);
        $save(30000)->assertSessionHasNoErrors();
        $this->assertSame(1, $bill->parts()->count());

        $this->get(route('accounts.contracts.show', $job))->assertOk()->assertSee('testing-delete');
        $this->delete(route('accounts.contracts.destroy', $job))->assertRedirect(route('accounts.contracts.index'));
        $this->assertSame([0, 0, 0], [ContractorJob::count(), AccountBill::count(), DB::table('account_bill_lines')->count()]);
    }

    public function test_in_testing_mode_a_week_of_wages_is_deleted_as_a_whole(): void
    {
        $this->testingMode();
        $this->present(3, '2027-01-04', project: 1);
        $this->present(3, '2027-01-05', project: 2);
        $register = WeeklyLabourPaymentRegister::create(['register_number' => 'WLP-1', 'week_start_date' => '2027-01-03', 'week_end_date' => '2027-01-09', 'status' => 'draft', 'is_active' => true]);
        app(WeeklyLabourPaymentCalculationService::class)->generate($register);
        $this->post(route('weekly-labour-payments.submit', $register))->assertSessionHas('success');
        $this->actingAs($this->ceo)->post(route('weekly-labour-payments.approve', $register))->assertSessionHas('success');
        $bills = AccountBill::orderBy('id')->get();
        $this->actingAs($this->accountant)->pay($bills->mapWithKeys(fn ($bill) => [$bill->id => (float) $bill->amount])->all())->assertSessionHas('success');
        $this->assertSame('paid', $register->fresh()->status);

        $this->get(route('accounts.bills.edit', $bills[0]))->assertStatus(422);
        $this->delete(route('accounts.bills.destroy', $bills[0]))->assertSessionHas('success');
        $this->assertSame(['rejected', 0, 0], [$register->fresh()->status, AccountBill::count(), DB::table('account_payments')->count()]);
        $this->post(route('weekly-labour-payments.submit', $register))->assertSessionHas('success');
    }

    public function test_in_testing_mode_days_of_a_deleted_bill_can_be_billed_again(): void
    {
        $this->testingMode();
        $this->present(1, '2027-01-04');
        $people = $this->get(route('accounts.contractors.attendance', ['contractor' => 1, 'project_id' => 1, 'from' => '2027-01-01', 'to' => '2027-01-31']));
        $people->assertOk();
        $this->bill([1], 800)->assertSessionHas('success');
        $this->delete(route('accounts.bills.destroy', AccountBill::sole()))->assertSessionHas('success');
        $this->assertSame(0, DB::table('contractor_labour_days')->count());
        $this->bill([1], 800)->assertSessionHas('success');
    }

    private function testingMode(): void
    {
        config(['accounts.testing_mode' => true]);
        $this->createSimpleTables(['departments' => [['name'], []], 'employee_designations' => [['name'], []]]);
        (require database_path('migrations/2027_01_03_200000_create_hr_tables.php'))->up();
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => $role.'@example.test', 'password' => 'x', 'role_id' => Role::where('name', $role)->value('id'), 'account_status' => 'Active', 'must_change_password' => 0]);
    }

    private function present(int $labourId, string $date, string $code = 'P', int $project = 1, int $ot = 0, string $status = 'approved'): void
    {
        $attendance = DB::table('labour_attendances')->insertGetId(['project_id' => $project, 'attendance_date' => $date, 'attendance_type' => 'regular', 'status' => $status]);
        DB::table('labour_attendance_details')->insert(['labour_attendance_id' => $attendance, 'labour_id' => $labourId, 'contractor_id' => DB::table('labours')->where('id', $labourId)->value('contractor_id'),
            'attendance_status_id' => DB::table('attendance_statuses')->where('code', $code)->value('id'), 'normal_hours' => ['P' => 8, 'HD' => 4, 'A' => 0][$code], 'ot_hours' => $ot]);
    }

    private function bill(array $labour, float $total, array $values = []): TestResponse
    {
        return $this->post(route('accounts.contractors.attendance.bill', 1), $values + ['project_id' => 1, 'from' => '2027-01-01', 'to' => '2027-01-31', 'labour' => $labour, 'total' => $total, 'bill_date' => '2027-01-12']);
    }

    private function pay(array $amounts, string $reference = 'UPI-1'): TestResponse
    {
        return $this->post(route('accounts.payments.store'), ['amounts' => $amounts, 'paid_on' => '2027-01-12', 'method' => 'UPI', 'money_account_id' => 1, 'reference' => $reference]);
    }
}
