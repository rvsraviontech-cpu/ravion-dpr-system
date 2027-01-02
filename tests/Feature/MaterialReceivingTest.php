<?php

namespace Tests\Feature;

use App\Models\MaterialDispatch;
use App\Models\MaterialDispatchReceipt;
use App\Models\MaterialReceived;
use App\Models\MaterialRequirementItem;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\MaterialInventoryService;
use App\Services\RequirementSupplyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** One product (cement, id 1) needed at site 1 through requirement 1, which has 100 bags. */
class MaterialReceivingTest extends TestCase
{
    use CreatesSimpleTables;

    private const QUANTITIES = ['received_quantity', 'accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity'];

    private const MATERIAL = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];

    private User $engineer;

    private User $pmo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $receiptQuantities = ['quantity_received', 'accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity'];
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name', 'module', 'description'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'status', 'location'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'project_blocks' => [['name'], ['project_id']],
            'project_floors' => [['name'], ['project_id', 'project_block_id', 'sequence']],
            'project_units' => [['name'], ['project_id', 'project_block_id', 'project_floor_id']],
            'vendors' => [['vendor_name', 'mobile'], ['credit_days']],
            'contractors' => [['contractor_name'], []],
            'unit_masters' => [['unit_name', 'unit_code', 'symbol'], []],
            'material_types' => [['material_type_name', 'master_status', 'material_group'], ['unit_master_id', 'is_legacy']],
            'material_variants' => [['variant_name', 'size_dimension'], ['material_type_id']],
            'material_specifications' => [['specification_name'], ['material_type_id']],
            'material_grades' => [['grade_name'], ['material_type_id']],
            'brand_masters' => [['brand_name'], ['material_type_id']],
            'material_product_brand' => [[], ['material_type_id', 'brand_master_id']],
            'material_variant_brands' => [[], ['material_variant_id', 'brand_master_id']],
            'material_requirements' => [['status', 'required_date', 'priority'], ['project_id']],
            'material_requirement_items' => [['specification_text'], ['material_requirement_id', ...self::MATERIAL, 'required_quantity', 'fulfilled_quantity', 'sort_order']],
            'purchase_orders' => [['po_number', 'status', 'vendor_name', 'project_name'], ['project_id', 'vendor_id', 'subtotal', 'discount_amount', 'taxable_amount', 'tax_amount', 'other_charges', 'grand_total']],
            'purchase_order_items' => [['product_name', 'specification_text'], ['purchase_order_id', ...self::MATERIAL, 'ordered_quantity', ...self::QUANTITIES, 'rate', 'discount_percent', 'discount_amount', 'taxable_amount', 'tax_percent', 'tax_amount', 'line_amount', 'sort_order']],
            'purchase_order_item_allocations' => [[], ['purchase_order_item_id', 'material_requirement_item_id', 'allocated_quantity', ...self::QUANTITIES]],
            'material_dispatches' => [['dispatch_number', 'status', 'source_type', 'dispatch_from', 'project_name', 'dispatch_date', 'dispatched_at'], ['project_id', 'source_project_id', 'dispatched_by']],
            'material_dispatch_items' => [['product_name', 'specification_text'], ['material_dispatch_id', ...self::MATERIAL, 'dispatched_quantity', ...self::QUANTITIES, 'sort_order']],
            'material_dispatch_item_allocations' => [[], ['material_dispatch_item_id', 'material_requirement_item_id', 'allocated_quantity', 'received_quantity']],
            'material_dispatch_receipts' => [['receipt_number', 'dispatch_number', 'project_name', 'status', 'challan_number', 'vehicle_number', 'driver_name', 'receipt_remarks', 'receipt_date', 'received_at'], ['material_dispatch_id', 'project_id', 'created_by', 'received_by']],
            'material_dispatch_receipt_items' => [['remarks'], ['material_dispatch_receipt_id', 'material_dispatch_item_id', ...self::QUANTITIES, 'sort_order']],
            'material_receiveds' => [
                ['receipt_number', 'receipt_source', 'source_reference', 'storage_location', 'vendor_name', 'vehicle_number', 'driver_name', 'challan_number', 'bill_number', 'received_date', 'received_time', 'material_condition', 'site_engineer_verification_status', 'pmo_verification_status', 'accountant_verification_status', 'status', 'submitted_at', 'approved_at', 'return_reason', 'returned_at', 'accountant_verified_at', 'remarks'],
                ['purchase_order_id', 'material_dispatch_id', 'material_dispatch_receipt_id', 'material_requirement_id', 'project_id', 'user_id', 'project_block_id', 'project_floor_id', 'project_unit_id', 'vendor_id', 'contractor_id', 'material_category_id', 'material_id', 'approved_by', 'returned_by', 'accountant_verified_by', 'subtotal', 'tax_amount', 'other_charges', 'grand_total', ...$receiptQuantities],
            ],
            'material_received_items' => [['material_condition', 'remarks'], ['material_received_id', 'purchase_order_item_id', 'purchase_order_item_allocation_id', 'material_requirement_item_id', 'material_dispatch_item_id', 'pending_material_classification_id', ...self::MATERIAL, ...$receiptQuantities, 'excess_quantity', 'rate', 'discount_amount', 'tax_percent', 'tax_amount', 'line_amount', 'sort_order']],
            'material_received_charges' => [['name', 'paid_to', 'paid_by'], ['material_received_id', 'paid_separately', 'amount', 'tax_percent', 'tax_amount']],
            'labours' => [['full_name', 'wage_basis'], ['current_daily_rate', 'current_hourly_rate', 'current_monthly_rate', 'normal_shift_hours']],
            'weekly_labour_payment_registers' => [['register_number', 'status'], []],
            'material_received_photos' => [['photo_type', 'file_path', 'original_name', 'mime_type', 'caption'], ['material_received_id', 'material_received_item_id', 'uploaded_by', 'file_size', 'sort_order']],
            'notifications' => [['notifiable_type', 'type', 'data', 'read_at'], ['notifiable_id']],
            'pending_material_classifications' => [['status'], []],
            'material_consumeds' => [['status', 'consumed_date'], ['project_id']],
            'material_consumed_items' => [[], ['material_consumed_id', ...self::MATERIAL, 'quantity_consumed', 'wastage_quantity', 'sort_order']],
        ]);
        (require database_path('migrations/2027_01_02_100000_create_accounts_tables.php'))->up();
        (require database_path('migrations/2027_01_02_150000_create_contractor_work_tables.php'))->up();
        (require database_path('migrations/2027_01_02_220000_create_vendor_releases.php'))->up();
        (require database_path('migrations/2027_01_03_160000_add_pay_by_and_sites_to_account_bills.php'))->up();

        $this->engineer = $this->user('Engineer', ['material_received.view', 'material_received.create']);
        $this->pmo = $this->user('PMO', ['material_received.view', 'material_received.approve', 'material_dispatches.create', 'material_dispatches.dispatch', 'material_dispatches.view']);
        DB::table('projects')->insert([
            ['id' => 1, 'project_name' => 'Lotus Villas', 'status' => 'Active'],
            ['id' => 2, 'project_name' => 'Green Heights', 'status' => 'Active'],
        ]);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $this->engineer->id]);
        DB::table('unit_masters')->insert(['id' => 1, 'unit_name' => 'Bag', 'unit_code' => 'Bag']);
        DB::table('material_types')->insert(['id' => 1, 'material_type_name' => 'Cement', 'master_status' => 'Approved', 'unit_master_id' => 1, 'is_legacy' => 0]);
        DB::table('material_requirements')->insert(['id' => 1, 'project_id' => 1, 'status' => 'Approved']);
        DB::table('material_requirement_items')->insert(['id' => 1, 'material_requirement_id' => 1, 'required_quantity' => 100, 'fulfilled_quantity' => 0] + $this->cement());
    }

    public function test_an_order_is_received_in_parts_and_closes_when_the_rest_is_short(): void
    {
        $order = $this->order(60);

        $this->receive(['receipt_source' => 'PO', 'purchase_order_id' => $order->id], ['source_line_id' => 1, 'quantity_received' => 40, 'damaged_quantity' => 5])->assertSessionHas('success');

        $this->assertSame('Partially Received', $order->fresh()->status);
        $this->assertEquals([35, 45], [$this->fulfilled(), $this->needed()], '20 bags are still on order; the 5 damaged ones are needed again.');
        $this->assertEquals(380, DB::table('material_received_items')->value('rate'), 'The rate comes from the order.');

        $this->receive(['receipt_source' => 'PO', 'purchase_order_id' => $order->id], ['source_line_id' => 1, 'quantity_received' => 15, 'short_quantity' => 5])->assertSessionHas('success');

        $this->assertSame('Received', $order->fresh()->status);
        $this->assertEquals([50, 50], [$this->fulfilled(), $this->needed()]);
    }

    public function test_extra_from_the_vendor_goes_on_the_order_and_is_marked_for_pmo(): void
    {
        $order = $this->order(60);
        $header = ['receipt_source' => 'PO', 'purchase_order_id' => $order->id];

        $this->receive($header, ['source_line_id' => 1, 'quantity_received' => 40])->assertSessionHas('success');
        $this->receive($header, ['source_line_id' => 1, 'quantity_received' => 20.5, 'short_quantity' => 1])
            ->assertSessionHasErrors('items.0.quantity_received');
        $this->receive($header, ['source_line_id' => 1, 'quantity_received' => 20.5])->assertSessionHas('success');

        $receipt = MaterialReceived::query()->latest('id')->first();
        $this->assertEquals([0, 0.5], DB::table('material_received_items')->orderBy('id')->pluck('excess_quantity')->all());
        $this->assertSame('Received', $order->fresh()->status);
        $this->assertEquals([60.5, 39.5], [$this->fulfilled(), $this->needed()]);

        $this->actingAs($this->pmo)->patch(route('material-received.send-back', $receipt), ['return_reason' => 'Return the extra'])->assertSessionHas('success');
        $this->assertSame('Partially Received', $order->fresh()->status);
        $this->assertEquals([40, 40], [$this->fulfilled(), $this->needed()], 'The last 20 bags are on order again.');
    }

    public function test_a_draft_does_not_turn_into_extra_when_the_delivery_was_entered_twice(): void
    {
        $order = $this->order(60);
        $header = ['receipt_source' => 'PO', 'purchase_order_id' => $order->id];

        $this->receive($header + ['submit_now' => 0], ['source_line_id' => 1, 'quantity_received' => 40.5])->assertSessionHas('success');
        $this->receive($header, ['source_line_id' => 1, 'quantity_received' => 40.5])->assertSessionHas('success');

        $this->actingAs($this->engineer)->patch(route('material-received.submit', 1))->assertSessionHas('error');
        $this->assertSame('Draft', MaterialReceived::query()->find(1)->status);
        $this->assertEquals(40.5, $this->fulfilled());
    }

    public function test_extra_waits_until_every_requirement_on_the_order_has_its_share(): void
    {
        $order = $this->order(60);
        DB::table('purchase_order_item_allocations')->where('id', 1)->update(['allocated_quantity' => 40]);
        DB::table('purchase_order_item_allocations')->insert(['id' => 2, 'purchase_order_item_id' => 1, 'material_requirement_item_id' => 1, 'allocated_quantity' => 20] + array_fill_keys(self::QUANTITIES, 0));
        $header = ['receipt_source' => 'PO', 'purchase_order_id' => $order->id];

        $this->receive($header, ['source_line_id' => 1, 'quantity_received' => 60])->assertSessionHasErrors('items.0.quantity_received');

        $this->receive($header + ['items' => [
            ['source_line_id' => 1, 'quantity_received' => 41],
            ['source_line_id' => 2, 'quantity_received' => 20],
        ]], [])->assertSessionHas('success');
        $this->assertSame('Received', $order->fresh()->status);
    }

    public function test_a_dispatch_cannot_bring_more_than_was_sent(): void
    {
        $dispatch = $this->dispatchTo(1, 60, 1);

        $this->receive(['receipt_source' => 'DISPATCH', 'material_dispatch_id' => $dispatch->id], ['source_line_id' => 1, 'quantity_received' => 61])
            ->assertSessionHasErrors('items.0.quantity_received');
        $this->assertDatabaseCount('material_receiveds', 0);
    }

    public function test_sending_back_reverses_the_quantities_so_the_site_can_correct_them(): void
    {
        $order = $this->order(60);
        $this->receive(['receipt_source' => 'PO', 'purchase_order_id' => $order->id], ['source_line_id' => 1, 'quantity_received' => 60]);
        $receipt = MaterialReceived::query()->sole();

        $this->actingAs($this->engineer)->patch(route('material-received.send-back', $receipt), ['return_reason' => 'No'])->assertForbidden();
        $this->actingAs($this->pmo)->patch(route('material-received.send-back', $receipt), ['return_reason' => ' '])->assertSessionHasErrors('return_reason');
        $this->actingAs($this->pmo)->patch(route('material-received.send-back', $receipt), ['return_reason' => 'Challan says 50'])->assertSessionHas('success');

        $this->assertSame(['Draft', 'Challan says 50'], [$receipt->fresh()->status, $receipt->fresh()->return_reason]);
        $this->assertSame('Issued', $order->fresh()->status);
        $this->assertEquals(0, $this->fulfilled());

        $item = $receipt->items()->sole();
        $this->actingAs($this->engineer)->put(route('material-received.update', $receipt), $this->form(
            ['receipt_source' => 'PO', 'purchase_order_id' => $order->id],
            ['id' => $item->id, 'source_line_id' => 1, 'quantity_received' => 50]
        ))->assertSessionHas('success');

        $this->assertSame('Submitted', $receipt->fresh()->status);
        $this->assertSame($item->id, $receipt->items()->sole()->id, 'The item keeps its id, so its photos stay.');
        $this->assertEquals(50, $this->fulfilled());
    }

    public function test_a_requirement_can_be_received_without_an_order_but_not_once_cancelled(): void
    {
        $this->receive(['receipt_source' => 'MR', 'material_requirement_id' => 1], ['source_line_id' => 1, 'quantity_received' => 120])->assertSessionHas('success');
        $this->assertEquals([120, 0], [$this->fulfilled(), $this->needed()]);

        DB::table('material_requirements')->update(['status' => 'Cancelled']);
        $this->receive(['receipt_source' => 'MR', 'material_requirement_id' => 1], ['source_line_id' => 1, 'quantity_received' => 1])->assertSessionHasErrors('receipt_source');
    }

    public function test_material_on_the_way_is_received_even_if_the_requirement_was_cancelled(): void
    {
        $dispatch = $this->dispatchTo(1, 30, 1);
        DB::table('material_requirements')->update(['status' => 'Cancelled']);

        $this->receive(['receipt_source' => 'DISPATCH', 'material_dispatch_id' => $dispatch->id], ['source_line_id' => 1, 'quantity_received' => 30])->assertSessionHas('success');

        $this->assertSame('Received', $dispatch->fresh()->status);
        $this->assertEquals(30, $this->fulfilled());
    }

    public function test_only_approved_material_counts_as_stock(): void
    {
        $this->receive(['receipt_source' => 'DIRECT', 'project_id' => 1], $this->cement() + ['quantity_received' => 10, 'rejected_quantity' => 2])->assertSessionHas('success');
        $this->assertEquals(0, $this->stock(1));

        $this->actingAs($this->pmo)->patch(route('material-received.approve', MaterialReceived::query()->sole()))->assertSessionHas('success');
        $this->assertEquals(8, $this->stock(1));
    }

    public function test_material_sent_to_another_site_leaves_its_stock_once_and_can_be_taken_back(): void
    {
        $this->approvedStock(1, 20);
        $dispatch = $this->dispatchTo(2, 15, null, ['source_type' => 'SITE', 'source_project_id' => 1, 'status' => 'Draft']);

        $this->actingAs($this->pmo)->patch(route('material-dispatches.dispatch', $dispatch))->assertSessionHas('success');
        $this->assertEquals(5, $this->stock(1));

        $second = $this->dispatchTo(2, 6, null, ['source_type' => 'SITE', 'source_project_id' => 1, 'status' => 'Draft']);
        $this->actingAs($this->pmo)->patch(route('material-dispatches.dispatch', $second))->assertSessionHasErrors();
        $this->assertSame('Draft', $second->fresh()->status);

        $this->actingAs($this->pmo)->patch(route('material-dispatches.recall', $dispatch))->assertSessionHas('success');
        $this->assertEquals(20, $this->stock(1));
    }

    public function test_an_engineer_only_receives_at_their_own_site(): void
    {
        $dispatch = $this->dispatchTo(2, 5, null);

        $this->receive(['receipt_source' => 'DISPATCH', 'material_dispatch_id' => $dispatch->id], ['source_line_id' => 1, 'quantity_received' => 5])->assertSessionHasErrors('receipt_source');
        $this->receive(['receipt_source' => 'DIRECT', 'project_id' => 2], $this->cement() + ['quantity_received' => 5])->assertSessionHasErrors('project_id');
        $this->actingAs($this->pmo)->post(route('material-received.store'), [])->assertForbidden();
        $this->assertDatabaseCount('material_receiveds', 0);
    }

    public function test_older_dispatch_receipts_are_brought_in_once(): void
    {
        $dispatch = $this->dispatchTo(1, 30, 1, ['status' => 'Received']);
        DB::table('material_dispatch_items')->update(['received_quantity' => 30, 'accepted_quantity' => 30]);
        $old = MaterialDispatchReceipt::query()->forceCreate(['receipt_number' => 'DR-1', 'material_dispatch_id' => $dispatch->id, 'project_id' => 1, 'status' => 'Received', 'receipt_date' => '2026-12-01', 'received_by' => $this->engineer->id]);
        DB::table('material_dispatch_receipt_items')->insert(['material_dispatch_receipt_id' => $old->id, 'material_dispatch_item_id' => 1, 'received_quantity' => 30, 'accepted_quantity' => 30, 'short_quantity' => 0, 'damaged_quantity' => 0, 'rejected_quantity' => 0]);

        $this->artisan('materials:bring-in-dispatch-receipts')->assertSuccessful();
        $this->assertDatabaseCount('material_receiveds', 0);

        $this->artisan('materials:bring-in-dispatch-receipts --save')->assertSuccessful();
        $this->artisan('materials:bring-in-dispatch-receipts --save')->expectsOutput('Nothing to bring in.')->assertSuccessful();

        $this->assertSame('Submitted', MaterialReceived::query()->sole()->status);
        $this->assertEquals(30, $this->fulfilled());
        $this->assertEquals(30, DB::table('material_dispatch_items')->value('received_quantity'), 'It was already counted on the dispatch.');
    }

    public function test_the_accountant_enters_the_bill_amounts_with_its_photo(): void
    {
        $this->withoutVite();
        Storage::fake('public');
        $accountant = $this->user('Accountant', ['material_received.view', 'material_received.accountant_verify']);
        DB::table('vendors')->insert(['id' => 1, 'vendor_name' => 'Siddipet Cement']);
        $this->approvedStock(1, 10);
        $this->approvedStock(1, 10);
        DB::table('material_receiveds')->update(['vendor_id' => 1]);
        $bill = fn (int $id, array $extra = []): array => $extra + ['bill_number' => 'B-7', 'bill_total' => 4900,
            'charges' => [['name' => 'Auto charges', 'amount' => ''], ['name' => 'Hamali charges', 'amount' => 420]],
            'items' => [['id' => $id, 'amount' => 3500, 'discount' => 300, 'tax' => 28]]];
        $save = fn (int $id, array $data) => $this->actingAs($accountant)->patch(route('material-received.accountant-verify', $id), $data);

        $save(1, $bill(1, ['bill_total' => 5000]))->assertSessionHasErrors('bill_total');
        $this->assertNull(MaterialReceived::find(1)->grand_total);

        $save(1, $bill(1, ['bill_photos' => [UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')]]))->assertSessionHasNoErrors();
        $receipt = MaterialReceived::find(1);
        $this->assertSame('Bill Verified', $receipt->accountant_verification_status);
        $this->assertEquals([3500, 980, 420, 4900], [$receipt->subtotal, $receipt->tax_amount, $receipt->other_charges, $receipt->grand_total]);
        $this->assertEquals([380, 4480], [$receipt->items[0]->rate, $receipt->items[0]->line_amount]);
        $this->assertSame('Bill / Invoice', $receipt->photos[0]->photo_type);

        $this->get(route('material-received.show', 2))->assertOk()->assertSee('Rate from the last bill');
        $save(2, $bill(2))->assertSessionHasErrors('same_bill');
        $save(2, $bill(2, ['same_bill' => 1]))->assertSessionHasNoErrors();

        // Charges on the bill can have GST. What we paid ourselves adds to the delivery's cost, never to the vendor's bill.
        $charges = ['same_bill' => 1, 'bill_total' => 5018, 'charges' => [['name' => 'Hamali charges', 'amount' => 420], ['name' => 'Crane', 'amount' => 100, 'tax' => 18]],
            'separate' => [['name' => 'Auto charges', 'amount' => 200, 'paid_to' => 'Auto driver', 'paid_by' => 'Engineer, to be paid back']]];
        $save(1, $bill(1, ['same_bill' => 1, 'charges' => [['name' => '', 'amount' => 420]]]))->assertSessionHasErrors('charges.0.name');
        $save(1, $bill(1, $charges))->assertSessionHasNoErrors();
        $receipt = $receipt->fresh();
        $this->assertEquals([998, 520, 5018], [$receipt->tax_amount, $receipt->other_charges, $receipt->grand_total]);
        $this->assertSame(['Hamali charges', 'Crane', 'Auto charges'], $receipt->charges->pluck('name')->all());

        $this->get(route('material-received.show', 1))->assertOk()->assertSee('Crane')->assertSee('5,218.00');
        $save(1, $bill(1, ['same_bill' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(1, $receipt->charges()->count(), 'Saving again replaces the charges.');

        $this->get(route('material-received.show', 1))->assertOk()->assertSee('4,900.00')->assertSee('Open bill PDF');
        $this->actingAs($this->engineer)->get(route('material-received.show', 1))->assertOk()->assertDontSee('4,900.00');
        $this->patch(route('material-received.accountant-verify', 1), $bill(1))->assertForbidden();
    }

    public function test_a_delivery_without_a_vendor_gets_it_from_the_bill(): void
    {
        $accountant = $this->user('Accountant', ['material_received.view', 'material_received.accountant_verify']);
        $this->approvedStock(1, 10);
        $this->approvedStock(1, 10);
        DB::table('vendors')->insert(['vendor_name' => 'Siddipet Cement']);
        $vendorId = DB::table('vendors')->max('id');
        $save = fn (int $id, array $extra) => $this->actingAs($accountant)->patch(route('material-received.accountant-verify', $id), $extra + ['bill_number' => 'B-1', 'bill_total' => 1000, 'items' => [['id' => $id, 'amount' => 1000]]]);

        $this->actingAs($accountant)->get(route('material-received.show', 1))->assertOk()->assertSee('Vendor printed on the bill');
        $save(1, [])->assertSessionHasErrors('vendor_id');
        $save(1, ['vendor_id' => $vendorId])->assertSessionHasNoErrors();
        $this->assertSame([$vendorId, 'Siddipet Cement'], [MaterialReceived::find(1)->vendor_id, MaterialReceived::find(1)->accountBill->payee_name]);

        // The same bill on another delivery is noticed, and becomes one bill to pay.
        $save(2, ['vendor_id' => $vendorId])->assertSessionHasErrors('same_bill');
        $save(2, ['vendor_id' => $vendorId, 'same_bill' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(2000, \App\Models\AccountBill::sole()->amount);

        // Marked as paid, the payment is entered next. Marked as unpaid, it is owed.
        $save(1, ['same_bill' => 1, 'payment' => 'unpaid'])->assertRedirect(route('material-received.show', 1));
        $user = $this->user('Accounts', ['material_received.view', 'material_received.accountant_verify', 'accounts.manage']);
        $this->actingAs($user)->get(route('material-received.show', 1))->assertOk()->assertSee('Is this bill paid?');
        $this->patch(route('material-received.accountant-verify', 1), ['bill_number' => 'B-1', 'bill_total' => 1000, 'items' => [['id' => 1, 'amount' => 1000]], 'same_bill' => 1, 'payment' => 'paid'])
            ->assertRedirect(route('accounts.payments.create', ['bill' => 1, 'paid' => 1]));
    }

    public function test_material_from_our_own_store_is_verified_without_amounts(): void
    {
        $accountant = $this->user('Accountant', ['material_received.view', 'material_received.accountant_verify']);
        $this->approvedStock(1, 10);
        DB::table('material_receiveds')->update(['receipt_source' => 'DISPATCH']);

        $this->actingAs($accountant)->patch(route('material-received.accountant-verify', 1))->assertSessionHas('success');
        $this->assertSame('Bill Verified', MaterialReceived::find(1)->accountant_verification_status);
    }

    /* ------------------------------------------------------------ Helpers */

    public function test_rates_are_entered_on_a_placed_order_and_reach_its_unbilled_delivery(): void
    {
        $order = $this->order(60);
        $this->receive(['receipt_source' => 'PO', 'purchase_order_id' => $order->id], ['source_line_id' => 1, 'quantity_received' => 40])->assertSessionHas('success');
        $rates = ['items' => [1 => ['rate' => 400, 'discount_percent' => 10, 'tax_percent' => 28]], 'other_charges' => 500];

        $this->actingAs($this->engineer)->put(route('purchase-orders.update', $order), $rates)->assertForbidden();
        $accountant = $this->user('Accountant', ['accounts.manage', 'purchase_orders.view', 'material_received.view', 'material_received.accountant_verify']);
        $this->actingAs($accountant)->get(route('purchase-orders.edit', $order))->assertOk()->assertSee('Save rates');
        $this->put(route('purchase-orders.update', $order), $rates)->assertSessionHas('success');

        $this->assertEquals([24000, 2400, 6048, 28148], array_values($order->fresh()->only(['subtotal', 'discount_amount', 'tax_amount', 'grand_total'])));
        $this->assertEquals([400, 28], array_values((array) DB::table('material_received_items')->first(['rate', 'tax_percent'])));
        $rows = app(\App\Services\ReceiptBillService::class)->rows(MaterialReceived::with('items.purchaseOrderItem')->first());
        $this->assertEquals([1600, 14400, 28], [$rows[0]['discount'], $rows[0]['amount'], $rows[0]['tax']], 'The bill form starts from the order, with its discount.');

        DB::table('purchase_orders')->update(['status' => 'Cancelled']);
        $this->put(route('purchase-orders.update', $order), $rates)->assertStatus(422);
    }

    public function test_a_bill_photo_is_added_after_the_delivery_is_approved(): void
    {
        Storage::fake('public');
        $this->approvedStock(1, 5);
        DB::table('material_receiveds')->update(['receipt_source' => 'DIRECT']);
        $receipt = MaterialReceived::query()->firstOrFail();

        $this->assertSame(1, MaterialReceived::query()->billPhotoMissing()->count());
        $this->actingAs($this->engineer)->get(route('material-received.show', $receipt))->assertOk()->assertSee('Add the photo of the vendor');
        $this->post(route('material-received.bill-photos', $receipt), ['bill_photos' => [UploadedFile::fake()->image('bill.jpg')]])->assertSessionHas('success');
        $this->assertSame('Bill / Invoice', DB::table('material_received_photos')->value('photo_type'));
        $this->assertSame(0, MaterialReceived::query()->billPhotoMissing()->count());
    }

    public function test_an_old_delivery_without_items_opens(): void
    {
        Schema::table('material_receiveds', function (Blueprint $table): void {
            foreach (['unit', 'material_name', 'brand', 'specification'] as $column) {
                $table->string($column)->nullable();
            }
        });
        DB::table('project_units')->insert(['id' => 7, 'project_id' => 1, 'name' => 'Flat 101']);
        $accountant = $this->user('Accountant', ['material_received.view', 'material_received.accountant_verify', 'accounts.manage', 'material_verification.view']);

        foreach (['Submitted', 'Approved', 'Draft'] as $id => $status) {
            DB::table('material_receiveds')->insert(['id' => $id + 1, 'project_id' => 1, 'project_unit_id' => 7, 'user_id' => $this->engineer->id, 'status' => $status, 'received_date' => '2026-06-10', 'material_name' => 'Old cement', 'unit' => 'Bags', 'quantity_received' => 20]);
            foreach ([$accountant, $this->pmo, $this->engineer] as $user) {
                $this->actingAs($user)->get(route('material-received.show', $id + 1))->assertOk()->assertSee('Flat 101')->assertSee('Old cement')->assertSee('Bags');
            }
        }
        $this->actingAs($accountant)->get(route('material-received.index'))->assertOk()->assertSee('Old cement');
        $this->get(route('material-verifications.show', 2))->assertOk()->assertSee('Flat 101')->assertSee('Bags');
    }

    private function user(string $role, array $permissions): User
    {
        $role = Role::create(['name' => $role]);
        $role->permissions()->attach(collect($permissions)->map(fn (string $name) => Permission::firstOrCreate(['name' => $name], ['is_active' => true])->id));

        return User::forceCreate(['name' => $role->name, 'email' => $role->name.'@example.test', 'password' => 'x', 'role_id' => $role->id, 'account_status' => 'Active', 'must_change_password' => 0]);
    }

    private function cement(): array
    {
        return ['material_type_id' => 1, 'unit_master_id' => 1];
    }

    private function order(float $quantity): PurchaseOrder
    {
        $order = PurchaseOrder::forceCreate(['po_number' => 'PO-1', 'project_id' => 1, 'status' => 'Issued', 'vendor_name' => 'Vendor']);
        $none = array_fill_keys(self::QUANTITIES, 0);
        DB::table('purchase_order_items')->insert(['id' => 1, 'purchase_order_id' => $order->id, 'ordered_quantity' => $quantity, 'rate' => 380] + $this->cement() + $none);
        DB::table('purchase_order_item_allocations')->insert(['id' => 1, 'purchase_order_item_id' => 1, 'material_requirement_item_id' => 1, 'allocated_quantity' => $quantity] + $none);

        return $order;
    }

    private function dispatchTo(int $projectId, float $quantity, ?int $requirementItemId, array $attributes = []): MaterialDispatch
    {
        $dispatch = MaterialDispatch::forceCreate($attributes + ['dispatch_number' => 'MD-'.MaterialDispatch::query()->count(), 'project_id' => $projectId, 'project_name' => 'Site', 'status' => 'Dispatched', 'source_type' => 'HEAD_OFFICE', 'dispatch_from' => 'Head Office', 'dispatch_date' => '2026-12-01']);
        $itemId = DB::table('material_dispatch_items')->insertGetId(['material_dispatch_id' => $dispatch->id, 'dispatched_quantity' => $quantity] + $this->cement() + array_fill_keys(self::QUANTITIES, 0));
        if ($requirementItemId) {
            DB::table('material_dispatch_item_allocations')->insert(['material_dispatch_item_id' => $itemId, 'material_requirement_item_id' => $requirementItemId, 'allocated_quantity' => $quantity, 'received_quantity' => 0]);
        }

        return $dispatch;
    }

    private function approvedStock(int $projectId, float $quantity): void
    {
        $receipt = MaterialReceived::forceCreate(['project_id' => $projectId, 'status' => 'Approved', 'receipt_source' => 'DIRECT', 'received_date' => '2026-12-01']);
        DB::table('material_received_items')->insert(['material_received_id' => $receipt->id, 'quantity_received' => $quantity, 'accepted_quantity' => $quantity, 'short_quantity' => 0, 'damaged_quantity' => 0, 'rejected_quantity' => 0] + $this->cement());
    }

    private function form(array $header, array $item): array
    {
        return $header + ['received_date' => now()->format('Y-m-d'), 'submit_now' => 1, 'items' => [$item]];
    }

    private function receive(array $header, array $item): TestResponse
    {
        return $this->actingAs($this->engineer)->post(route('material-received.store'), $this->form($header, $item));
    }

    private function fulfilled(): float
    {
        return (float) DB::table('material_requirement_items')->where('id', 1)->value('fulfilled_quantity');
    }

    private function needed(): float
    {
        return app(RequirementSupplyService::class)->forItems(MaterialRequirementItem::query()->get())[1]['needed'];
    }

    private function stock(int $projectId): float
    {
        return (float) app(MaterialInventoryService::class)->projectInventory($projectId)->sum('available_qty');
    }
}
