<?php

namespace Tests\Feature;

use App\Models\MaterialRequirement;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\MaterialRequirementCancellation;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

class MaterialRequirementCancellationTest extends TestCase
{
    use CreatesSimpleTables;

    private User $engineer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'material_requirements' => [['status', 'cancelled_at', 'cancellation_reason'], ['project_id', 'cancelled_by', 'required_quantity', 'fulfilled_quantity']],
            'material_requirement_items' => [[], ['material_requirement_id', 'required_quantity', 'fulfilled_quantity', 'sort_order']],
            'purchase_orders' => [['po_number', 'status', 'cancelled_at', 'cancellation_reason'], ['project_id', 'cancelled_by']],
            'purchase_order_items' => [[], ['purchase_order_id', 'received_quantity', 'short_quantity', 'sort_order']],
            'purchase_order_item_allocations' => [[], ['purchase_order_item_id', 'material_requirement_item_id', 'allocated_quantity']],
            'material_dispatches' => [['dispatch_number', 'status', 'dispatched_at'], ['project_id', 'dispatched_by']],
            'material_dispatch_items' => [[], ['material_dispatch_id', 'sort_order']],
            'material_dispatch_item_allocations' => [[], ['material_dispatch_item_id', 'material_requirement_item_id', 'allocated_quantity']],
            'material_receiveds' => [['status'], ['purchase_order_id', 'project_id']],
        ]);

        $edit = Permission::create(['name' => 'material_required.edit', 'is_active' => true]);
        $view = Permission::create(['name' => 'material_required.view', 'is_active' => true]);
        $order = Permission::create(['name' => 'purchase_orders.place_order', 'is_active' => true]);
        $this->engineer = $this->user('Engineer', [$view, $edit]);
        $this->admin = $this->user('Admin', [$view, $edit, $order, Permission::create(['name' => 'material_dispatches.dispatch', 'is_active' => true])]);
        DB::table('projects')->insert(['id' => 1, 'project_name' => 'Site', 'status' => 'Active']);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $this->engineer->id]);
    }

    public function test_an_engineer_can_cancel_before_approval_but_not_after(): void
    {
        $submitted = $this->requirement('Submitted');
        $approved = $this->requirement('Approved');

        $this->cancel($this->engineer, $submitted)->assertRedirect()->assertSessionHas('success');
        $this->cancel($this->engineer, $approved)->assertForbidden();

        $this->assertSame(['Cancelled', 'Not needed', $this->engineer->id], [$submitted->fresh()->status, $submitted->fresh()->cancellation_reason, (int) $submitted->fresh()->cancelled_by]);
        $this->assertSame('Approved', $approved->fresh()->status);
        $this->assertEquals(0, $submitted->fresh()->total_pending_quantity);
    }

    public function test_a_reason_is_required(): void
    {
        $requirement = $this->requirement('Approved');

        $this->cancel($this->admin, $requirement, ['reason' => ' '])->assertSessionHasErrors('reason', null, 'cancel');
        $this->assertSame('Approved', $requirement->fresh()->status);
    }

    public function test_the_chosen_order_is_cancelled_too(): void
    {
        $requirement = $this->requirement('Approved');
        $chosen = $this->order([$requirement]);
        $other = $this->order([$requirement]);

        $this->cancel($this->admin, $requirement, ['purchase_orders' => [$chosen->id]])->assertSessionHas('success');

        $this->assertSame(['Cancelled', 'Issued'], [$chosen->fresh()->status, $other->fresh()->status]);
        $this->assertStringContainsString('Not needed', $chosen->fresh()->cancellation_reason);
    }

    public function test_an_order_that_is_shared_or_received_stays_open(): void
    {
        $requirement = $this->requirement('Approved');
        $shared = $this->order([$requirement, $this->requirement('Approved')]);
        $received = $this->order([$requirement], 4);
        $drafted = $this->order([$requirement]);
        DB::table('material_receiveds')->insert(['purchase_order_id' => $drafted->id, 'status' => 'Draft']);

        foreach ([$shared, $received, $drafted] as $order) {
            $this->cancel($this->admin, $requirement, ['purchase_orders' => [$order->id]])->assertSessionHasErrors('cancel', null, 'cancel');
        }
        $this->assertSame('Approved', $requirement->fresh()->status, 'Nothing is cancelled when an order cannot be.');

        $this->cancel($this->admin, $requirement)->assertSessionHas('success');
        $this->assertSame(['Issued', 'Issued', 'Issued'], [$shared->fresh()->status, $received->fresh()->status, $drafted->fresh()->status]);
    }

    public function test_a_supplied_or_cancelled_requirement_cannot_be_cancelled(): void
    {
        $supplied = $this->requirement('Approved', 10);

        $this->cancel($this->admin, $supplied)->assertForbidden();
        $this->cancel($this->admin, $this->requirement('Cancelled'))->assertSessionHasErrors('cancel', null, 'cancel');
        $this->assertSame('Approved', $supplied->fresh()->status);
    }

    public function test_a_draft_order_cannot_be_placed_for_a_cancelled_requirement(): void
    {
        $requirement = $this->requirement('Approved');
        $order = $this->order([$requirement], 0, 'Draft');
        $this->cancel($this->admin, $requirement);

        $this->post(route('purchase-orders.place-order', $order))->assertSessionHas('error');
        $this->assertSame('Draft', $order->fresh()->status);
        $this->assertSame($requirement->number, MaterialRequirementCancellation::cancelledInOrder($order));
    }

    public function test_a_draft_dispatch_cannot_be_sent_for_a_cancelled_requirement(): void
    {
        $requirement = $this->requirement('Approved');
        $dispatchId = DB::table('material_dispatches')->insertGetId(['dispatch_number' => 'MD-1', 'project_id' => 1, 'status' => 'Draft']);
        $itemId = DB::table('material_dispatch_items')->insertGetId(['material_dispatch_id' => $dispatchId]);
        DB::table('material_dispatch_item_allocations')->insert(['material_dispatch_item_id' => $itemId, 'material_requirement_item_id' => $requirement->items()->value('id')]);
        $this->cancel($this->admin, $requirement);

        $this->patch(route('material-dispatches.dispatch', $dispatchId))->assertSessionHasErrors('dispatch');
        $this->assertSame('Draft', DB::table('material_dispatches')->value('status'));
    }

    private function cancel(User $user, MaterialRequirement $requirement, array $data = [])
    {
        return $this->actingAs($user)->patch(route('material-requirements.cancel', $requirement), $data + ['reason' => 'Not needed']);
    }

    private function requirement(string $status, float $supplied = 0): MaterialRequirement
    {
        $requirement = MaterialRequirement::create(['project_id' => 1, 'status' => $status]);
        DB::table('material_requirement_items')->insert(['material_requirement_id' => $requirement->id, 'required_quantity' => 10, 'fulfilled_quantity' => $supplied]);

        return $requirement;
    }

    /** @param list<MaterialRequirement> $requirements */
    private function order(array $requirements, float $received = 0, string $status = 'Issued'): PurchaseOrder
    {
        $order = PurchaseOrder::create(['po_number' => 'PO-'.uniqid(), 'project_id' => 1, 'status' => $status]);

        foreach ($requirements as $requirement) {
            $itemId = DB::table('purchase_order_items')->insertGetId(['purchase_order_id' => $order->id, 'received_quantity' => $received, 'short_quantity' => 0]);
            DB::table('purchase_order_item_allocations')->insert([
                'purchase_order_item_id' => $itemId,
                'material_requirement_item_id' => $requirement->items()->value('id'),
                'allocated_quantity' => 10,
            ]);
        }

        return $order;
    }

    /** @param list<Permission> $permissions */
    private function user(string $roleName, array $permissions): User
    {
        $role = Role::create(['name' => $roleName]);
        $role->permissions()->attach(array_column($permissions, 'id'));

        return User::create([
            'name' => $roleName, 'email' => strtolower($roleName).'@example.test', 'password' => 'secret',
            'role_id' => $role->id, 'account_status' => 'Active',
        ]);
    }
}
