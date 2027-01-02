<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\MaterialReceived;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ReceiptBillService;
use App\Support\WaitingForYou;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use CreatesSimpleTables;

    private User $accountant;

    private User $ceo;

    private User $engineer;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'vendors' => [['vendor_name', 'mobile'], ['credit_days']],
            'contractors' => [['contractor_name', 'mobile'], []],
            'unit_masters' => [['unit_name', 'unit_code'], []],
            'material_types' => [['material_type_name'], []],
            'material_variants' => [['variant_name'], []],
            'material_specifications' => [['specification_name'], []],
            'material_grades' => [['grade_name'], []],
            'brand_masters' => [['brand_name'], []],
            'pending_material_classifications' => [['status'], []],
            'purchase_order_items' => [['product_name'], ['discount_percent']],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'vendor_name', 'bill_number', 'received_date', 'status', 'accountant_verification_status'], ['project_id', 'user_id', 'vendor_id', 'subtotal', 'tax_amount', 'other_charges', 'grand_total']],
            'material_received_items' => [[], ['material_received_id', 'purchase_order_item_id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id', 'pending_material_classification_id', 'accepted_quantity', 'rate', 'discount_amount', 'tax_percent', 'tax_amount', 'line_amount', 'sort_order']],
            'material_received_charges' => [['name', 'paid_to', 'paid_by'], ['material_received_id', 'paid_separately', 'amount', 'tax_percent', 'tax_amount']],
            'labours' => [['full_name', 'wage_basis'], ['current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'weekly_labour_payment_registers' => [['register_number', 'status'], []],
            'material_received_photos' => [['photo_type', 'file_path', 'original_name', 'mime_type', 'caption'], ['material_received_id', 'material_received_item_id', 'uploaded_by', 'sort_order']],
        ]);
        DB::table('roles')->insert([['name' => 'Admin'], ['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'Engineer']]);
        (require database_path('migrations/2027_01_02_100000_create_accounts_tables.php'))->up();
        (require database_path('migrations/2027_01_02_150000_create_contractor_work_tables.php'))->up();
        Role::where('name', 'Engineer')->first()->permissions()->attach(Permission::create(['name' => 'material_received.view', 'is_active' => true])->id);

        $this->accountant = $this->user('Accountant');
        $this->ceo = $this->user('CEO');
        $this->engineer = $this->user('Engineer');
        DB::table('projects')->insert([['project_name' => 'Lotus Villas', 'status' => 'Active'], ['project_name' => 'Green Heights', 'status' => 'Active']]);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $this->engineer->id]);
        DB::table('vendors')->insert(['vendor_name' => 'Siddipet Cement', 'credit_days' => 30, 'mobile' => '+91 90000 00000']);
        DB::table('contractors')->insert(['contractor_name' => 'Ramesh Labour']);
        DB::table('material_types')->insert(['material_type_name' => 'Cement']);
        Storage::fake('local');
        $this->actingAs($this->accountant);
    }

    public function test_deliveries_on_one_bill_become_one_bill_to_pay(): void
    {
        $this->billed($this->receipt(1), 'B-1', 10, 300);
        $second = $this->receipt(2);
        $this->billed($second, 'B-1', 10, 100);

        $bill = AccountBill::sole();
        $this->assertEquals([4000, 'Waiting', '2027-01-30', null], [$bill->amount, $bill->approval, $bill->due_date->format('Y-m-d'), $bill->project_id]);
        $this->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Several projects')->assertSee('Siddipet Cement');

        // The second delivery turns out to be another bill.
        $this->billed($second, 'B-2', 10, 100);
        $this->assertEquals([3000, 1000], AccountBill::orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame('Not needed', $second->fresh()->accountBill->approval);

        // Correcting the number of a bill with one delivery keeps the same bill.
        $this->billed($second, 'B-3', 10, 100);
        $this->assertSame(['B-1', 'B-3'], AccountBill::orderBy('id')->pluck('bill_number')->all());

        $this->pay($second->fresh()->accountBill, 600)->assertSessionHas('success');
        $this->expectExceptionMessage('already paid');
        $this->billed($second, 'B-3', 10, 50);
    }

    public function test_charges_paid_separately_are_owed_to_the_engineer_or_the_driver(): void
    {
        $receipt = $this->receipt(1);
        $separate = [['name' => 'Auto charges', 'amount' => 200, 'paid_by' => 'Engineer, to be paid back'], ['name' => 'Hamali', 'amount' => 150, 'paid_to' => 'Hamali team', 'paid_by' => 'Not paid yet']];
        $this->billed($receipt, 'B-1', 1, 100, $separate);

        $owed = fn () => AccountBill::query()->where('kind', '!=', AccountBill::VENDOR)->orderBy('id')->get()->map(fn ($bill) => [$bill->kind, $bill->payee_name, (float) $bill->amount, $bill->status])->all();
        $this->assertSame([['Engineer expense', 'Engineer', 200.0, 'Open'], ['Other', 'Hamali team', 150.0, 'Open']], $owed());

        // Saving again with one charge changed and one taken off keeps the first bill and cancels the other.
        $separate[0] = ['id' => $receipt->charges()->where('name', 'Auto charges')->value('id'), 'amount' => 250] + $separate[0];
        $this->billed($receipt, 'B-1', 1, 100, [$separate[0]]);
        $this->assertSame([['Engineer expense', 'Engineer', 250.0, 'Open'], ['Other', 'Hamali team', 150.0, 'Cancelled']], $owed());
    }

    public function test_an_engineers_expense_is_checked_and_paid_back_with_proof(): void
    {
        $expense = ['amount' => 850, 'bill_date' => today()->format('Y-m-d'), 'project_id' => 1, 'category' => 'Fuel', 'description' => 'Diesel for the mixer'];
        $this->actingAs($this->engineer)->get(route('accounts.expenses.create'))->assertOk()->assertSee('Lotus Villas')->assertDontSee('Green Heights');
        $this->post(route('accounts.expenses.store'), $expense)->assertSessionHasErrors('files');
        $this->post(route('accounts.expenses.store'), ['project_id' => 2, 'files' => [$this->photo()]] + $expense)->assertSessionHasErrors('project_id');
        $this->post(route('accounts.expenses.store'), ['files' => [$this->photo()]] + $expense)->assertSessionHas('success');

        $bill = AccountBill::sole();
        $this->get(route('accounts.bills.index'))->assertForbidden();
        $this->get(route('engineer-dashboard'));
        $this->actingAs($this->accountant)->get(route('accounts.bills.index', ['tab' => 'check']))->assertOk()->assertSee('Engineer');
        $this->pay($bill, 850)->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.bills.send-back', $bill), ['reason' => 'Photo is not clear'])->assertSessionHas('success');

        $this->actingAs($this->engineer)->get(route('accounts.expenses.index'))->assertOk()->assertSee('Photo is not clear');
        $this->put(route('accounts.expenses.update', $bill), ['amount' => 800] + $expense)->assertSessionHas('success');
        $this->actingAs($this->accountant)->patch(route('accounts.bills.check', $bill))->assertSessionHas('success');
        $this->pay($bill, 800, ['files' => [$this->photo()]])->assertSessionHas('success');

        $proof = AccountFile::whereNotNull('account_payment_id')->sole();
        $this->actingAs($this->engineer)->get(route('accounts.expenses.index'))->assertOk()->assertSee('₹800.00 paid on')->assertSee(route('accounts.files.show', $proof));
        $this->get(route('accounts.files.show', $proof))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->put(route('accounts.expenses.update', $bill), $expense)->assertStatus(422);
        $other = $this->user('Engineer', 'Other');
        $this->actingAs($other)->get(route('accounts.files.show', $proof))->assertForbidden();
        $this->get(route('accounts.expenses.edit', $bill))->assertNotFound();
    }

    public function test_the_ceo_approves_above_the_limit_before_it_is_paid(): void
    {
        $bill = $this->bill(2000.01);
        $this->assertSame('Not needed', $this->bill(2000)->approval);
        $this->pay($bill, 100)->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.approvals.approve', $bill), ['amount' => 2000.01])->assertForbidden();

        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('Landlord');
        $this->patch(route('accounts.approvals.approve', $bill), ['amount' => 1000])->assertSessionHas('error');
        $this->patch(route('accounts.approvals.reject', $bill), ['reason' => 'Ask for a lower rent'])->assertSessionHas('success');
        $this->get(route('accounts.bills.create'))->assertForbidden();

        $this->actingAs($this->accountant)->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Ask for a lower rent');
        $this->pay($bill, 100)->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.bills.ask-again', $bill))->assertSessionHas('success');
        $this->actingAs($this->ceo)->patch(route('accounts.approvals.approve', $bill), ['amount' => 2000.01])->assertSessionHas('success');

        // In parts, never more than is left. A higher amount needs a new approval.
        $this->actingAs($this->accountant);
        $this->pay($bill, 1500)->assertSessionHas('success');
        $this->pay($bill, 501, ['reference' => 'UPI-2'])->assertSessionHasErrors('amounts');
        $this->put(route('accounts.bills.update', $bill), $this->other(3000))->assertSessionHas('success');
        $this->assertSame('Waiting', $bill->fresh()->approval);
        $this->put(route('accounts.bills.update', $bill), $this->other(1000))->assertSessionHasErrors('amount');
    }

    public function test_a_phone_approval_is_confirmed_by_the_ceo_later(): void
    {
        $bill = $this->bill(5000);
        $this->patch(route('accounts.bills.by-call', $bill), ['note' => 'CEO by phone at 4 pm'])->assertSessionHas('success');
        $this->pay($bill, 1000)->assertSessionHas('success');

        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('CEO by phone at 4 pm');
        $this->patch(route('accounts.approvals.confirm-call', $bill))->assertSessionHas('success');
        $this->assertSame([$this->ceo->id, true], [$bill->fresh()->approved_by, $bill->fresh()->call_confirmed_at !== null]);
        $this->patch(route('accounts.approvals.confirm-call', $bill))->assertStatus(422);
    }

    public function test_one_payment_covers_several_bills_and_can_be_cancelled(): void
    {
        $rent = $this->bill(1000);
        $power = $this->bill(700);
        $stranger = $this->bill(500, ['payee_name' => 'Someone else']);

        $this->get(route('accounts.payments.create', ['bill' => $rent->id]))->assertOk()->assertSee($power->number)->assertDontSee(route('accounts.bills.show', $stranger));
        $this->payMany([$rent->id => 1000, $stranger->id => 500])->assertSessionHasErrors('amounts');
        $this->payMany([$rent->id => 1000, $power->id => 200], ['reference' => null])->assertSessionHasErrors('reference');
        $this->payMany([$rent->id => 1000, $power->id => 200, $stranger->id => null])->assertSessionHas('success');
        $this->payMany([$power->id => 500])->assertSessionHasErrors('reference');

        $payment = AccountPayment::sole();
        $this->assertEquals([1200, 'Paid', 500], [$payment->amount, $rent->fresh()->state, $power->fresh()->balance]);
        $this->get(route('accounts.payments.show', $payment))->assertOk()->assertSee('Share proof');
        $this->get(route('accounts.payments.index', ['proof' => 'missing']))->assertOk()->assertSee($payment->number);
        $this->post(route('accounts.payments.files', $payment), ['files' => [$this->photo()]])->assertSessionHas('success');
        $this->get(route('accounts.payments.index', ['proof' => 'missing']))->assertOk()->assertDontSee($payment->number);

        $this->patch(route('accounts.bills.cancel', $rent), ['reason' => 'Wrong'])->assertSessionHasErrors('reason');
        $this->patch(route('accounts.payments.cancel', $payment), ['reason' => 'Bank returned it'])->assertSessionHas('success');
        $this->assertEquals([1000, 700], [$rent->fresh()->balance, $power->fresh()->balance]);
        $this->patch(route('accounts.bills.cancel', $rent), ['reason' => 'Wrong'])->assertSessionHas('success');

        $this->assertGreaterThan(8, DB::table('audit_logs')->where('module', 'Accounts')->count());
        $this->expectException(LogicException::class);
        $rent->delete();
    }

    public function test_a_contractors_advance_is_taken_off_the_next_bill(): void
    {
        $advance = $this->bill(1500, ['kind' => 'Contractor advance', 'contractor_id' => 1]);
        $work = $this->bill(1800, ['kind' => 'Contractor bill', 'contractor_id' => 1]);
        $adjust = ['method' => AccountPayment::FROM_ADVANCE, 'reference' => null, 'money_account_id' => null];
        $this->pay($work, 500, $adjust)->assertSessionHasErrors('amounts');
        $this->pay($advance, 1500)->assertSessionHas('success');

        $this->get(route('accounts.payments.create', ['bill' => $work->id]))->assertOk()->assertSee('Advance adjusted');
        $this->pay($work, 1501, $adjust)->assertSessionHasErrors('amounts');
        $this->pay($work, 1000, $adjust)->assertSessionHas('success');
        $this->get(route('accounts.balances'))->assertOk()->assertSee('₹800.00')->assertSee('₹500.00');
        $this->patch(route('accounts.payments.cancel', $advance->lines()->sole()->payment), ['reason' => 'Wrong'])->assertSessionHasErrors('reason');
    }

    public function test_a_vendors_bill_number_is_entered_only_once(): void
    {
        $this->billed($this->receipt(1), 'B-1', 1, 100);
        $bill = AccountBill::sole();
        $old = ['kind' => 'Vendor bill', 'vendor_id' => 1, 'payee_name' => null, 'bill_date' => '2026-12-01'];
        $this->post(route('accounts.bills.store'), ['bill_number' => 'B-1'] + $old + $this->other(900))->assertSessionHasErrors('bill_number');
        $this->post(route('accounts.bills.store'), ['bill_number' => 'B-0'] + $old + $this->other(900))->assertSessionHas('success');
        $this->assertSame('2026-12-31', AccountBill::latest('id')->first()->due_date->format('Y-m-d'));
        $this->patch(route('accounts.bills.cancel', $bill), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->get(route('accounts.bills.edit', $bill))->assertStatus(422);

        $this->expectExceptionMessage('already entered in Accounts');
        $this->billed($this->receipt(1), 'B-0', 1, 100);
    }

    public function test_every_page_and_export_opens_and_the_waiting_list_counts(): void
    {
        $this->bill(5000, ['payee_name' => '=1+1']);
        $this->pay($this->bill(100), 100, ['reference' => '412345678901234567'])->assertSessionHas('success');
        foreach (['bills.index', 'bills.create', 'payments.index', 'balances', 'money-accounts.index', 'expenses.index'] as $page) {
            $this->get(route('accounts.'.$page))->assertOk();
        }
        foreach (['pay', 'overdue', 'waiting', 'check', 'paid', 'cancelled', 'all'] as $tab) {
            $this->get(route('accounts.bills.index', ['tab' => $tab, 'search' => 'bill-0001', 'kind' => 'Other', 'project_id' => 1]))->assertOk();
        }
        $labels = fn (User $user) => collect(WaitingForYou::for($user))->pluck('count', 'label')->all();
        $this->assertSame(['Payments without proof' => 1], $labels($this->accountant));
        $this->assertSame(['Payments to approve' => 1], $labels($this->ceo));

        $this->get(route('accounts.bills.export'))->assertOk();
        $file = $this->get(route('accounts.payments.export'))->assertOk()->getFile()->getPathname();
        $sheet = IOFactory::load($file)->getActiveSheet();
        $this->assertSame(['412345678901234567', 100], [$sheet->getCell('F2')->getValue(), (int) $sheet->getCell('K2')->getValue()]);
        $this->actingAs($this->engineer)->get(route('accounts.payments.index'))->assertForbidden();
    }

    public function test_a_charge_already_paid_by_accounts_asks_for_its_payment(): void
    {
        $this->billed($this->receipt(1), 'B-9', 10, 100, [['name' => 'Unloading charges', 'amount' => 150, 'paid_by' => 'Accounts by UPI']]);
        $bill = AccountBill::where('kind', 'Other')->sole();

        $this->assertSame('Enter payment', $bill->state);
        $this->get(route('accounts.bills.index'))->assertOk()->assertSee('Enter payment');
        $this->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Do not pay it again');
        $this->get(route('accounts.payments.create', ['bill' => $bill->id]))->assertOk()->assertSee('Do not pay it again');
        $this->pay($bill, 150)->assertSessionHas('success');
        $this->assertSame('Paid', $bill->fresh()->state);
    }

    private function user(string $role, ?string $name = null): User
    {
        return User::forceCreate(['name' => $name ?? $role, 'email' => ($name ?? $role).'@example.test', 'password' => 'x', 'role_id' => Role::where('name', $role)->value('id'), 'account_status' => 'Active', 'must_change_password' => 0]);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('proof.jpg');
    }

    private function receipt(int $projectId): MaterialReceived
    {
        $receipt = MaterialReceived::forceCreate(['project_id' => $projectId, 'user_id' => $this->engineer->id, 'vendor_id' => 1, 'status' => 'Approved', 'received_date' => '2026-12-31']);
        DB::table('material_received_items')->insert(['material_received_id' => $receipt->id, 'material_type_id' => 1, 'accepted_quantity' => 10]);

        return $receipt;
    }

    private function billed(MaterialReceived $receipt, string $number, int $quantity, int $rate, array $separate = []): void
    {
        $receipt = MaterialReceived::with(['items', 'charges'])->find($receipt->id);
        DB::transaction(fn () => app(ReceiptBillService::class)->save($receipt, [
            'bill_number' => $number, 'bill_total' => $quantity * $rate,
            'items' => [['id' => $receipt->items[0]->id, 'rate' => $rate, 'amount' => $quantity * $rate]], 'separate' => $separate,
        ]));
    }

    private function other(float $amount): array
    {
        return ['kind' => 'Other', 'payee_name' => 'Landlord', 'category' => 'Rent', 'bill_date' => '2026-12-31', 'due_date' => null, 'amount' => $amount];
    }

    private function bill(float $amount, array $values = []): AccountBill
    {
        $this->post(route('accounts.bills.store'), $values + $this->other($amount))->assertSessionHas('success');

        return AccountBill::latest('id')->first();
    }

    private function pay(AccountBill $bill, float $amount, array $values = []): TestResponse
    {
        return $this->payMany([$bill->id => $amount], $values);
    }

    private function payMany(array $amounts, array $values = []): TestResponse
    {
        return $this->post(route('accounts.payments.store'), $values + ['amounts' => $amounts, 'paid_on' => today()->format('Y-m-d'), 'method' => 'UPI', 'money_account_id' => 1, 'reference' => 'UPI-1']);
    }
}
