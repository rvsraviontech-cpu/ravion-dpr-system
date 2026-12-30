<?php

namespace Tests\Feature;

use App\Models\MaterialConsumed;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\MaterialInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** Site 1 has 50 bags of cement (product 1) in approved stock and 20 more that wait for PMO. */
class MaterialConsumptionTest extends TestCase
{
    use CreatesSimpleTables;

    private const MATERIAL = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];

    private const CEMENT = ['material_type_id' => 1, 'unit_master_id' => 1];

    private User $engineer;

    private User $pmo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $place = ['project_id', 'project_block_id', 'project_floor_id', 'project_unit_id', 'project_room_id', 'sequence'];
        $received = ['quantity_received', 'accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity'];
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'notifications' => [['type', 'data', 'read_at', 'notifiable_type'], ['notifiable_id']],
            'projects' => [['project_name', 'project_code', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'project_blocks' => [['name'], $place],
            'project_floors' => [['name'], $place],
            'project_units' => [['name'], $place],
            'project_rooms' => [['name'], $place],
            'project_subspaces' => [['name'], $place],
            'contractors' => [['contractor_name'], ['status']],
            'activity_divisions' => [['name'], ['sequence']],
            'activities' => [['activity_name'], ['activity_division_id']],
            'unit_masters' => [['unit_name', 'unit_code', 'symbol'], []],
            'material_categories' => [['category_name'], []],
            'materials' => [['material_name'], []],
            'material_types' => [['material_type_name', 'material_group'], ['unit_master_id']],
            'material_variants' => [['variant_name', 'size_dimension', 'finish', 'colour_shade'], ['material_type_id', 'material_specification_id', 'material_grade_id']],
            'material_specifications' => [['specification_name'], ['material_type_id']],
            'material_grades' => [['grade_name'], ['material_type_id']],
            'brand_masters' => [['brand_name'], ['material_type_id']],
            'material_dispatches' => [['status', 'source_type'], ['project_id', 'source_project_id']],
            'material_dispatch_items' => [[], ['material_dispatch_id', ...self::MATERIAL, 'dispatched_quantity', 'sort_order']],
            'material_receiveds' => [['status'], ['project_id']],
            'material_received_items' => [[], ['material_received_id', ...self::MATERIAL, ...$received, 'sort_order']],
            'work_done_headers' => [['work_date', 'status'], ['project_id', 'user_id']],
            'work_done_items' => [[], ['work_done_header_id', 'activity_id', 'activity_division_id']],
            'work_done_reported_materials' => [['stock_key'], ['work_done_item_id', 'quantity_reported']],
            'material_consumeds' => [
                ['consumed_date', 'consumed_time', 'status', 'remarks', 'unit', 'wastage_reason', 'submitted_at', 'approved_at', 'return_reason', 'returned_at'],
                ['dpr_id', 'work_done_item_id', 'user_id', 'project_subspace_id', ...$place, 'contractor_id', 'related_work_output_quantity', 'approved_by', 'returned_by', 'activity_division_id', 'activity_id', 'material_category_id', 'material_id', 'quantity_consumed', 'wastage_quantity'],
            ],
            'material_consumed_items' => [['wastage_reason', 'remarks'], ['material_consumed_id', 'activity_division_id', 'activity_id', ...self::MATERIAL, 'quantity_consumed', 'wastage_quantity', 'sort_order']],
        ]);

        $this->engineer = $this->user('Engineer', ['material_consumed.view', 'material_consumed.create', 'material_consumed.edit']);
        $this->pmo = $this->user('PMO', ['material_consumed.view', 'material_consumed.approve']);
        DB::table('projects')->insert([
            ['id' => 1, 'project_name' => 'Lotus Villas', 'status' => 'Active'],
            ['id' => 2, 'project_name' => 'Green Heights', 'status' => 'Active'],
        ]);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $this->engineer->id]);
        DB::table('project_blocks')->insert([['id' => 1, 'name' => 'Block A', 'project_id' => 1], ['id' => 2, 'name' => 'Tower 1', 'project_id' => 2]]);
        DB::table('unit_masters')->insert(['id' => 1, 'unit_name' => 'Bag', 'unit_code' => 'Bag']);
        DB::table('activity_divisions')->insert(['id' => 1, 'name' => 'RCC']);
        DB::table('activities')->insert(['id' => 1, 'activity_name' => 'Slab casting', 'activity_division_id' => 1]);
        DB::table('material_types')->insert([['id' => 1, 'material_type_name' => 'Cement'], ['id' => 2, 'material_type_name' => 'Sand']]);
        DB::table('material_receiveds')->insert([['id' => 1, 'project_id' => 1, 'status' => 'Approved'], ['id' => 2, 'project_id' => 1, 'status' => 'Submitted']]);
        DB::table('material_received_items')->insert([
            ['material_received_id' => 1, 'quantity_received' => 50, 'accepted_quantity' => 50] + self::CEMENT,
            ['material_received_id' => 2, 'quantity_received' => 20, 'accepted_quantity' => 20] + self::CEMENT,
        ]);
    }

    public function test_an_entry_is_submitted_and_leaves_the_stock_when_approved(): void
    {
        $this->consume(['quantity_consumed' => 30, 'wastage_quantity' => 2, 'wastage_reason' => 'Spillage', 'activity_id' => 1])->assertSessionHas('success');

        $entry = MaterialConsumed::query()->firstOrFail();
        $this->assertSame('Submitted', $entry->status);
        $this->assertEquals(1, $entry->items->first()->activity_division_id, 'The division follows the activity.');
        $this->assertEquals([50, 18], $this->stock());

        $this->actingAs($this->pmo)->get(route('material-consumed.show', $entry))->assertOk()->assertSee('Spillage')->assertSee('Send back');
        $this->patch(route('material-consumed.approve', $entry))->assertSessionHas('success');

        $this->assertEquals([18, 18], $this->stock());
        $this->assertEquals($this->pmo->id, $entry->fresh()->approved_by);
        $this->patch(route('material-consumed.approve', $entry))->assertSessionHas('error');
    }

    public function test_received_material_can_be_reported_before_its_receipt_is_approved(): void
    {
        $this->consume(['quantity_consumed' => 60])->assertSessionHas('success');
        $entry = MaterialConsumed::query()->firstOrFail();

        $this->actingAs($this->pmo)->patch(route('material-consumed.approve', $entry))->assertSessionHas('error');
        $this->assertSame('Submitted', $entry->fresh()->status);

        DB::table('material_receiveds')->where('id', 2)->update(['status' => 'Approved']);
        $this->patch(route('material-consumed.approve', $entry))->assertSessionHas('success');
        $this->assertEquals([10, 10], $this->stock());
    }

    public function test_more_than_the_site_has_stays_a_draft(): void
    {
        $this->consume(['quantity_consumed' => 40], ['quantity_consumed' => 31])->assertSessionHas('error');

        $this->assertSame('Draft', MaterialConsumed::query()->value('status'));
        $this->assertEquals([50, 50], $this->stock());
    }

    public function test_pmo_sends_an_entry_back_and_the_site_corrects_it(): void
    {
        $this->consume(['quantity_consumed' => 45]);
        $entry = MaterialConsumed::query()->firstOrFail();

        $this->actingAs($this->engineer)->patch(route('material-consumed.send-back', $entry), ['return_reason' => 'x'])->assertForbidden();
        $this->actingAs($this->pmo)->patch(route('material-consumed.send-back', $entry), ['return_reason' => ''])->assertSessionHasErrors('return_reason');
        $this->patch(route('material-consumed.send-back', $entry), ['return_reason' => 'It was 4.5 bags'])->assertSessionHas('success');
        $this->assertEquals([50, 50], $this->stock());

        $this->actingAs($this->engineer)->get(route('material-consumed.edit', $entry))->assertOk()->assertSee('It was 4.5 bags');
        $this->put(route('material-consumed.update', $entry), $this->form([['quantity_consumed' => 4.5]]))->assertSessionHas('success');

        $entry->refresh();
        $this->assertSame(['Submitted', null], [$entry->status, $entry->return_reason]);
        $this->assertEquals([50, 45.5], $this->stock());
        $this->get(route('material-consumed.edit', $entry))->assertForbidden();
    }

    public function test_wrong_entries_are_refused(): void
    {
        $this->consume(['quantity_consumed' => 5, 'wastage_quantity' => 1])->assertSessionHasErrors('items.0.wastage_reason');
        $this->consume(['quantity_consumed' => 0])->assertSessionHasErrors('items.0.quantity_consumed');
        $this->consume(['quantity_consumed' => 5, 'material_type_id' => 2])->assertSessionHasErrors('items.0.material_type_id');
        $this->actingAs($this->engineer);
        $this->post(route('material-consumed.store'), ['project_id' => 2] + $this->form([['quantity_consumed' => 5]]))->assertSessionHasErrors('project_id');
        $this->post(route('material-consumed.store'), ['project_block_id' => 2] + $this->form([['quantity_consumed' => 5]]))->assertSessionHasErrors('project_block_id');
        $this->post(route('material-consumed.store'), ['consumed_date' => today()->addDay()->toDateString()] + $this->form([['quantity_consumed' => 5]]))->assertSessionHasErrors('consumed_date');
        $this->assertSame(0, MaterialConsumed::query()->count());

        $this->actingAs($this->pmo)->get(route('material-consumed.create'))->assertForbidden();
        $this->post(route('material-consumed.store'), $this->form([['quantity_consumed' => 5]]))->assertForbidden();
    }

    public function test_the_form_offers_the_stock_and_what_work_done_reported(): void
    {
        $key = app(MaterialInventoryService::class)->itemKey(1, self::CEMENT);
        DB::table('work_done_headers')->insert(['id' => 1, 'project_id' => 1, 'user_id' => $this->engineer->id, 'work_date' => today()->toDateString()]);
        DB::table('work_done_items')->insert(['id' => 1, 'work_done_header_id' => 1, 'activity_id' => 1, 'activity_division_id' => 1]);
        DB::table('work_done_reported_materials')->insert(['work_done_item_id' => 1, 'stock_key' => $key, 'quantity_reported' => 12]);

        $url = route('material-consumed.project-inventory', ['project' => 1, 'date' => today()->toDateString()]);
        $this->actingAs($this->engineer)->getJson($url)->assertOk()
            ->assertJsonPath('inventory.0.usable_qty', 70)
            ->assertJsonPath('inventory.0.waiting_qty', 20)
            ->assertJsonPath('work_done.0.quantity', 12)
            ->assertJsonPath('work_done.0.activity_id', 1);

        $this->consume(['quantity_consumed' => 10]);
        $this->getJson($url)->assertJsonPath('work_done.0.quantity', 2)->assertJsonPath('entries.0.summary', 'Cement 10 Bag');
        $this->getJson(route('material-consumed.project-inventory', 2))->assertForbidden();

        $this->get(route('material-consumed.create'))->assertOk()->assertSee('Lotus Villas')->assertDontSee('Tower 1');
        $this->get(route('material-consumed.index'))->assertOk()->assertSee('Cement');
    }

    public function test_work_done_can_report_material_that_was_entered_as_consumed_first(): void
    {
        $this->consume(['quantity_consumed' => 68, 'wastage_quantity' => 2, 'wastage_reason' => 'Spillage'])->assertSessionHas('success');
        $offered = fn (string $date) => $this->actingAs($this->engineer)
            ->getJson(route('work-done.available-materials', ['project_id' => 1, 'work_date' => $date]))->assertOk();

        $offered(today()->toDateString())->assertJsonCount(1, 'data')->assertJsonPath('data.0.available_qty', 70);
        $offered(today()->subDay()->toDateString())->assertJsonPath('data.0.available_qty', 70);
        $offered(today()->addDay()->toDateString())->assertJsonCount(0, 'data');
    }

    public function test_old_entries_with_the_material_on_the_entry_itself_still_open(): void
    {
        DB::table('materials')->insert(['id' => 1, 'material_name' => 'River sand']);
        $id = DB::table('material_consumeds')->insertGetId([
            'project_id' => 1, 'user_id' => $this->engineer->id, 'consumed_date' => today()->toDateString(), 'status' => 'Submitted',
            'material_id' => 1, 'activity_id' => 1, 'unit' => 'CFT', 'quantity_consumed' => 12, 'wastage_quantity' => 0,
        ]);

        $this->actingAs($this->engineer)->get(route('material-consumed.index'))->assertOk()->assertSee('River sand')->assertSee('Slab casting');
        $this->get(route('material-consumed.show', $id))->assertOk()->assertSee('River sand');
    }

    private function consume(array ...$rows): TestResponse
    {
        return $this->actingAs($this->engineer)->post(route('material-consumed.store'), $this->form($rows));
    }

    private function form(array $rows): array
    {
        return [
            'project_id' => 1,
            'project_block_id' => 1,
            'consumed_date' => today()->toDateString(),
            'submit_now' => 1,
            'items' => array_map(fn (array $row): array => $row + self::CEMENT, $rows),
        ];
    }

    /** Cement in approved stock, and what is left of it once waiting entries are approved. */
    private function stock(): array
    {
        $row = app(MaterialInventoryService::class)->projectInventory(1)->first();

        return [$row['book_stock_qty'], $row['available_qty']];
    }

    private function user(string $role, array $permissions): User
    {
        $record = Role::query()->create(['name' => $role]);
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name]);
            DB::table('permission_role')->insert(['permission_id' => $permission->id, 'role_id' => $record->id]);
        }

        return User::query()->forceCreate([
            'name' => $role, 'email' => strtolower($role).'@example.test', 'password' => 'secret-password',
            'role_id' => $record->id, 'account_status' => 'Active', 'must_change_password' => 0,
        ]);
    }
}
