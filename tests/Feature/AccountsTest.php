<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\AccountFile;
use App\Models\AccountPayment;
use App\Models\AccountPaymentLine;
use App\Models\AccountSetting;
use App\Models\ExpenseInstruction;
use App\Models\ExpenseType;
use App\Models\MaterialReceived;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorRelease;
use App\Services\ReceiptBillService;
use App\Support\Navigation;
use App\Support\TestingMode;
use App\Support\WaitingForYou;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'vendors' => [['vendor_name', 'vendor_code', 'contact_person', 'mobile', 'alternate_mobile', 'email', 'address', 'city', 'state', 'pincode', 'gst_number', 'pan_number', 'payment_terms', 'remarks'], ['credit_days', 'material_category_id']],
            'material_categories' => [['category_name'], []],
            'contractors' => [['contractor_name', 'mobile'], []],
            'unit_masters' => [['unit_name', 'unit_code'], []],
            'material_types' => [['material_type_name'], []],
            'material_variants' => [['variant_name'], []],
            'material_specifications' => [['specification_name'], []],
            'material_grades' => [['grade_name'], []],
            'brand_masters' => [['brand_name'], []],
            'pending_material_classifications' => [['status'], []],
            'purchase_order_items' => [['product_name'], ['discount_percent']],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'vendor_name', 'bill_number', 'received_date', 'status', 'accountant_verification_status', 'accountant_verified_at'], ['project_id', 'user_id', 'vendor_id', 'accountant_verified_by', 'subtotal', 'tax_amount', 'other_charges', 'grand_total']],
            'material_received_items' => [[], ['material_received_id', 'purchase_order_item_id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id', 'pending_material_classification_id', 'accepted_quantity', 'rate', 'discount_amount', 'tax_percent', 'tax_amount', 'line_amount', 'sort_order']],
            'material_received_charges' => [['name', 'paid_to', 'paid_by'], ['material_received_id', 'paid_separately', 'amount', 'tax_percent', 'tax_amount']],
            'labours' => [['full_name', 'wage_basis'], ['current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'weekly_labour_payment_registers' => [['register_number', 'status'], []],
            'material_received_photos' => [['photo_type', 'file_path', 'original_name', 'mime_type', 'caption'], ['material_received_id', 'material_received_item_id', 'uploaded_by', 'sort_order']],
        ]);
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        DB::table('roles')->insert([['name' => 'Admin'], ['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'Engineer']]);
        (require database_path('migrations/2027_01_02_100000_create_accounts_tables.php'))->up();
        (require database_path('migrations/2027_01_02_150000_create_contractor_work_tables.php'))->up();
        DB::table('permissions')->insert(array_map(fn (string $name): array => ['name' => $name, 'is_active' => 1], ['vendors.view', 'weekly_labour_payments.view', 'weekly_labour_payments.mark_paid', 'weekly_labour_payments.approve']));
        (require database_path('migrations/2027_01_02_220000_create_vendor_releases.php'))->up();
        (require database_path('migrations/2027_01_02_240000_send_every_expense_to_the_ceo.php'))->up();
        (require database_path('migrations/2027_01_03_140000_create_expense_types.php'))->up();
        (require database_path('migrations/2027_01_03_160000_add_pay_by_and_sites_to_account_bills.php'))->up();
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
        $this->pay($bill, 800, ['files' => [$this->photo()]])->assertSessionHasErrors('amounts');
        $this->approved($bill)->pay($bill, 800, ['files' => [$this->photo()]])->assertSessionHas('success');

        $proof = AccountFile::whereNotNull('account_payment_id')->sole();
        $this->actingAs($this->engineer)->get(route('accounts.expenses.index'))->assertOk()->assertSee('₹800.00 paid on')->assertSee(route('accounts.files.show', $proof));
        $this->get(route('accounts.files.show', $proof))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->put(route('accounts.expenses.update', $bill), $expense)->assertStatus(422);
        $other = $this->user('Engineer', 'Other');
        $this->actingAs($other)->get(route('accounts.files.show', $proof))->assertForbidden();
        $this->get(route('accounts.expenses.edit', $bill))->assertNotFound();
    }

    public function test_every_expense_is_approved_by_the_ceo_before_it_is_paid(): void
    {
        $bill = $this->bill(2000.01);
        $this->assertSame('Waiting', $this->bill(10, ['payee_name' => 'Tea'])->approval);
        $this->pay($bill, 100)->assertSessionHasErrors('amounts');
        $this->approve([$bill->id => 2000.01])->assertForbidden();

        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('Landlord');
        $this->approve([$bill->id => 2000.01], [$bill->id => 1000])->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.approvals.reject', $bill), ['reason' => 'Ask for a lower rent'])->assertSessionHas('success');
        $this->get(route('accounts.bills.create'))->assertForbidden();

        $this->actingAs($this->accountant)->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Ask for a lower rent');
        $this->pay($bill, 100)->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.bills.ask-again', $bill))->assertSessionHas('success');
        $this->actingAs($this->ceo)->approve([$bill->id => 2000.01])->assertSessionHas('success');

        // In parts, never more than is left. A higher amount needs a new approval.
        $this->actingAs($this->accountant);
        $this->pay($bill, 1500)->assertSessionHas('success');
        $this->pay($bill, 501, ['reference' => 'UPI-2'])->assertSessionHasErrors('amounts');
        $this->put(route('accounts.bills.update', $bill), $this->other(3000))->assertSessionHas('success');
        $this->assertSame('Waiting', $bill->fresh()->approval);
        $this->put(route('accounts.bills.update', $bill), $this->other(1000))->assertSessionHasErrors('amount');

        // Money approved for one person cannot go to another.
        $other = $this->bill(100);
        $this->approved($other)->put(route('accounts.bills.update', $other), ['payee_name' => 'Nobody'] + $this->other(100))->assertSessionHas('success');
        $this->assertSame('Waiting', $other->fresh()->approval);
    }

    public function test_small_amounts_for_materials_need_no_approval(): void
    {
        $claim = ['bill_date' => today()->format('Y-m-d'), 'project_id' => 1, 'category' => 'Materials', 'description' => 'Nails'];
        $this->actingAs($this->engineer);
        foreach ([2000, 2001] as $amount) {
            $this->post(route('accounts.expenses.store'), ['amount' => $amount, 'files' => [$this->photo()]] + $claim)->assertSessionHas('success');
        }
        [$small, $large] = AccountBill::orderBy('id')->get()->all();
        $this->actingAs($this->accountant)->get(route('accounts.bills.show', $small))->assertOk()->assertSee('Entered as materials');
        $this->patch(route('accounts.bills.check', $small))->assertSessionHas('success', 'BILL-0001 is checked. It can be paid now.');
        $this->patch(route('accounts.bills.check', $large))->assertSessionHas('success', 'BILL-0002 is checked. It now waits for the CEO’s approval.');
        $this->pay($small, 2000)->assertSessionHas('success');
        $this->pay($large, 2001, ['reference' => 'UPI-2'])->assertSessionHasErrors('amounts');

        // Auto and hamali on a delivery belong to the materials too.
        $this->billed($this->receipt(1), 'B-1', 1, 100, [['name' => 'Hamali', 'amount' => 150, 'paid_to' => 'Team', 'paid_by' => 'Not paid yet']]);
        $this->assertSame('Not needed', AccountBill::where('kind', 'Other')->sole()->approval);
    }

    public function test_the_ceo_approves_several_at_once_and_can_lower_an_amount(): void
    {
        [$power, $net, $phone] = [$this->monthly('Electricity Bills', 5000), $this->monthly('Internet Bill', 900), $this->monthly('Phone Bill', 300)];
        $left = [$power->id => 5000, $net->id => 900, $phone->id => 300];
        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('Electricity Bills')->assertSee('6,200.00');
        $this->approve([$power->id => 5001, $net->id => 900], $left)->assertSessionHasErrors('amounts');
        $this->patch(route('accounts.approvals.approve'), ['amounts' => $left, 'left' => $left])->assertSessionHasErrors('bills');
        $this->assertSame('Waiting', $net->fresh()->approval);
        $this->approve([$power->id => 3000, $net->id => 900], $left, [$power->id => 'Pay the rest after the meter is checked'])->assertSessionHas('success', '2 payments are approved, ₹3,900.00 in all.');
        // The button of one row approves only that row.
        $this->patch(route('accounts.approvals.approve'), ['only' => $phone->id, 'bills' => [$net->id], 'amounts' => $left, 'left' => $left])->assertSessionHas('success');

        $this->actingAs($this->accountant)->get(route('accounts.bills.show', $power))->assertOk()->assertSee('after the meter is checked')->assertSee('Ask the CEO for the rest');
        $this->pay($power, 3001)->assertSessionHasErrors('amounts');
        $this->pay($power, 1000)->assertSessionHas('success');
        $this->assertEquals([2000, 0, 0], [$power->fresh()->payable_now, $power->fresh()->to_release, AccountBill::query()->forCeo()->count()]);

        // The rest is asked for, while the approved part can still be paid. Refusing it keeps that part.
        $this->pay($power, 2000, ['reference' => 'UPI-2'])->assertSessionHas('success');
        $this->assertSame('Rest not approved', $power->fresh()->state);
        $this->patch(route('accounts.bills.ask-again', $power))->assertSessionHas('success');
        $this->assertEquals([0, 2000, 'Waiting for CEO'], [$power->fresh()->payable_now, $power->fresh()->to_release, $power->fresh()->state]);
        $this->actingAs($this->ceo)->patch(route('accounts.approvals.reject', $power), ['reason' => 'Not now'])->assertSessionHas('success');
        $this->assertEquals(['Approved', 3000], [$power->fresh()->approval, $power->fresh()->approved_amount]);
        $this->actingAs($this->accountant)->patch(route('accounts.bills.ask-again', $power))->assertSessionHas('success');
        $this->actingAs($this->ceo)->approve([$power->id => 2000])->assertSessionHas('success');
        $this->actingAs($this->accountant)->pay($power, 2000, ['reference' => 'UPI-3'])->assertSessionHas('success');
        $this->assertSame('Paid', $power->fresh()->state);
    }

    public function test_monthly_expenses_hold_only_their_own_bill_types(): void
    {
        $december = ['bill_date' => '2026-12-15'];
        $this->approved($this->monthly('Electricity Bills', 4000, $december));
        $this->monthly('Electricity Bills', 1000, $december);
        $this->monthly('Internet Bill', 600, ['bill_date' => '2026-11-30']);
        // None of these belongs here.
        $this->bill(8000, $december);
        $this->bill(7000, ['kind' => 'Contractor advance', 'contractor_id' => 1] + $december);
        $this->bill(500, ['kind' => 'Engineer expense', 'user_id' => $this->engineer->id, 'category' => 'Fuel'] + $december);
        $this->billed($this->receipt(1), 'S-1', 1, 1500, [['name' => 'Hamali', 'amount' => 150, 'paid_to' => 'Team', 'paid_by' => 'Not paid yet']]);

        $page = $this->actingAs($this->ceo)->get(route('accounts.monthly.index', ['month' => '2026-12', 'topic' => 'Electricity Bills']))->assertOk()->assertSee('Write an instruction')->assertDontSee('Add a bill')->assertDontSee('New expense type');
        $this->assertSame(['Salaries', 'Rent', 'Groceries Bills', 'Phone Bill', 'Internet Bill', 'Electricity Bills', 'Software Bills', 'Miscellaneous Bills'], $page->viewData('rows')->pluck('topic')->all());
        $rows = $page->viewData('rows')->keyBy('topic');
        $this->assertEquals([5000, 2, 1000], [$rows['Electricity Bills']['amount'], $rows['Electricity Bills']['count'], $rows['Electricity Bills']['waiting']]);
        $this->assertEquals([0, 600, 5000], [$rows['Internet Bill']['amount'], $rows['Internet Bill']['before'], $page->viewData('total')['amount']]);

        $this->post(route('accounts.monthly.store'), ['month' => '2026-12', 'topic' => 'Electricity Bills', 'text' => 'Switch off the site lights by 7 pm'])->assertSessionHas('success');
        $this->actingAs($this->accountant)->post(route('accounts.monthly.store'), ['month' => '2026-12', 'text' => 'x'])->assertForbidden();
        $this->assertSame(1, collect(WaitingForYou::for($this->accountant))->pluck('count', 'label')['Instructions from the CEO']);
        $this->get(route('accounts.bills.index'))->assertOk()->assertSee('Switch off the site lights by 7 pm')->assertSee('December 2026');
        $note = ExpenseInstruction::sole();
        $this->patch(route('accounts.monthly.note', $note))->assertSessionHas('success');
        $this->get(route('accounts.bills.index'))->assertDontSee('Switch off the site lights');
        $this->actingAs($this->ceo)->get(route('accounts.monthly.index', ['month' => '2026-12']))->assertOk()->assertSee('Noted by Accountant');
        $this->actingAs($this->engineer)->get(route('accounts.monthly.index'))->assertForbidden();
    }

    public function test_a_missing_bill_type_is_added_from_the_form_only_once(): void
    {
        $this->get(route('accounts.bills.create', ['kind' => 'Monthly expense']))->assertOk()->assertSee('Add a monthly bill')->assertSee('Groceries Bills')->assertSee('name="files[]"', false)->assertDontSee('What is it?');
        $add = fn (string $name) => $this->post(route('accounts.bills.store'), ['kind' => 'Monthly expense', 'expense_type' => 'new', 'new_type' => $name] + $this->other(50));
        foreach (['', 'Bills', 'salary', 'Phone bills', 'Electrcity', 'internet'] as $name) {
            $add($name)->assertSessionHasErrors('new_type');
        }
        $this->post(route('accounts.bills.store'), ['kind' => 'Monthly expense', 'expense_type' => 'Cement'] + $this->other(50))->assertSessionHasErrors('expense_type');
        $add(' water   bill')->assertSessionHas('success');
        $bill = AccountBill::sole();
        $this->assertSame(['Monthly expense', 'Water bill', 'Waiting'], [$bill->kind, $bill->category, $bill->approval]);
        $this->monthly('Water bill', 70);
        $this->assertSame(9, ExpenseType::count());
        $this->get(route('accounts.bills.edit', $bill))->assertOk()->assertSee('Water bill');

        // The same type under "Other" would be missing in Monthly Expenses.
        $this->post(route('accounts.bills.store'), ['category' => 'Electricity'] + $this->other(50))->assertSessionHasErrors('category');
    }

    public function test_expenses_from_before_move_to_their_bill_type(): void
    {
        $bills = collect(['Salary', 'rent ', 'Electricity and water', 'Internet', 'Other', 'Fuel', 'Hamali'])->mapWithKeys(fn (string $name): array => [$name => $this->bill(100)->id]);
        foreach ($bills as $name => $id) {
            DB::table('account_bills')->where('id', $id)->update(['category' => $name]);
        }
        DB::table('material_received_charges')->insert(['name' => 'Other', 'account_bill_id' => $charge = $this->bill(90)->id]);
        DB::table('account_bills')->where('id', $charge)->update(['category' => 'Other']);
        Schema::drop('expense_types');
        (require database_path('migrations/2027_01_03_140000_create_expense_types.php'))->up();
        $this->assertSame(['Salaries', 'Rent', 'Electricity Bills', 'Internet Bill', 'Miscellaneous Bills'], AccountBill::where('kind', 'Monthly expense')->orderBy('id')->pluck('category')->all());
        $this->assertSame(['Fuel', 'Hamali', 'Other'], AccountBill::where('kind', 'Other')->orderBy('id')->pluck('category')->all());
    }

    public function test_unpaid_small_expenses_from_before_now_wait_for_the_ceo(): void
    {
        $paid = $this->bill(100);
        $this->approved($paid)->pay($paid, 100)->assertSessionHas('success');
        $unpaid = $this->bill(200);
        $nails = $this->bill(90, ['kind' => 'Engineer expense', 'user_id' => $this->engineer->id, 'category' => 'Small materials']);
        $this->billed($this->receipt(1), 'S-1', 1, 1500, [['name' => 'Hamali', 'amount' => 150, 'paid_to' => 'Team', 'paid_by' => 'Not paid yet']]);
        DB::table('account_bills')->update(['approval' => 'Not needed', 'approved_amount' => null]);
        Schema::drop('expense_instructions');
        (require database_path('migrations/2027_01_02_240000_send_every_expense_to_the_ceo.php'))->up();
        $this->assertSame(['Not needed', 'Waiting', 'Not needed'], [$paid->fresh()->approval, $unpaid->fresh()->approval, $nails->fresh()->approval]);
        $this->assertSame(1, AccountBill::where('approval', 'Waiting')->count());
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
        $this->approved($rent, $power, $stranger);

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
        $this->approved($advance, $work);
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

    public function test_the_accountant_gets_everything_in_accounts_but_no_approvals(): void
    {
        $this->assertTrue($this->accountant->hasPermission('weekly_labour_payments.view') && $this->accountant->hasPermission('weekly_labour_payments.mark_paid'));
        foreach (['weekly_labour_payments.approve', 'accounts.approve', 'contract_extras.approve'] as $approval) {
            $this->assertFalse($this->accountant->hasPermission($approval));
        }
    }

    public function test_every_page_and_export_opens_and_the_waiting_list_counts(): void
    {
        $this->bill(5000, ['payee_name' => '=1+1']);
        $small = $this->bill(100);
        $this->approved($small)->pay($small, 100, ['reference' => '412345678901234567'])->assertSessionHas('success');
        foreach (['bills.index', 'bills.create', 'payments.index', 'balances', 'money-accounts.index', 'expenses.index', 'monthly.index'] as $page) {
            $this->get(route('accounts.'.$page))->assertOk();
        }
        $search = ['search' => 'bill-0001', 'kind' => 'Other', 'project_id' => 1];
        foreach (['pay', 'overdue', 'soon', 'waiting', 'check', 'held'] as $tab) {
            $this->get(route('accounts.bills.index', ['tab' => $tab] + $search))->assertOk();
        }
        $this->get(route('accounts.bills.paid'))->assertOk();
        $this->assertSame('Bills Paid', Navigation::current()['title']);
        foreach (['paid', 'cancelled'] as $tab) {
            $this->get(route('accounts.bills.paid', ['tab' => $tab] + $search))->assertOk();
            $this->get(route('accounts.bills.index', ['tab' => $tab]))->assertRedirect(route('accounts.bills.paid', ['tab' => $tab]));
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
        $this->billed($this->receipt(1), 'B-9', 10, 100, [['name' => 'Unloading charges', 'amount' => 2500, 'paid_by' => 'Accounts by UPI']]);
        $bill = AccountBill::where('kind', 'Other')->sole();

        $this->assertSame('Enter payment', $bill->state);
        $this->get(route('accounts.bills.index'))->assertOk()->assertSee('Enter payment');
        $this->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Do not pay it again');
        $this->get(route('accounts.payments.create', ['bill' => $bill->id, 'paid' => 1]))->assertOk()->assertSee('Do not pay it again')->assertSee('approved it by phone');
        $this->pay($bill, 2500)->assertSessionHasErrors('amounts');
        $this->pay($bill, 2500, ['call_note' => 'CEO at noon'])->assertSessionHas('success');
        $this->assertSame(['Paid', true], [$bill->fresh()->state, $bill->fresh()->approved_by_call]);
    }

    public function test_the_ceo_releases_a_part_and_accounts_pays_only_that(): void
    {
        $this->billed($this->receipt(1), 'S-1', 10, 6000);
        $this->billed($this->receipt(1), 'S-2', 10, 4000);
        [$first, $second] = AccountBill::orderBy('id')->get()->all();
        $left = [$first->id => 60000, $second->id => 40000];
        $release = fn (array $amounts, array $seen) => $this->actingAs($this->ceo)->post(route('accounts.releases.store'), ['amounts' => $amounts, 'left' => $seen]);

        $this->post(route('accounts.releases.store'), ['amounts' => [$first->id => 1], 'left' => $left])->assertForbidden();
        $this->pay($first, 100)->assertSessionHasErrors('amounts');
        $this->actingAs($this->ceo)->get(route('accounts.releases.index'))->assertOk()->assertSee('Siddipet Cement')->assertSee('S-2');
        $this->get(route('accounts.approvals.index'))->assertOk()->assertDontSee('S-1')->assertSee('waits for you under Release to Vendors');
        $release([$first->id => 60001], $left)->assertSessionHasErrors('amounts');
        $release([$first->id => 45000, $second->id => ''], $left)->assertSessionHas('success');
        // The same page sent twice releases only once.
        $release([$first->id => 10000], $left)->assertSessionHasErrors('amounts');
        $this->assertEquals([45000, 15000, 0, 40000], [$first->fresh()->payable_now, $first->fresh()->to_release, $second->fresh()->payable_now, $second->fresh()->to_release]);

        $this->actingAs($this->accountant)->get(route('accounts.balances'))->assertOk()->assertSee('1,00,000.00')->assertSee('45,000.00');
        $this->get(route('accounts.payments.create', ['bill' => $first->id, 'all' => 1]))->assertOk()->assertSee('45,000.00 approved');
        $this->pay($first, 45001)->assertSessionHasErrors('amounts');
        $this->pay($first, 45000)->assertSessionHas('success');
        $this->pay($first, 1, ['reference' => 'UPI-2'])->assertSessionHasErrors('amounts');
        $this->assertSame(['Waiting for CEO', 15000.0], [$first->fresh()->state, $first->fresh()->balance]);
        $this->get(route('accounts.bills.index', ['tab' => 'waiting']))->assertOk()->assertSee('BILL-0001')->assertSee('BILL-0002');
        $this->assertSame(0, AccountBill::query()->payable()->count());

        // A higher bill keeps what was released, and only the rest waits. Money not paid yet can be taken back.
        $release([$first->id => 15000, $second->id => 5000], [$first->id => 15000, $second->id => 40000])->assertSessionHas('success');
        $receipt = MaterialReceived::where('bill_number', 'S-1')->sole();
        $this->billed($receipt, 'S-1', 10, 7000);
        $this->assertEquals([15000, 10000], [$first->fresh()->payable_now, $first->fresh()->to_release]);
        $this->patch(route('accounts.releases.take-back'), ['bills' => [$first->id, $second->id]])->assertSessionHas('success');
        $this->patch(route('accounts.releases.take-back'), ['bills' => [$first->id]])->assertSessionHasErrors('bills');
        $this->assertEquals([0, 25000, 0, 40000], [$first->fresh()->payable_now, $first->fresh()->to_release, $second->fresh()->payable_now, $second->fresh()->to_release]);
        $this->assertEquals([45000, 20000, -20000], VendorRelease::orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all());

        // Without the vendor changing, rejecting and asking again start over.
        $this->patch(route('accounts.approvals.reject', $second), ['reason' => 'Wrong rate'])->assertSessionHas('success');
        $release([$second->id => 1], [$second->id => 0])->assertSessionHasErrors('amounts');
        $this->actingAs($this->accountant)->patch(route('accounts.bills.ask-again', $second))->assertSessionHas('success');
        $this->assertSame(40000.0, $second->fresh()->to_release);
        $this->get(route('accounts.bills.show', $first))->assertOk()->assertSee('taken back');
    }

    public function test_an_urgent_bill_and_a_vendor_paid_after_a_phone_call(): void
    {
        $this->billed($this->receipt(1), 'S-1', 10, 6000);
        $this->billed($this->receipt(1), 'S-2', 1, 1500);
        [$bill, $small] = AccountBill::orderBy('id')->get()->all();
        $this->patch(route('accounts.bills.urgent', $small), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->patch(route('accounts.bills.urgent', $bill), ['reason' => 'Steel is stopped'])->assertSessionHas('success');
        $this->assertSame('Urgent: ₹60,000.00 to Siddipet Cement', $this->ceo->notifications()->sole()->data['title']);
        $labels = collect(WaitingForYou::for($this->ceo))->pluck('count', 'label')->all();
        $this->assertSame(['Urgent payments' => 1, 'Vendor bills to release' => 1], $labels);
        $this->actingAs($this->ceo)->get(route('accounts.releases.index'))->assertOk()->assertSee('Steel is stopped');
        $this->post(route('erp.notifications.open', $this->ceo->notifications()->sole()->id))->assertRedirect(route('accounts.bills.show', $bill->id));

        // Paid already: the phone approval is noted with the payment and confirmed later.
        $this->actingAs($this->accountant)->get(route('accounts.payments.create', ['bill' => $bill->id]))->assertRedirect();
        $this->get(route('accounts.payments.create', ['bill' => $bill->id, 'paid' => 1]))->assertOk()->assertSee('approved it by phone');
        $this->pay($bill, 20000)->assertSessionHasErrors('amounts');
        $this->pay($bill, 20000, ['call_note' => 'CEO at 4 pm'])->assertSessionHas('success');
        $this->assertEquals([0, 40000, true], [$bill->fresh()->payable_now, $bill->fresh()->to_release, $bill->fresh()->urgent_at !== null]);
        $this->patch(route('accounts.bills.by-call', $bill), ['note' => 'CEO at 5 pm', 'amount' => 10000])->assertSessionHas('success');
        $this->assertSame(10000.0, $bill->fresh()->payable_now);
        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('CEO at 5 pm');
        $this->patch(route('accounts.approvals.confirm-call', $bill))->assertSessionHas('success');

        // The small bill needs nobody. The payment day is only a reminder.
        $this->actingAs($this->accountant)->pay($small, 1500, ['reference' => 'UPI-3'])->assertSessionHas('success');
        $this->assertSame(2, AccountSetting::paymentDay());
        $this->actingAs($this->ceo)->patch(route('accounts.releases.day'), ['day' => ''])->assertSessionHas('success');
        $this->assertNull(AccountSetting::nextPaymentDate());
    }

    public function test_vendor_details_are_complete_on_a_new_vendor_and_filled_in_later_on_an_old_one(): void
    {
        $new = ['vendor_name' => 'Apex Steel', 'mobile' => '9000000001', 'address' => 'Plot 4', 'city' => 'Hyderabad', 'state' => 'Telangana', 'gst_number' => '27 aapfu0939f1zv', 'no_gst' => 0];
        $this->get(route('vendors.create'))->assertOk();
        $this->post(route('vendors.store'), ['gst_number' => '', 'city' => ''] + $new)->assertSessionHasErrors(['gst_number', 'city']);
        $this->post(route('vendors.store'), ['gst_number' => '27AAPFU0939F1ZX'] + $new)->assertSessionHasErrors('gst_number');
        $this->post(route('vendors.store'), $new)->assertSessionHas('success');
        $vendor = Vendor::where('vendor_name', 'Apex Steel')->sole();
        $this->assertSame(['27AAPFU0939F1ZV', 'AAPFU0939F', ['Bank account or UPI']], [$vendor->gst_number, $vendor->pan_number, $vendor->missing]);
        $this->post(route('vendors.store'), ['vendor_name' => 'Apex again'] + $new)->assertSessionHasErrors('gst_number');

        // An old vendor is saved with whatever is known, also with an old GST number that is not correct.
        $old = Vendor::find(1);
        DB::table('vendors')->where('id', 1)->update(['gst_number' => 'OLD-1']);
        $this->assertSame(2, Vendor::query()->incomplete()->count());
        $values = ['vendor_name' => 'Siddipet Cement', 'mobile' => '9', 'is_active' => 1, 'gst_number' => 'OLD-1', 'no_gst' => 0, 'upi_id' => 'cement@okbank', 'credit_days' => 30];
        $this->put(route('vendors.update', $vendor), ['upi_id' => 'apex@okbank', 'is_active' => 1, 'next' => 1] + $new)->assertRedirect(route('vendors.edit', 1));
        $this->put(route('vendors.update', $old), $values)->assertSessionHas('success');
        $this->assertSame(['Address', 'City', 'State', 'PAN'], $old->fresh()->missing);
        $this->put(route('vendors.update', $old), ['no_gst' => 1, 'pan_number' => 'ABCDE1234F', 'address' => 'x', 'city' => 'y', 'state' => 'z'] + $values)->assertSessionHas('success');
        $this->assertSame([], $old->fresh()->missing);
        $this->assertSame(0, Vendor::query()->incomplete()->count());
        $this->get(route('vendors.index', ['missing' => 1]))->assertOk()->assertSee('No vendor found');
        $this->get(route('vendors.index'))->assertOk()->assertSee('Has none');
    }

    public function test_a_delivery_bill_is_marked_partly_paid_and_moves_to_bills_paid_at_the_end(): void
    {
        $this->travelTo('2027-01-02 12:00');
        $this->accountant->role->permissions()->attach(Permission::create(['name' => 'material_received.accountant_verify', 'is_active' => true])->id);
        $this->actingAs($this->accountant->fresh());
        $receipt = $this->receipt(1);
        $values = ['bill_number' => 'S-1', 'bill_total' => 50000, 'items' => [['id' => $receipt->items()->value('id'), 'rate' => 5000, 'amount' => 50000]]];
        $verify = fn (array $more) => $this->patch(route('material-received.accountant-verify', $receipt), $more + $values);

        $verify(['payment' => 'partly'])->assertSessionHasErrors('part_amount');
        $verify(['payment' => 'partly', 'part_amount' => 50000])->assertSessionHasErrors('part_amount');
        $verify(['payment' => 'unpaid', 'pay_by' => '2026-12-30'])->assertSessionHasErrors('pay_by');
        $this->assertSame(0, AccountBill::count());

        $verify(['payment' => 'partly', 'part_amount' => 20000, 'pay_by' => '2027-01-04'])->assertRedirect(route('accounts.payments.create', ['bill' => 1, 'paid' => 1, 'amount' => 20000]));
        $bill = AccountBill::sole();
        $this->assertSame(['2027-01-04', 'In 2 days'], [$bill->due_date->format('Y-m-d'), $bill->pay_by_note]);
        $this->assertEquals(20000, $this->get(route('accounts.payments.create', ['bill' => 1, 'paid' => 1, 'amount' => 20000]))->assertOk()->viewData('part'));
        $this->pay($bill, 20000, ['call_note' => 'CEO at noon'])->assertSessionHas('success');

        // Partly paid: it stays in Bills to Pay. Correcting the amounts keeps the date that was chosen.
        $this->get(route('accounts.bills.index'))->assertOk()->assertSee('₹20,000.00 paid')->assertSee('In 2 days');
        $this->get(route('accounts.bills.index', ['tab' => 'soon']))->assertSee('BILL-0001');
        $this->get(route('accounts.bills.paid'))->assertOk()->assertDontSee('BILL-0001');
        $this->billed($receipt, 'S-1', 10, 5000);
        $this->assertSame('2027-01-04', $bill->fresh()->due_date->format('Y-m-d'));
        $this->actingAs($this->ceo)->get(route('accounts.releases.index'))->assertOk()->assertSee('In 2 days');
        $this->patch(route('accounts.bills.pay-by', $bill), ['pay_by' => '2027-01-05'])->assertForbidden();

        $this->actingAs($this->accountant)->patch(route('accounts.bills.pay-by', $bill), ['pay_by' => '2027-01-03'])->assertSessionHas('success', 'BILL-0001 is to be paid by 03 Jan 2027.');
        $this->patch(route('accounts.bills.pay-by', $bill), ['pay_by' => ''])->assertSessionHas('success');
        $this->assertSame('2027-01-30', $bill->fresh()->due_date->format('Y-m-d'));
        $this->pay($bill, 30000, ['call_note' => 'CEO at 4 pm', 'reference' => 'UPI-2'])->assertSessionHas('success');
        $this->get(route('accounts.bills.index'))->assertDontSee('BILL-0001');
        $this->get(route('accounts.bills.paid'))->assertOk()->assertSee('BILL-0001')->assertSee('in 2 parts')->assertSee('UPI-2');
    }

    public function test_small_site_expenses_are_entered_as_paid_and_larger_ones_go_to_the_ceo(): void
    {
        $move = ['kind' => 'Site expense', 'site_type' => 'Auto for shifting material', 'from_site' => 2, 'project_id' => 1, 'bill_date' => today()->format('Y-m-d'), 'amount' => 800, 'payment' => 'paid',
            'paid_on' => today()->format('Y-m-d'), 'method' => 'UPI', 'money_account_id' => 1, 'reference' => 'AUTO-1'];
        $add = fn (array $values = []) => $this->post(route('accounts.bills.store'), $values + $move);
        $this->get(route('accounts.bills.create'))->assertOk()->assertSee('Auto for shifting labour')->assertSee('name="proof[]"', false);

        $add(['from_site' => 1])->assertSessionHasErrors('from_site');
        $add(['from_site' => ''])->assertSessionHasErrors('from_site');
        $add(['project_id' => ''])->assertSessionHasErrors('project_id');
        $add(['reference' => ''])->assertSessionHasErrors('reference');
        $add(['site_type' => 'other', 'site_other' => 'Salary'])->assertSessionHasErrors('site_other');
        $this->assertSame(0, AccountBill::count());

        $add(['proof' => [$this->photo()]])->assertSessionHas('success', 'BILL-0001 is saved as paid.');
        $bill = AccountBill::sole();
        $this->assertSame(['Paid', 'Not needed', 'from Green Heights', 'Auto for shifting material', 1], [$bill->state, $bill->approval, $bill->moved_from, $bill->payee_name, AccountFile::whereNotNull('account_payment_id')->count()]);
        $this->get(route('accounts.bills.show', $bill))->assertOk()->assertSee('Green Heights');
        $this->get(route('accounts.bills.paid'))->assertOk()->assertSee('from Green Heights');
        $this->get(route('accounts.bills.edit', $bill))->assertOk();
        // The same reference again is refused, and the expense is not left behind unpaid.
        $add()->assertSessionHasErrors('reference');
        $this->assertSame(1, AccountBill::count());

        // Above the limit it needs the CEO, by phone when it is paid already.
        $add(['amount' => 2001, 'reference' => 'A-2'])->assertSessionHasErrors('call_note');
        $add(['amount' => 2001, 'reference' => 'A-2', 'call_note' => 'CEO at 10 am'])->assertSessionHas('success');
        $this->assertSame([true, 'Paid'], [AccountBill::latest('id')->first()->approved_by_call, AccountBill::latest('id')->first()->state]);
        $add(['amount' => 2001, 'payment' => 'unpaid', 'site_type' => 'Food on site'])->assertSessionHas('success');
        $food = AccountBill::latest('id')->first();
        $this->assertSame(['Waiting', null], [$food->approval, $food->from_project_id]);
        $add(['amount' => 2000, 'payment' => 'unpaid', 'site_type' => 'other', 'site_other' => 'machinery hire', 'from_site' => 'office'])->assertSessionHas('success');
        $hire = AccountBill::latest('id')->first();
        $this->assertSame(['Not needed', 'Machinery hire', 'To pay'], [$hire->approval, $hire->category, $hire->state]);
        $this->actingAs($this->ceo)->get(route('accounts.approvals.index'))->assertOk()->assertSee('Food on site')->assertDontSee('Machinery hire');
        $this->get(route('accounts.monthly.index'))->assertOk()->assertDontSee('Food on site');
    }

    public function test_the_ceo_changes_the_approval_limit_for_new_bills(): void
    {
        $this->get(route('accounts.approval-limit.edit'))->assertForbidden();
        $this->patch(route('accounts.approval-limit.update'), ['limit' => 9000])->assertForbidden();
        $site = ['kind' => 'Site expense', 'site_type' => 'Site cleaning', 'project_id' => 1, 'payment' => 'unpaid'];
        $waiting = $this->bill(3000, $site);

        $this->actingAs($this->ceo)->get(route('accounts.approval-limit.edit'))->assertOk()->assertSee('value="2000"', false)->assertSee('Not changed yet');
        $this->patch(route('accounts.approval-limit.update'), ['limit' => -1])->assertSessionHasErrors('limit');
        $this->patch(route('accounts.approval-limit.update'), ['limit' => 3000])->assertSessionHas('success');
        $this->get(route('accounts.approval-limit.edit'))->assertOk()->assertSee('₹2,000.00')->assertSee('₹3,000.00');

        $this->actingAs($this->accountant)->get(route('accounts.bills.create'))->assertOk()->assertSee('Up to ₹3,000.00');
        $this->assertSame(['Waiting', 'Not needed', 'Waiting'], [$waiting->fresh()->approval, $this->bill(3000, $site)->approval, $this->bill(3001, $site)->approval]);
        $this->assertSame('Waiting', $this->monthly('Internet Bill', 100)->approval);
        $this->billed($this->receipt(1), 'S-1', 10, 300);
        $this->assertSame('Not needed', AccountBill::where('kind', 'Vendor bill')->sole()->approval);
    }

    public function test_several_monthly_bills_are_added_under_their_type(): void
    {
        $this->travelTo('2027-01-02 12:00');
        $this->monthly('Rent', 15000, ['payee_name' => 'Siddipet office', 'bill_date' => '2026-12-05', 'project_id' => 1]);
        $this->monthly('Rent', 12000, ['payee_name' => 'Siddipet office', 'bill_date' => '2026-11-05']);
        $this->monthly('Rent', 9000, ['payee_name' => 'Old godown', 'bill_date' => '2026-08-05']);
        $lines = fn (string $month) => $this->get(route('accounts.monthly.index', ['month' => $month]))->assertOk()->viewData('rows')->firstWhere('topic', 'Rent')['lines'];
        $this->assertSame([['name' => 'Siddipet office', 'project_id' => 1, 'amount' => 15000.0, 'note' => 'Last ₹15,000.00, 05 Dec 2026']], $lines('2027-01'));

        $add = fn (array $rows, array $values = []) => $this->post(route('accounts.monthly.add'), $values + ['month' => '2027-01', 'topic' => 'Rent', 'bill_date' => '2027-01-02', 'rows' => $rows]);
        $office = ['name' => 'Siddipet office', 'amount' => 15500, 'project_id' => '', 'due_date' => '2027-01-05', 'files' => [$this->photo()]];
        $add([['name' => '', 'amount' => '']])->assertSessionHasErrors('rows');
        $add([$office, ['name' => 'Godown', 'amount' => '']])->assertSessionHasErrors('rows.1.amount');
        $add([$office], ['bill_date' => '2026-12-31'])->assertSessionHasErrors('bill_date');
        $add([$office], ['bill_date' => '2027-01-03'])->assertSessionHasErrors('bill_date');
        $add([$office], ['topic' => 'Cement'])->assertSessionHasErrors('topic');
        // One wrong line: nothing is saved, and what was typed is still there.
        $add([$office, ['name' => ' siddipet  OFFICE', 'amount' => 1]])->assertSessionHasErrors('rows.1.name');
        $this->assertSame(3, AccountBill::count());
        $this->get(route('accounts.monthly.index'))->assertOk()->assertSee('15500');

        $add([$office, ['name' => '', 'amount' => ''], ['name' => 'Godown', 'amount' => 800]])->assertSessionHas('success', '2 bills under Rent, ₹16,300.00, are saved and wait for the CEO’s approval.');
        $this->assertSame([['Siddipet office', 'Waiting', '2027-01-05', 1], ['Godown', 'Waiting', '2027-01-09', 0]], AccountBill::query()->whereDate('bill_date', '2027-01-02')->orderBy('id')->get()
            ->map(fn (AccountBill $bill): array => [$bill->payee_name, $bill->approval, $bill->due_date->format('Y-m-d'), $bill->files()->count()])->all());
        $this->assertSame([], $lines('2027-01'));
        $add([$office])->assertSessionHasErrors('rows.0.name');

        // A missing type is added below the list.
        $type = fn (string $name) => $this->post(route('accounts.monthly.add-type'), ['month' => '2027-01', 'new_type' => $name]);
        $type('rents')->assertSessionHasErrors('new_type');
        $type('water bill')->assertRedirect(route('accounts.monthly.index', ['month' => '2027-01', 'topic' => 'Water bill']));
        $add([['name' => 'Tanker', 'amount' => 900]], ['topic' => 'Water bill'])->assertSessionHas('success', 'The bill of Tanker under Water bill, ₹900.00, is saved and waits for the CEO’s approval.');

        $this->actingAs($this->ceo)->get(route('accounts.monthly.index', ['topic' => 'Rent']))->assertOk()->assertSee('Godown')->assertDontSee('+ Add a bill');
        $add([['name' => 'x', 'amount' => 1]])->assertForbidden();
        $type('Gardening')->assertForbidden();
    }

    public function test_testing_mode_is_never_on_at_the_live_site(): void
    {
        $bill = $this->monthly('Rent', 500);
        $gone = fn () => $this->delete(route('accounts.bills.destroy', $bill))->assertNotFound();
        $gone();
        $this->get(route('accounts.monthly.index', ['topic' => 'Rent']))->assertDontSee('Testing mode')->assertDontSee('testing-delete');

        $this->testingMode();
        $this->assertTrue(TestingMode::on());
        config(['app.url' => 'https://erp.ravionvertex.com']);
        $gone();
        config(['app.url' => 'http://localhost']);
        $this->app['env'] = 'production';
        $this->assertFalse(TestingMode::on());
        $this->app['env'] = 'testing';
        $this->assertNotNull($bill->fresh());

        $this->actingAs($this->ceo)->delete(route('accounts.bills.destroy', $bill))->assertForbidden();
        $this->actingAs($this->accountant)->get(route('accounts.monthly.index', ['topic' => 'Rent']))->assertSee('Testing mode')->assertSee('testing-delete');
    }

    public function test_in_testing_mode_a_paid_bill_is_changed_and_deleted_with_its_payments(): void
    {
        $this->testingMode();
        $rent = $this->monthly('Rent', 5000);
        $phone = $this->monthly('Phone Bill', 300);
        $this->approved($rent, $phone)->payMany([$rent->id => 5000, $phone->id => 300], ['files' => [$this->photo()]])->assertSessionHas('success');
        $payment = AccountPayment::sole();
        $path = $payment->files()->sole()->path;
        foreach (['accounts.bills.show' => $rent, 'accounts.payments.show' => $payment, 'accounts.payments.edit' => $payment, 'accounts.bills.edit' => $rent] as $page => $record) {
            $this->get(route($page, $record))->assertOk();
        }
        foreach (['accounts.bills.paid', 'accounts.payments.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('testing-delete');
        }

        // A lower amount lowers the payment. Another payee is refused while the payment covers others too.
        $change = fn (array $values) => $this->put(route('accounts.bills.update', $rent), $values + ['kind' => 'Monthly expense', 'expense_type' => 'Rent'] + $this->other(4000));
        $change(['amount' => 5000, 'payee_name' => 'New owner'])->assertSessionHasErrors('kind');
        $change([])->assertSessionHasNoErrors();
        $this->assertEquals([4000, 'Paid', 4300], [$rent->fresh()->paid_amount, $rent->fresh()->state, $payment->fresh()->amount]);

        // The payment itself: a wrong amount, and a bill taken off it.
        $edit = fn (array $amounts) => $this->put(route('accounts.payments.update', $payment), ['amounts' => $amounts, 'paid_on' => '2026-12-31', 'method' => 'Cash', 'money_account_id' => 1]);
        $edit([$rent->id => 9000, $phone->id => 300])->assertSessionHasErrors('amounts');
        $edit([$rent->id => 1500, $phone->id => ''])->assertSessionHasNoErrors();
        $this->assertEquals([1500, 0, 1500, 'Cash', 1], [$rent->fresh()->paid_amount, $phone->fresh()->paid_amount, $payment->fresh()->amount, $payment->fresh()->method, $payment->lines()->count()]);
        $change(['payee_name' => 'New owner'])->assertSessionHasNoErrors();
        $this->assertSame(['New owner', 'Waiting'], [$payment->fresh()->payee_name, $rent->fresh()->approval]);

        Storage::disk('local')->assertExists($path);
        $this->from(route('accounts.bills.show', $rent))->delete(route('accounts.bills.destroy', $rent))->assertRedirect(route('accounts.monthly.index', ['month' => '2026-12', 'topic' => 'Rent']));
        $this->assertSame([1, 0, 0, 0], [AccountBill::count(), AccountPayment::count(), AccountPaymentLine::count(), AccountFile::count()]);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Deleted', 'description' => "Account Bill {$rent->number} deleted."]);

        // Only the payment: the bill is open again. Then the type without bills goes as well.
        $this->pay($phone, 300)->assertSessionHas('success');
        $this->delete(route('accounts.payments.destroy', AccountPayment::sole()))->assertSessionHas('success');
        $this->assertEquals([0, 'Approved'], [$phone->fresh()->paid_amount, $phone->fresh()->approval]);
        $type = fn (string $name) => $this->delete(route('accounts.monthly.remove-type', ExpenseType::where('name', $name)->value('id')));
        $type('Phone Bill')->assertSessionHasErrors('new_type');
        $type('Salaries')->assertSessionHasErrors('new_type');
        $type('Rent')->assertSessionHas('success');

        // With the switch off, today's rules are back.
        config(['accounts.testing_mode' => false]);
        $this->pay($phone, 300)->assertSessionHas('success');
        $this->get(route('accounts.payments.edit', AccountPayment::sole()))->assertNotFound();
        $this->expectException(\LogicException::class);
        $phone->fresh()->delete();
    }

    public function test_in_testing_mode_the_bill_of_a_delivery_can_be_entered_again(): void
    {
        $this->testingMode();
        $receipt = $this->receipt(1);
        $this->billed($receipt, 'B-1', 10, 300, [['name' => 'Auto', 'amount' => 200, 'paid_by' => 'Engineer']]);
        [$bill, $auto] = AccountBill::orderBy('id')->get()->all();
        $this->assertSame('Vendor bill', $bill->kind);
        $this->actingAs($this->ceo)->post(route('accounts.releases.store'), ['amounts' => [$bill->id => 2500], 'left' => [$bill->id => 3000]])->assertSessionHas('success');
        $this->actingAs($this->accountant)->pay($bill, 2500)->assertSessionHas('success');
        $this->pay($auto, 200, ['reference' => 'UPI-2'])->assertSessionHas('success');

        // Corrected on the receipt, although it is paid.
        $this->billed($receipt, 'B-1', 10, 200, [['id' => $receipt->charges()->value('id'), 'name' => 'Auto', 'amount' => 150, 'paid_by' => 'Engineer']]);
        $this->assertEquals([2000, 150], [$bill->fresh()->paid_amount, $auto->fresh()->paid_amount]);

        $this->delete(route('accounts.bills.destroy', $bill))->assertSessionHas('success');
        $fresh = $receipt->fresh(['items']);
        $this->assertEquals([null, null, 'Pending', null, 1], [$fresh->account_bill_id, $fresh->grand_total, $fresh->accountant_verification_status, $fresh->items[0]->rate, $fresh->charges()->count()]);
        $this->assertSame(0, VendorRelease::count());
        $this->delete(route('accounts.bills.destroy', $auto))->assertSessionHas('success');
        $this->assertSame([0, 0, 0], [$receipt->charges()->count(), AccountBill::count(), AccountPayment::count()]);
        $this->billed($receipt, 'B-1', 10, 300);
        $this->assertEquals(3000, AccountBill::sole()->amount);
    }

    public function test_in_testing_mode_an_advance_that_is_deleted_comes_off_the_bills_it_paid(): void
    {
        $this->testingMode();
        $give = fn (string $kind, float $amount) => $this->bill($amount, ['kind' => $kind, 'contractor_id' => 1, 'project_id' => 1]);
        $advance = $give('Contractor advance', 1000);
        $work = $give('Contractor bill', 800);
        $this->approved($advance, $work)->pay($advance, 1000)->assertSessionHas('success');
        $this->pay($work, 800, ['method' => 'Advance adjusted'])->assertSessionHas('success');

        $this->put(route('accounts.bills.update', $advance), ['kind' => 'Contractor advance', 'contractor_id' => 1, 'project_id' => 1, 'amount' => 600] + $this->other(600))->assertSessionHasNoErrors();
        $this->assertEquals(600, $work->fresh()->paid_amount);
        $this->delete(route('accounts.bills.destroy', $advance))->assertSessionHas('success');
        $this->assertEquals([0, 0], [$work->fresh()->paid_amount, AccountPayment::count()]);
    }

    private function testingMode(): void
    {
        config(['accounts.testing_mode' => true]);
        $this->createSimpleTables(['departments' => [['name'], []], 'employee_designations' => [['name'], []]]);
        (require database_path('migrations/2027_01_03_200000_create_hr_tables.php'))->up();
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
        return ['kind' => 'Other', 'payee_name' => 'Landlord', 'category' => 'Storage', 'bill_date' => '2026-12-31', 'due_date' => null, 'amount' => $amount];
    }

    private function monthly(string $type, float $amount, array $values = []): AccountBill
    {
        return $this->bill($amount, $values + ['kind' => 'Monthly expense', 'expense_type' => $type]);
    }

    private function bill(float $amount, array $values = []): AccountBill
    {
        $this->post(route('accounts.bills.store'), $values + $this->other($amount))->assertSessionHas('success');

        return AccountBill::latest('id')->first();
    }

    /** @param array<int, float> $amounts */
    private function approve(array $amounts, ?array $left = null, array $notes = []): TestResponse
    {
        return $this->patch(route('accounts.approvals.approve'), ['bills' => array_keys($amounts), 'amounts' => $amounts, 'left' => $left ?? $amounts, 'notes' => $notes]);
    }

    /** The CEO approves these in full; afterwards the accountant goes on. */
    private function approved(AccountBill ...$bills): static
    {
        $this->actingAs($this->ceo)->approve(collect($bills)->mapWithKeys(fn (AccountBill $bill): array => [$bill->id => (float) $bill->fresh()->amount])->all())->assertSessionHas('success');

        return $this->actingAs($this->accountant);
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
