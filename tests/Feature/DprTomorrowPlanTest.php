<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TomorrowPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** Loading the day's records for a DPR when the engineer has planned tomorrow's work. */
class DprTomorrowPlanTest extends TestCase
{
    use CreatesSimpleTables;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $place = ['project_id', 'project_block_id', 'project_floor_id', 'project_unit_id', 'project_room_id', 'project_subspace_id'];
        $record = [['status', 'attendance_date', 'received_date', 'consumed_date', 'required_date', 'requirement_date', 'issue_date', 'usage_date', 'photo_date', 'work_date', 'deleted_at'], [...$place, 'dpr_id', 'user_id', 'created_by', 'engineer_id']];
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'project_blocks' => [['name'], $place],
            'project_floors' => [['name'], $place],
            'project_units' => [['name'], $place],
            'project_rooms' => [['name'], $place],
            'project_subspaces' => [['name'], $place],
            'activities' => [['activity_name'], []],
            'contractors' => [['contractor_name'], []],
            'dprs' => [['status', 'dpr_date'], ['project_id', 'user_id']],
            'labour_attendances' => $record,
            'dpr_labour_attendances' => [[], ['dpr_id', 'labour_attendance_id', 'created_by']],
            'work_done_headers' => $record,
            'work_done_items' => [[], [...$place, 'dpr_id', 'work_done_header_id']],
            'material_receiveds' => $record,
            'material_consumeds' => $record,
            'material_requirements' => $record,
            'site_issues' => $record,
            'machinery_daily_usages' => $record,
            'site_photo_entries' => $record,
            'tomorrow_plans' => [['unit', 'planned_date', 'priority', 'status'], [...$place, 'dpr_id', 'activity_id', 'contractor_id', 'planned_quantity', 'planned_labour', 'created_by']],
        ]);

        $role = Role::forceCreate(['name' => 'Admin']);
        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'a@example.com', 'password' => 'x', 'account_status' => 'Active', 'role_id' => $role->id, 'must_change_password' => 0]);
        DB::table('projects')->insert(['project_name' => 'MYR Heights', 'status' => 'Active']);
        DB::table('project_floors')->insert(['name' => 'First Floor', 'project_id' => 1]);
        DB::table('project_units')->insert(['name' => 'Flat 101', 'project_id' => 1]);
        DB::table('activities')->insert(['activity_name' => 'Plastering']);
    }

    public function test_a_tomorrow_plan_is_loaded_with_its_flat_and_measuring_unit(): void
    {
        $plan = $this->plan(['project_floor_id' => 1, 'project_unit_id' => 1]);

        $this->load()
            ->assertOk()
            ->assertJsonPath('counts.tomorrow_plans', 1)
            ->assertJsonPath('tomorrow_plans.0.id', $plan->id)
            ->assertJsonPath('tomorrow_plans.0.activity', 'Plastering')
            ->assertJsonPath('tomorrow_plans.0.location', 'First Floor → Flat 101')
            ->assertJsonPath('tomorrow_plans.0.unit', 'Sqft');
    }

    public function test_a_tomorrow_plan_without_a_flat_is_loaded(): void
    {
        $this->plan([]);

        $this->load()->assertOk()->assertJsonPath('tomorrow_plans.0.location', '-');
    }

    public function test_a_returned_dpr_loads_the_plan_already_in_it(): void
    {
        DB::table('dprs')->insert(['project_id' => 1, 'user_id' => $this->admin->id, 'dpr_date' => now()->toDateString(), 'status' => 'Rejected']);
        $this->plan(['project_unit_id' => 1, 'dpr_id' => 1]);

        $this->load(['dpr_id' => 1])->assertOk()->assertJsonPath('tomorrow_plans.0.location', 'Flat 101');
    }

    private function plan(array $values): TomorrowPlan
    {
        return TomorrowPlan::forceCreate($values + [
            'project_id' => 1, 'activity_id' => 1, 'unit' => 'Sqft', 'planned_quantity' => 100,
            'planned_date' => now()->addDay()->toDateString(), 'status' => 'Draft', 'created_by' => $this->admin->id,
        ]);
    }

    private function load(array $query = [])
    {
        return $this->actingAs($this->admin)->getJson(route('dprs.execution-data', $query + [
            'project_id' => 1,
            'dpr_date' => now()->toDateString(),
        ]));
    }
}
