<?php

namespace Tests\Feature;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\LabourAttendanceDetail;
use App\Models\LabourReport;
use App\Models\MachineryDailyUsage;
use App\Models\MaterialConsumed;
use App\Models\MaterialDispatch;
use App\Models\MaterialDispatchReceipt;
use App\Models\MaterialReceived;
use App\Models\MaterialRequirement;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\TomorrowPlan;
use App\Models\User;
use App\Support\ProjectAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Site engineers work only with their assigned projects.
 * Builds the few tables it needs, because the migrations do not run on SQLite.
 */
class EngineerProjectLimitTest extends TestCase
{
    private const MODELS = [
        MaterialReceived::class,
        MaterialConsumed::class,
        MaterialRequirement::class,
        TomorrowPlan::class,
        LabourReport::class,
        MachineryDailyUsage::class,
        PurchaseOrder::class,
        MaterialDispatch::class,
        MaterialDispatchReceipt::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('project_name');
            $table->string('status')->default('Active');
            $table->timestamps();
        });
        Schema::create('project_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        DB::table('projects')->insert([
            ['id' => 1, 'project_name' => 'Own', 'status' => 'Active'],
            ['id' => 2, 'project_name' => 'Other', 'status' => 'Active'],
        ]);
        DB::table('project_user')->insert(['project_id' => 1, 'user_id' => 7]);

        foreach (self::MODELS as $model) {
            Schema::create((new $model)->getTable(), function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id')->nullable();
                $table->timestamps();
            });
            DB::table((new $model)->getTable())->insert([['project_id' => 1], ['project_id' => 2]]);
        }
    }

    private function signInAs(string $role): void
    {
        $user = new User(['name' => $role, 'account_status' => 'Active']);
        $user->id = 7;
        $user->setRelation('role', new Role(['name' => $role]));

        $this->actingAs($user);
    }

    public function test_engineers_find_only_records_of_their_projects(): void
    {
        $this->signInAs('Engineer');

        foreach (self::MODELS as $model) {
            $this->assertSame([1], $model::query()->pluck('project_id')->all(), $model);
            $this->assertNull($model::find(2), $model);
            $this->assertSame(2, $model::acrossProjects()->count(), $model);
        }

        $this->assertSame(['Own'], Project::selectable()->pluck('project_name')->all());
    }

    public function test_other_roles_still_find_everything(): void
    {
        foreach (['Admin', 'PMO', 'Accountant', 'Store'] as $role) {
            $this->signInAs($role);

            foreach (self::MODELS as $model) {
                $this->assertSame(2, $model::query()->count(), $role.' '.$model);
            }

            $this->assertSame(2, Project::selectable()->count());
        }
    }

    public function test_engineers_cannot_save_a_record_to_another_project(): void
    {
        $this->signInAs('Engineer');

        foreach (self::MODELS as $model) {
            $this->assertTrue((new $model)->forceFill(['project_id' => 1])->save(), $model);

            try {
                (new $model)->forceFill(['project_id' => 2])->save();
                $this->fail($model.' was saved to another project.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_the_admin_dashboard_and_test_page_are_closed_to_engineers(): void
    {
        $this->signInAs('Engineer');
        $this->withoutMiddleware(PermissionMiddleware::class);

        $this->get('/admin-dashboard')->assertForbidden();
        $this->get('/product-search-test')->assertForbidden();
    }

    public function test_only_engineers_are_kept_from_labour_rates(): void
    {
        $this->signInAs('Engineer');
        $this->assertFalse(ProjectAccess::canSeeLabourRates());

        $this->signInAs('Admin');
        $this->assertTrue(ProjectAccess::canSeeLabourRates());
    }

    public function test_a_saved_ot_amount_is_kept_only_while_the_hours_stay_the_same(): void
    {
        $stored = (new LabourAttendanceDetail)->forceFill(['ot_hours' => 3, 'ot_amount' => 350]);

        $this->assertSame(350.0, ProjectAccess::keptOtAmount($stored, '3.00'));
        $this->assertNull(ProjectAccess::keptOtAmount($stored, '4'));
        $this->assertNull(ProjectAccess::keptOtAmount(null, '3'));
    }
}
