<?php

namespace Tests\Feature;

use App\Models\AccountBill;
use App\Models\MaterialReceived;
use App\Models\Role;
use App\Models\User;
use App\Services\ProjectCostService;
use App\Services\ReceiptBillService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** Item Prices and the Spending Report. */
class AccountsReportsTest extends TestCase
{
    use CreatesSimpleTables;

    private const PRODUCT = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];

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
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
            'projects' => [['project_name', 'project_code', 'status'], ['contract_value']],
            'project_user' => [[], ['project_id', 'user_id']],
            'vendors' => [['vendor_name', 'mobile'], ['credit_days']],
            'contractors' => [['contractor_name'], []],
            'labours' => [['full_name', 'wage_basis', 'deleted_at'], ['contractor_id', 'current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'attendance_statuses' => [['code'], ['payable_factor', 'counts_as_present']],
            'labour_attendances' => [['attendance_date', 'attendance_type', 'status', 'deleted_at'], ['project_id']],
            'labour_attendance_details' => [['attendance_source', 'deleted_at'], ['labour_attendance_id', 'labour_id', 'contractor_id', 'attendance_status_id', 'normal_hours', 'ot_hours', 'ot_amount']],
            'weekly_labour_payment_registers' => [['register_number', 'week_start_date', 'week_end_date', 'status', 'deleted_at'], []],
            'weekly_labour_payment_details' => [['deleted_at'], ['weekly_labour_payment_register_id', 'labour_id', 'gross_wage']],
            'client_payment_contracts' => [['status'], ['project_id', 'agreed_amount', 'approved_variations']],
            'material_types' => [['material_type_name'], []],
            'material_variants' => [['variant_name'], ['material_type_id']],
            'material_specifications' => [['specification_name'], []],
            'material_grades' => [['grade_name'], []],
            'brand_masters' => [['brand_name'], []],
            'unit_masters' => [['unit_code', 'unit_name'], []],
            'pending_material_classifications' => [['status'], []],
            'material_bible_trades' => [['name'], []],
            'material_bible_main_categories' => [['name'], ['material_bible_trade_id']],
            'material_bible_sub_categories' => [['name'], ['material_bible_main_category_id']],
            'material_bible_product_mappings' => [[], ['material_bible_sub_category_id', 'material_type_id', 'material_variant_id', 'sort_order']],
            'material_receiveds' => [['receipt_number', 'receipt_source', 'vendor_name', 'bill_number', 'received_date', 'status', 'accountant_verification_status'], ['project_id', 'user_id', 'vendor_id', 'subtotal', 'tax_amount', 'other_charges', 'grand_total']],
            'material_received_items' => [[], ['material_received_id', 'purchase_order_item_id', ...self::PRODUCT, 'pending_material_classification_id', 'accepted_quantity', 'rate', 'discount_amount', 'tax_percent', 'tax_amount', 'line_amount', 'sort_order']],
            'material_received_charges' => [['name', 'paid_to', 'paid_by'], ['material_received_id', 'paid_separately', 'amount', 'tax_percent', 'tax_amount']],
            'material_dispatches' => [['dispatch_number', 'source_type', 'dispatch_date', 'status'], ['project_id', 'source_project_id']],
            'material_dispatch_items' => [['product_name'], ['material_dispatch_id', ...self::PRODUCT, 'accepted_quantity', 'sort_order']],
        ]);
        DB::table('roles')->insert([['name' => 'Accountant'], ['name' => 'CEO'], ['name' => 'Engineer']]);
        foreach (['2027_01_02_100000_create_accounts_tables', '2027_01_02_150000_create_contractor_work_tables', '2027_01_02_200000_create_contract_types', '2027_01_02_220000_create_vendor_releases', '2027_01_03_160000_add_pay_by_and_sites_to_account_bills'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('projects')->insert([['project_name' => 'Lotus Villas', 'status' => 'Active'], ['project_name' => 'Green Heights', 'status' => 'Active']]);
        DB::table('vendors')->insert([['vendor_name' => 'Siddipet Cement', 'mobile' => '9'], ['vendor_name' => 'City Traders', 'mobile' => '9']]);
        DB::table('unit_masters')->insert([['unit_code' => 'BAG'], ['unit_code' => 'NOS']]);
        DB::table('brand_masters')->insert(['brand_name' => 'UltraTech']);
        DB::table('material_types')->insert([['material_type_name' => 'Cement'], ['material_type_name' => 'PVC Pipe'], ['material_type_name' => 'Ladder']]);
        DB::table('material_variants')->insert([['material_type_id' => 2, 'variant_name' => '20 mm'], ['material_type_id' => 2, 'variant_name' => '25 mm']]);
        DB::table('material_bible_trades')->insert([['name' => 'Plumbing'], ['name' => 'Civil'], ['name' => 'Electrical']]);
        DB::table('material_bible_main_categories')->insert([['name' => 'Pipes', 'material_bible_trade_id' => 1], ['name' => 'Binders', 'material_bible_trade_id' => 2], ['name' => 'Conduits', 'material_bible_trade_id' => 3]]);
        DB::table('material_bible_sub_categories')->insert([['name' => 'PVC', 'material_bible_main_category_id' => 1], ['name' => 'Grey cement', 'material_bible_main_category_id' => 2], ['name' => 'PVC conduit', 'material_bible_main_category_id' => 3]]);
        // Pipes belong to Plumbing, and in 25 mm to Electrical as well.
        DB::table('material_bible_product_mappings')->insert([
            ['material_type_id' => 1, 'material_bible_sub_category_id' => 2, 'material_variant_id' => null],
            ['material_type_id' => 2, 'material_bible_sub_category_id' => 1, 'material_variant_id' => null],
            ['material_type_id' => 2, 'material_bible_sub_category_id' => 3, 'material_variant_id' => 2],
        ]);
        $this->actingAs($this->user('Accountant'));
    }

    public function test_item_prices_show_what_changed_since_the_bill_before(): void
    {
        $this->bill('2026-12-12', 1, 'A-1', [[self::cement(), 100, 325, 28]]);
        $cement = $this->bill('2027-01-02', 2, 'A-2', [[self::cement(), 50, 350, 28]], vendor: 2);
        $this->bill('2027-01-05', 1, 'A-3', [[self::pipe(1), 10, 90, 0]]);
        $this->bill('2027-01-06', 1, 'A-4', [[self::pipe(2), 10, 120, 0]]);
        // A cancelled bill is not a price we paid.
        $cancelled = $this->bill('2027-01-08', 1, 'A-5', [[self::cement(), 1, 999, 0]]);
        AccountBill::find($cancelled->account_bill_id)->update(['status' => 'Cancelled']);

        // The price before counts even when it is older than the dates shown.
        $page = $this->get(route('accounts.prices.index', ['from' => '2027-01-01']))->assertOk()
            ->assertSee('UltraTech Cement')->assertSee('₹350.00')->assertSee('₹325.00')->assertSee('12 Dec 2026')->assertSee('(7.7%)')->assertSee('Civil > Binders > Grey cement')->assertSee('PVC Pipe, 20 mm');
        $this->assertSame(['PVC Pipe, 20 mm', 'PVC Pipe, 25 mm', 'UltraTech Cement'], collect($page['rows']->items())->pluck('last.name')->all());
        $row = $page['rows'][2];
        $this->assertEquals([25, 7.7, 350, 350, 50, 22400], [$row['change'], $row['percent'], $row['low'], $row['high'], $row['quantity'], $row['amount']]);

        $this->assertEquals(448, $this->get(route('accounts.prices.index', ['price' => 'gst', 'search' => 'cement ultra']))->assertOk()->viewData('rows')[0]['last']['price']);
        foreach ([['show' => 'up'], ['trade' => 'Civil'], ['vendor' => 2], ['project' => 2]] as $filter) {
            $this->assertSame(['UltraTech Cement'], collect($this->get(route('accounts.prices.index', $filter))->assertOk()->viewData('rows')->items())->pluck('last.name')->all());
        }
        $this->assertCount(0, $this->get(route('accounts.prices.index', ['show' => 'down']))->viewData('rows'));

        $show = $this->get(route('accounts.prices.show', $cement->items[0]->id))->assertOk()->assertSee('price-chart')->assertSee('Lotus Villas')->assertSee('Vendor by vendor');
        $this->assertEquals([325, 350], $show['rows']->pluck('price')->all());
        $this->assertSame(['Siddipet Cement', 'City Traders'], $show['vendors']->pluck('name')->all());
        $this->assertStringStartsWith('%PDF', $this->get(route('accounts.prices.download', 'pdf'))->assertOk()->getContent());

        Excel::fake();
        $this->get(route('accounts.prices.download', ['excel', 'from' => '2026-12-01']))->assertOk();
        Excel::assertDownloaded('item-prices-2026-12-01-to-2027-01-12.xlsx', fn ($export): bool => count($export->array()) === 4
            && array_slice(collect($export->array())->last(), 4, 3) === ['02-01-2027', 350.0, 'BAG']);
    }

    public function test_spending_by_trade_adds_up_to_project_cost(): void
    {
        $this->bill('2026-12-20', 1, 'B-0', [[self::cement(), 1, 300, 0]]);
        $this->bill('2027-01-02', 1, 'B-1', [[self::cement(), 100, 300, 28], [self::pipe(1), 10, 100, 18], [['material_type_id' => 3], 1, 2500, 0]], charges: [['name' => 'Auto charges', 'amount' => 500]],
            separate: [['name' => 'Hamali', 'amount' => 200, 'paid_by' => 'Not paid yet']]);
        $this->bill('2027-01-03', 2, 'B-2', [[self::pipe(2), 10, 120, 0]]);
        foreach ([['kind' => 'Other', 'payee_name' => 'Landlord', 'category' => 'Rent', 'amount' => 9000], ['kind' => 'Contractor bill', 'payee_name' => 'Ramesh', 'contractor_id' => null, 'category' => 'Labour', 'amount' => 7000, 'project_id' => 1],
            ['kind' => 'Contractor advance', 'payee_name' => 'Ramesh', 'amount' => 5000, 'project_id' => 1], ['kind' => 'Vendor bill', 'payee_name' => 'Old vendor', 'amount' => 1000, 'project_id' => 1]] as $bill) {
            AccountBill::create($bill + ['bill_date' => '2027-01-04', 'due_date' => '2027-01-04']);
        }
        // Ten bags go from Lotus Villas to Green Heights at the last billed rate, 384 with GST.
        DB::table('material_dispatches')->insert(['dispatch_number' => 'MD-1', 'source_type' => 'SITE', 'source_project_id' => 1, 'project_id' => 2, 'dispatch_date' => '2027-01-05', 'status' => 'Received']);
        DB::table('material_dispatch_items')->insert(self::cement() + ['material_dispatch_id' => 1, 'product_name' => 'Cement', 'accepted_quantity' => 10]);

        $lotus = $this->get(route('accounts.spending.index', ['project' => 1]))->assertOk()->assertSee('Spending on Lotus Villas')->assertSee('Without a contract');
        // 38,400 less the 3,840 sent away, 1,180 of pipe, and a ladder nobody has put in a category.
        $this->assertEquals(['Civil' => 34560, 'No trade category' => 2500, 'Plumbing' => 1180], $lotus['trades']->pluck('amount', 'name')->all());
        $this->assertEquals([90, 34560], [$lotus['trades'][0]['sections'][0]['items'][0]['quantity'], $lotus['trades'][0]['sections'][0]['amount']]);
        $this->assertEqualsCanonicalizing([500, 200, 1000], $lotus['groups']['materials']['others']->pluck('amount')->all());

        $green = $this->get(route('accounts.spending.index', ['project' => 2]))->assertOk()->assertSee('Listed under more than one trade');
        $this->assertEquals(['Civil' => 3840, 'Electrical' => 1200], $green['trades']->pluck('amount', 'name')->all());

        $all = $this->get(route('accounts.spending.index'))->assertOk()->assertSee('Project by project')->assertSee('Rent');
        $cost = app(ProjectCostService::class)->summary(app(ProjectCostService::class)->entries('2027-01-01', '2027-01-12'));
        $this->assertEquals($cost->sum('total'), $all['total']);
        $this->assertEquals([$cost->firstWhere('project.id', 1)['total'], $cost->firstWhere('project.id', 2)['total']], [$lotus['total'], $green['total']]);
        foreach ([$lotus, $green, $all] as $page) {
            $this->assertEqualsWithDelta($page['total'], $page['lines']->sum('amount'), 0.001);
            $this->assertEqualsWithDelta($page['groups']['materials']['amount'], $page['trades']->sum('amount') + $page['groups']['materials']['others']->sum('amount'), 0.001);
        }
        $this->get(route('accounts.spending.index', ['project' => 0]))->assertOk()->assertSee('Spending on Head Office')->assertSee('Rent');
        $this->get(route('accounts.costs.show', 1))->assertOk()->assertSee('By trade category');
        $this->assertStringStartsWith('%PDF', $this->get(route('accounts.spending.download', 'pdf'))->assertOk()->getContent());

        Excel::fake();
        $this->get(route('accounts.spending.download', 'excel'))->assertOk();
        Excel::assertDownloaded('spending-2027-01-01-to-2027-01-12.xlsx', fn ($export): bool => abs(array_sum(array_column($export->array(), 8)) - $all['total']) < 0.01);
    }

    public function test_engineers_see_no_prices_and_empty_reports_open(): void
    {
        foreach (['accounts.prices.index', 'accounts.spending.index'] as $route) {
            $this->get(route($route))->assertOk();
            $this->actingAs($this->user('CEO'))->get(route($route))->assertOk();
            $this->actingAs($this->user('Engineer'))->get(route($route))->assertForbidden();
            $this->actingAs(User::first());
        }
        $this->get(route('accounts.prices.index', ['from' => '2027-02-01', 'to' => '2027-01-01']))->assertSessionHasErrors('to');
    }

    private static function cement(): array
    {
        return ['material_type_id' => 1, 'brand_master_id' => 1, 'unit_master_id' => 1];
    }

    private static function pipe(int $size): array
    {
        return ['material_type_id' => 2, 'material_variant_id' => $size, 'unit_master_id' => 2];
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => $role, 'email' => uniqid().'@example.test', 'password' => 'x', 'role_id' => Role::where('name', $role)->value('id'), 'account_status' => 'Active', 'must_change_password' => 0]);
    }

    /** @param list<array{array<string, int>, int, int, int}> $items product, quantity, rate and GST % */
    private function bill(string $date, int $project, string $number, array $items, int $vendor = 1, array $charges = [], array $separate = []): MaterialReceived
    {
        $receipt = MaterialReceived::forceCreate(['project_id' => $project, 'vendor_id' => $vendor, 'status' => 'Approved', 'received_date' => $date]);
        foreach ($items as [$product, $quantity]) {
            DB::table('material_received_items')->insert($product + ['material_received_id' => $receipt->id, 'accepted_quantity' => $quantity]);
        }
        $receipt = MaterialReceived::with(['items', 'charges'])->find($receipt->id);
        $total = collect($items)->sum(fn (array $item): float => $item[1] * $item[2] * (1 + $item[3] / 100)) + array_sum(array_column($charges, 'amount'));
        DB::transaction(fn () => app(ReceiptBillService::class)->save($receipt, [
            'bill_number' => $number, 'bill_date' => Carbon::parse($date), 'bill_total' => $total, 'charges' => $charges, 'separate' => $separate,
            'items' => $receipt->items->map(fn ($item, int $index): array => ['id' => $item->id, 'rate' => $items[$index][2], 'amount' => $items[$index][1] * $items[$index][2], 'tax' => $items[$index][3]])->all(),
        ]));

        return $receipt->fresh('items');
    }
}
