<?php

namespace Tests\Feature;

use App\Models\Dpr;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkDoneItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** On 30 Dec, Ravi (1) and Suresh (2) are present at site 1, Ganesh (3) is absent. Anil (4) is only at site 2. */
class WorkDoneLabourTest extends TestCase
{
    use CreatesSimpleTables;

    private const DAY = '2026-12-30';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $place = ['project_block_id', 'project_floor_id', 'project_unit_id', 'project_room_id', 'project_subspace_id'];
        $material = ['material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id', 'brand_master_id', 'unit_master_id'];
        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'projects' => [['project_name', 'status'], []],
            'project_user' => [[], ['project_id', 'user_id']],
            'contractors' => [['contractor_name'], ['status']],
            'labour_groups' => [['name'], []],
            'designation_roles' => [['name'], []],
            'labours' => [['labour_code', 'full_name', 'deleted_at'], ['labour_group_id', 'designation_role_id', 'contractor_id']],
            'attendance_statuses' => [['code', 'name'], ['counts_as_present']],
            'labour_attendances' => [['attendance_date', 'attendance_type', 'work_session_name', 'status', 'deleted_at'], ['project_id']],
            'labour_attendance_details' => [['deleted_at'], ['labour_attendance_id', 'labour_id', 'attendance_status_id', 'designation_role_id', 'contractor_id']],
            'work_done_bible_operations' => [['micro_operation', 'record_type', 'uom'], ['stage_id']],
            'work_done_bible_project_type_assignments' => [[], ['project_id', 'bible_project_type_id']],
            'work_done_bible_template_operations' => [['review_status'], ['operation_id', 'project_type_id', 'is_enabled']],
            'work_done_bible_project_applicabilities' => [['applicability'], ['operation_id', 'project_id', 'is_enabled']],
            'work_activities' => [['name'], []],
            'activities' => [['activity_name'], []],
            'activity_mappings' => [['activity_name'], []],
            'work_done_headers' => [['work_date', 'status', 'remarks'], ['project_id', 'user_id']],
            'work_done_items' => [
                ['unit', 'execution_status', 'remarks', 'review_status'],
                ['work_done_header_id', 'dpr_id', 'work_stage_id', 'activity_division_id', 'activity_id', 'activity_mapping_id', 'work_activity_id', 'bible_operation_id', 'contractor_id', ...$place, 'quantity_completed', 'progress_percentage', 'sort_order'],
            ],
            'work_done_item_labours' => [['remarks'], ['work_done_item_id', 'labour_id', 'designation_role_id', 'labour_group_id', 'contractor_id', 'quantity', 'sort_order']],
            'work_done_reported_materials' => [['stock_key'], ['work_done_item_id', ...$material, 'quantity_reported', 'sort_order']],
            'work_done_item_machinery' => [['equipment_name'], ['work_done_item_id', 'quantity', 'operating_hours', 'sort_order']],
            'dpr_work_photos' => [['file_path'], ['work_done_item_id', 'sort_order']],
            'material_types' => [['material_type_name'], []],
            'material_dispatches' => [['status', 'source_type'], ['project_id', 'source_project_id']],
            'material_dispatch_items' => [[], ['material_dispatch_id', ...$material, 'dispatched_quantity', 'sort_order']],
            'material_receiveds' => [['status'], ['project_id']],
            'material_received_items' => [[], ['material_received_id', ...$material, 'quantity_received', 'accepted_quantity', 'short_quantity', 'damaged_quantity', 'rejected_quantity', 'sort_order']],
            'material_consumeds' => [['consumed_date', 'status'], ['project_id', 'work_done_item_id']],
            'material_consumed_items' => [[], ['material_consumed_id', ...$material, 'quantity_consumed', 'wastage_quantity', 'sort_order']],
        ]);

        $role = Role::query()->forceCreate(['name' => 'Engineer']);
        $engineer = User::query()->forceCreate(['name' => 'Imran', 'email' => 'imran@example.com', 'password' => 'x', 'account_status' => 'Active', 'role_id' => $role->id, 'must_change_password' => 0]);
        DB::table('projects')->insert([['id' => 1, 'project_name' => 'Lotus Villas', 'status' => 'Active'], ['id' => 2, 'project_name' => 'Green Heights', 'status' => 'Active']]);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => $engineer->id]);
        DB::table('labour_groups')->insert(['id' => 1, 'name' => 'Masons']);
        DB::table('designation_roles')->insert(['id' => 1, 'name' => 'Mason']);
        DB::table('attendance_statuses')->insert([['id' => 1, 'code' => 'P', 'name' => 'Present', 'counts_as_present' => 1], ['id' => 2, 'code' => 'A', 'name' => 'Absent', 'counts_as_present' => 0]]);
        DB::table('work_done_bible_operations')->insert([['id' => 1, 'micro_operation' => 'Brick masonry', 'record_type' => 'PHYSICAL', 'uom' => 'Sqft'], ['id' => 2, 'micro_operation' => 'Plastering', 'record_type' => 'PHYSICAL', 'uom' => 'Sqft']]);
        foreach ([1 => 'Ravi Kumar', 2 => 'Suresh Yadav', 3 => 'Ganesh Patil', 4 => 'Anil Reddy'] as $id => $name) {
            DB::table('labours')->insert(['id' => $id, 'labour_code' => "LAB-{$id}", 'full_name' => $name, 'labour_group_id' => 1, 'designation_role_id' => 1]);
        }
        $this->sheet(1, 1, 'submitted', [1 => 1, 2 => 1, 3 => 2]);
        $this->sheet(2, 2, 'approved', [4 => 1]);
        $this->actingAs($engineer);
    }

    public function test_the_list_has_only_labour_present_at_the_site_and_waiting_attendance_counts(): void
    {
        $this->assertSame(['waiting', ['Ravi Kumar', 'Suresh Yadav']], $this->present());

        DB::table('labour_attendances')->where('id', 1)->update(['status' => 'approved']);
        $this->assertSame('approved', $this->present()[0]);

        DB::table('labour_attendances')->where('id', 1)->update(['status' => 'rejected']);
        $this->assertSame(['rejected', []], $this->present());

        $this->sheet(3, 1, 'approved', [3 => 1], 'Night concreting');
        $this->assertSame(['approved', ['Ganesh Patil']], $this->present());

        DB::table('labour_attendances')->update(['is_active' => 0]);
        $this->assertSame(['none', []], $this->present());
        $this->getJson(route('work-done.available-labour', ['project_id' => 2, 'work_date' => self::DAY]))->assertForbidden();
    }

    public function test_names_are_saved_and_one_labourer_can_do_two_works(): void
    {
        $this->send([['labour_ids' => '1,2'] + $this->work([]), $this->work([1], 2)])->assertOk()->assertJson(['redirect' => route('work-done.create')]);

        $items = WorkDoneItem::query()->orderBy('id')->get();
        $this->assertSame([[1, 2], [1]], $items->map(fn ($item) => $item->labours->pluck('labour_id')->all())->all());
        $this->assertSame('Mason (1): Ravi Kumar', $items[1]->labour_by_trade[0]);
        $this->assertSame(['Brick masonry', 'Plastering'], $this->getJson($this->listUrl())->json('data.0.saved_work'));

        $dpr = (new Dpr)->setRelation('workDoneItems', $items);
        $this->assertSame([1 => ['Brick masonry', 'Plastering'], 2 => ['Brick masonry']], $dpr->workByLabour()->all());
    }

    public function test_labour_who_are_not_present_are_refused_and_nothing_is_saved(): void
    {
        $this->send([$this->work([1]), $this->work([2, 3, 4])])->assertStatus(422)->assertJsonValidationErrors([
            'works.1.labour_ids' => 'Not marked present at this site on 30 Dec 2026: Anil Reddy, Ganesh Patil.',
        ]);
        $this->assertSame(0, WorkDoneItem::query()->count());
    }

    public function test_work_can_be_saved_before_attendance_and_labour_added_later(): void
    {
        DB::table('labour_attendances')->update(['status' => 'rejected']);
        $this->send([$this->work([])])->assertOk();

        DB::table('labour_attendances')->update(['status' => 'submitted']);
        $this->change([$this->work([2])])->assertOk();
        $this->assertSame([2], WorkDoneItem::query()->firstOrFail()->labours->pluck('labour_id')->all());

        $this->change([$this->work([])])->assertOk();
        $this->assertSame(0, DB::table('work_done_item_labours')->count(), 'Everyone was unticked.');
    }

    public function test_testing_and_handover_work_is_saved_with_its_own_unit(): void
    {
        DB::table('work_done_bible_operations')->insert([
            ['id' => 3, 'micro_operation' => 'Plumbing flushing', 'record_type' => 'TEST', 'uom' => 'Nos'],
            ['id' => 4, 'micro_operation' => 'Site office/store dismantling', 'record_type' => 'CONTROL', 'uom' => 'Milestone'],
        ]);

        $this->send([$this->work([], 3), ['unit' => 'Milestone'] + $this->work([], 4)])->assertOk();
        $this->assertSame([['Plumbing flushing', 'Nos'], ['Site office/store dismantling', 'Milestone']],
            WorkDoneItem::query()->orderBy('id')->get()->map(fn ($item) => [$item->activity_name, $item->unit])->all());

        DB::table('work_done_bible_project_applicabilities')->insert(['project_id' => 1, 'operation_id' => 3, 'applicability' => 'Not Applicable', 'is_enabled' => 0]);
        $this->send([$this->work([], 3)])->assertStatus(422)->assertJsonValidationErrors('works.0.bible_operation_id');
    }

    public function test_an_older_entry_keeps_its_counts_until_names_replace_them(): void
    {
        $this->send([$this->work([])])->assertOk();
        DB::table('work_done_item_labours')->insert(['work_done_item_id' => 1, 'labour_group_id' => 1, 'quantity' => 4]);

        $this->change([$this->work([])])->assertOk();
        $this->assertSame(['Masons (4)'], WorkDoneItem::query()->firstOrFail()->labour_by_trade);

        $this->change([$this->work([1])])->assertOk();
        $this->assertSame(['Mason (1): Ravi Kumar'], WorkDoneItem::query()->firstOrFail()->labour_by_trade);
    }

    private function sheet(int $id, int $project, string $status, array $labour, ?string $session = null): void
    {
        DB::table('labour_attendances')->insert(['id' => $id, 'project_id' => $project, 'attendance_date' => self::DAY, 'status' => $status, 'attendance_type' => $session ? 'additional_work' : 'regular', 'work_session_name' => $session]);
        foreach ($labour as $labourId => $statusId) {
            DB::table('labour_attendance_details')->insert(['labour_attendance_id' => $id, 'labour_id' => $labourId, 'attendance_status_id' => $statusId, 'designation_role_id' => 1]);
        }
    }

    private function listUrl(): string
    {
        return route('work-done.available-labour', ['project_id' => 1, 'work_date' => self::DAY]);
    }

    /** @return array{string, list<string>} */
    private function present(): array
    {
        $answer = $this->getJson($this->listUrl())->assertOk();

        return [$answer->json('attendance'), $answer->json('data.*.name')];
    }

    private function work(array $labourIds, int $operation = 1): array
    {
        return ['bible_operation_id' => $operation, 'quantity_completed' => 10, 'execution_status' => 'In Progress', 'labour_ids' => $labourIds];
    }

    private function send(array $works): TestResponse
    {
        return $this->postJson(route('work-done.store'), ['project_id' => 1, 'work_date' => self::DAY, 'works' => $works]);
    }

    private function change(array $works): TestResponse
    {
        $works[0]['id'] = 1;

        return $this->putJson(route('work-done.update', 1), ['project_id' => 1, 'work_date' => self::DAY, 'works' => $works]);
    }
}
