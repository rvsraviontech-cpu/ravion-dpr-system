<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** The list behind Trade, Assembly, Element, Work Item and Micro Operation on the Work Done form. */
class WorkOperationLookupTest extends TestCase
{
    use CreatesSimpleTables;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'work_done_bible_stages' => [['stage_name'], []],
            'work_done_bible_assemblies' => [['assembly_name'], []],
            'work_done_bible_work_items' => [['work_item_name'], []],
            'work_done_bible_operations' => [['micro_operation', 'record_type', 'uom', 'trade', 'element', 'wd_code'], ['stage_id', 'assembly_id', 'work_item_id']],
            'work_done_bible_project_type_assignments' => [[], ['project_id', 'bible_project_type_id']],
            'work_done_bible_project_applicabilities' => [['applicability'], ['operation_id', 'project_id', 'is_enabled']],
        ]);

        DB::table('projects')->insert([['id' => 1, 'project_name' => 'Lotus Villas', 'status' => 'Active'], ['id' => 2, 'project_name' => 'Green Heights', 'status' => 'Active']]);
        DB::table('work_done_bible_operations')->insert(['id' => 1, 'micro_operation' => 'Brick masonry', 'record_type' => 'PHYSICAL', 'trade' => 'Masonry', 'uom' => 'Sqft']);
    }

    #[DataProvider('officeRoles')]
    public function test_office_roles_get_the_operations_of_every_project(string $role): void
    {
        $this->signInAs($role);

        $this->operations(1)->assertOk()->assertJsonPath('operations.0.trade', 'Masonry');
        $this->operations(2)->assertOk();
    }

    public static function officeRoles(): array
    {
        return [['Admin'], ['CEO'], ['PMO'], ['DGM']];
    }

    #[DataProvider('siteRoles')]
    public function test_engineers_get_only_their_assigned_projects(string $role): void
    {
        $user = $this->signInAs($role);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $user->id]);

        $this->operations(1)->assertOk()->assertJsonPath('operations.0.trade', 'Masonry');
        $this->operations(2)->assertForbidden();
    }

    public static function siteRoles(): array
    {
        return [['Engineer'], ['Site Engineer']];
    }

    public function test_site_clearance_and_testing_are_offered_unless_switched_off_for_the_project(): void
    {
        DB::table('work_done_bible_stages')->insert([['id' => 4, 'stage_name' => 'Site Clearance'], ['id' => 46, 'stage_name' => 'Testing']]);
        DB::table('work_done_bible_operations')->insert([
            ['id' => 2, 'micro_operation' => 'Debris loading/disposal', 'record_type' => 'CONTROL', 'uom' => 'm2', 'stage_id' => 4],
            ['id' => 3, 'micro_operation' => 'Plumbing flushing', 'record_type' => 'TEST', 'uom' => 'Nos', 'stage_id' => 46],
        ]);
        DB::table('work_done_bible_project_applicabilities')->insert(['project_id' => 2, 'operation_id' => 3, 'applicability' => 'Not Applicable', 'is_enabled' => 0]);
        $this->signInAs('PMO');

        $this->assertSame([null, 'Site Clearance', 'Testing'], $this->operations(1)->json('operations.*.stage_name'));
        $this->assertSame([null, 'Site Clearance'], $this->operations(2)->json('operations.*.stage_name'));
    }

    private function signInAs(string $roleName): User
    {
        $role = Role::query()->forceCreate(['name' => $roleName]);
        $user = User::query()->forceCreate(['name' => 'Test', 'email' => 'test@example.com', 'password' => 'x', 'account_status' => 'Active', 'role_id' => $role->id, 'must_change_password' => 0]);
        $this->actingAs($user);

        return $user;
    }

    private function operations(int $projectId): TestResponse
    {
        return $this->getJson(route('work-done-bible.approved-operations', ['project_id' => $projectId]));
    }
}
