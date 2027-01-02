<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\ClientPaymentContract;
use App\Models\ClientPaymentMilestone;
use App\Models\ClientPaymentReceipt;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountsService;
use App\Services\ProjectCostService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

class ClientCollectionsTest extends TestCase
{
    use CreatesSimpleTables;

    private User $accountant;

    private User $pmo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        Carbon::setTestNow('2027-01-12 10:00');
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'project_code', 'status', 'client_name', 'client_mobile'], ['contract_value']],
            'vendors' => [['vendor_name'], ['credit_days']],
            'contractors' => [['contractor_name'], []],
            'labours' => [['full_name', 'wage_basis', 'deleted_at'], ['contractor_id', 'current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'weekly_labour_payment_registers' => [['register_number', 'week_start_date', 'week_end_date', 'status', 'deleted_at'], []],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'received_date', 'status'], ['project_id', 'user_id', 'grand_total']],
            'material_received_charges' => [['name'], ['material_received_id', 'amount']],
            'material_dispatches' => [['dispatch_number', 'source_type', 'dispatch_date', 'status'], ['project_id', 'source_project_id']],
            'client_work_stages' => [['name'], []],
        ]);
        // The notifications table has text ids.
        (require database_path('migrations/2026_11_27_100011_create_notifications_table.php'))->up();
        DB::table('roles')->insert([['name' => 'Admin'], ['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'PMO'], ['name' => 'Engineer'], ['name' => 'Sales']]);
        DB::table('permissions')->insert([['name' => 'client_control.payments.receipts.record']]);
        DB::table('permission_role')->insert(['permission_id' => 1, 'role_id' => 6]);
        foreach (['2027_01_02_100000_create_accounts_tables', '2027_01_02_150000_create_contractor_work_tables', '2027_01_02_200000_create_contract_types', '2027_01_02_220000_create_vendor_releases', '2026_11_19_120000_create_client_payment_milestone_tables', '2026_11_19_130000_create_client_payment_stage_masters', '2027_01_03_100000_add_client_collections', '2027_01_03_160000_add_pay_by_and_sites_to_account_bills'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('projects')->insert([['project_name' => 'Lotus Villas', 'status' => 'Active', 'contract_value' => 900], ['project_name' => 'Green Heights', 'status' => 'Active', 'contract_value' => null]]);

        DB::table('contractors')->insert(['contractor_name' => 'Ramesh Labour']);

        $contract = ClientPaymentContract::create(['project_id' => 1, 'agreed_amount' => 1000, 'approved_variations' => 100, 'status' => 'draft']);
        foreach ([['Advance', 200], ['Foundation', 300], ['Slab', 500]] as $order => [$title, $amount]) {
            ClientPaymentMilestone::create(['contract_id' => $contract->id, 'title' => $title, 'type' => 'construction', 'scheduled_amount' => $amount, 'sort_order' => $order + 1, 'status' => 'draft']);
        }
        $this->accountant = $this->user('Accountant');
        $this->pmo = $this->user('PMO');
    }

    public function test_a_stage_is_due_from_its_completion_and_counts_the_days_late(): void
    {
        $this->actingAs($this->accountant)->patch(route('accounts.collections.complete', 1), ['completed_on' => '2027-01-02'])->assertForbidden();
        $this->actingAs($this->pmo)->patch(route('accounts.collections.complete', 1), ['completed_on' => '2027-01-13'])->assertSessionHasErrors('completed_on');
        $this->patch(route('accounts.collections.complete', 1), ['completed_on' => '2027-01-02', 'due_on' => '2027-01-01'])->assertSessionHasErrors('due_on');
        $this->patch(route('accounts.collections.complete', 1), ['completed_on' => '2027-01-02'])->assertSessionHas('success');
        $this->patch(route('accounts.collections.complete', 1), ['completed_on' => '2027-01-02'])->assertSessionHasErrors('completed_on');
        $this->patch(route('accounts.collections.complete', 2), ['completed_on' => '2027-01-02', 'due_on' => '2027-01-12'])->assertSessionHas('success');

        $row = $this->row();
        $this->assertEquals([['Late', 10, 200], ['Due', 0, 300], ['Not complete', 0, 0]], $row['stages']->map(fn ($line) => [$line['state'], $line['late'], $line['due']])->all());
        $this->assertEquals([1100, 500, 200, 10], [$row['total'], $row['due'], $row['late_amount'], $row['late']]);

        // Accounts hears of it, and the bell opens the project.
        $this->assertSame(2, $this->accountant->notifications()->count());
        $note = $this->accountant->notifications()->get()->firstWhere('data.title', 'Lotus Villas: Advance is complete');
        $this->assertSame('₹200.00 is due from the client.', $note->data['detail']);
        $this->actingAs($this->accountant)->post(route('erp.notifications.open', $note->id))->assertRedirect(route('accounts.collections.show', 1));

        $this->actingAs($this->pmo)->patch(route('accounts.collections.reopen', 1), [])->assertSessionHasErrors('reason');
        $this->patch(route('accounts.collections.reopen', 1), ['reason' => 'Wrong stage'])->assertSessionHas('success');
        $this->assertEquals(300, $this->row()['due']);
        $this->assertDatabaseHas('audit_logs', ['description' => 'Advance is not complete after all: Wrong stage']);
    }

    public function test_one_payment_can_cover_several_stages_and_is_cancelled_as_a_whole(): void
    {
        $this->actingAs($this->pmo)->get(route('accounts.collections.receive', 1))->assertForbidden();
        $this->receive(400, [1 => 250])->assertSessionHasErrors('amounts');
        $this->receive(100, [1 => 150])->assertSessionHasErrors('amounts');
        $this->receive(100, [], ['reference' => ''])->assertSessionHasErrors('reference');
        $this->receive(100, [], ['money_account_id' => ''])->assertSessionHasErrors('money_account_id');
        $this->assertSame(0, ClientPaymentReceipt::count());

        Storage::fake('local');
        $this->receive(400, [1 => 200, 2 => 150], ['files' => [UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertEquals([[1, 200, null], [2, 150, 1], [null, 50, 1]], ClientPaymentReceipt::orderBy('id')->get()->map(fn ($row) => [$row->milestone_id, (float) $row->amount, $row->first_receipt_id])->all());
        // The 50 without a stage counts for the next one.
        $row = $this->row();
        $this->assertEquals([200, 200, 0], $row['stages']->pluck('received')->all());
        $this->assertEquals([400, 700], [$row['received'], $row['left']]);
        $this->get(route('accounts.collections.show', 1))->assertOk()->assertSee('REC-0001')->assertDontSee('REC-0002')->assertSee('The Project Master says ₹900.00');
        $this->actingAs($this->pmo)->get(route('accounts.files.show', AccountFile::sole()))->assertOk();
        $this->actingAs($this->user('Engineer'))->get(route('accounts.files.show', AccountFile::sole()))->assertForbidden();

        $this->receive(10)->assertSessionHasErrors('reference');
        $this->patch(route('accounts.collections.cancel', 2), ['reason' => 'Bounced'])->assertSessionHas('success');
        $this->assertSame(3, ClientPaymentReceipt::where('status', 'void')->where('voided_by', $this->accountant->id)->count());
        $this->assertEquals(0, $this->row()['received']);
        $this->patch(route('accounts.collections.cancel', 1), ['reason' => 'Again'])->assertSessionHasErrors('reason');
        $this->receive(10)->assertSessionHasNoErrors();
    }

    public function test_our_own_money_is_what_was_paid_out_less_what_the_client_paid(): void
    {
        $this->receive(400)->assertSessionHasNoErrors();
        $shared = $this->bill(['kind' => 'Vendor bill', 'amount' => 1000]);
        DB::table('material_receiveds')->insert([['project_id' => 1, 'grand_total' => 750, 'account_bill_id' => $shared->id], ['project_id' => 2, 'grand_total' => 250, 'account_bill_id' => $shared->id]]);
        $accounts = app(AccountsService::class);
        $accounts->pay([$shared->id => 600], ['paid_on' => '2027-01-10', 'method' => 'UPI', 'money_account_id' => 1, 'reference' => 'A']);
        // An advance is money out. Taking it off a bill later moves no money.
        $advance = $this->bill(['kind' => 'Contractor advance', 'contractor_id' => 1, 'project_id' => 1, 'amount' => 100]);
        $accounts->pay([$advance->id => 100], ['paid_on' => '2027-01-10', 'method' => 'UPI', 'money_account_id' => 3, 'reference' => 'B']);
        $work = $this->bill(['kind' => 'Contractor bill', 'contractor_id' => 1, 'project_id' => 1, 'amount' => 100]);
        $accounts->pay([$work->id => 60], ['paid_on' => '2027-01-11', 'method' => 'Advance adjusted']);

        $this->assertEquals(['paid' => 550, 'personal' => 100, 'unpaid' => 340], app(ProjectCostService::class)->moneyOut()[1]);
        $this->assertEquals([550, 150], [$this->row()['paid_out'], $this->row()['own']]);
        $this->patch(route('accounts.collections.paid-before', 1), ['paid_out_before' => 1000])->assertSessionHas('success');
        $this->assertEquals(1150, $this->row()['own']);

        // Who may not see project costs does not see it here.
        $this->actingAs($this->pmo)->get(route('accounts.collections.show', 1))->assertOk()->assertDontSee('Our money in this project');
        $this->get(route('accounts.collections.index'))->assertOk()->assertDontSee('Our money')->assertSee('Green Heights');
        $this->actingAs($this->accountant)->get(route('accounts.collections.show', 2))->assertOk()->assertSee('not entered yet');
        Excel::fake();
        $this->get(route('accounts.collections.export'))->assertOk();
        Excel::assertDownloaded('client-collections-2027-01-12.xlsx', fn ($export) => (float) $export->array()[0][9] === 1150.0);
    }

    public function test_project_cost_uses_the_client_agreement_and_old_recorders_keep_their_access(): void
    {
        $costs = app(ProjectCostService::class);
        $this->assertEquals(1100, $costs->summary(collect())->firstWhere('project.id', 1)['contract']);

        $this->actingAs($this->user('Sales'))->get(route('accounts.collections.receive', 1))->assertOk();
        $this->actingAs($this->user('Engineer'))->get(route('accounts.collections.index'))->assertForbidden();
    }

    public function test_in_testing_mode_a_payment_is_deleted_from_every_stage(): void
    {
        config(['accounts.testing_mode' => true]);
        Storage::fake('local');
        $this->receive(400, [1 => 200, 2 => 200], ['files' => [UploadedFile::fake()->image('proof.jpg')]])->assertSessionHas('success');
        $this->assertSame(2, ClientPaymentReceipt::count());
        DB::table('client_payment_events')->insert(['contract_id' => 1, 'receipt_id' => 2, 'action' => 'x']);
        $this->get(route('accounts.collections.show', 1))->assertOk()->assertSee('testing-delete');
        $this->delete(route('accounts.collections.destroy', ClientPaymentReceipt::latest('id')->first()))->assertSessionHas('success');
        $this->assertEquals([0, 0, []], [ClientPaymentReceipt::count(), $this->row()['received'], Storage::disk('local')->allFiles()]);
    }

    /* ------------------------------------------------------------ */

    private function row(): array
    {
        return $this->actingAs($this->accountant)->get(route('accounts.collections.index'))->assertOk()->viewData('rows')[0];
    }

    private function receive(float $amount, array $stages = [], array $values = []): TestResponse
    {
        return $this->actingAs($this->accountant)->post(route('accounts.collections.store', 1), $values + ['amount' => $amount, 'amounts' => $stages, 'received_on' => '2027-01-12', 'method' => 'UPI', 'money_account_id' => 2, 'reference' => 'UPI-9']);
    }

    private function bill(array $values): AccountBill
    {
        return AccountBill::create($values + ['payee_name' => 'X', 'bill_date' => '2027-01-05', 'due_date' => '2027-01-12', 'approval' => 'Approved', 'approved_amount' => $values['amount']]);
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => $role.'@example.test', 'password' => 'x', 'role_id' => Role::where('name', $role)->value('id'), 'account_status' => 'Active', 'must_change_password' => 0]);
    }
}
