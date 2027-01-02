<?php

use App\Models\LabourRate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts, Part 2: contractor bills from attendance or from agreed work, money held back
 * until the work is approved, and the date from which each labourer's rate applies.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'contractor_jobs.view' => ['See contractors, their work and what is held back.', ['Admin', 'CEO', 'PMO', 'DGM', 'Accountant']],
        'contractor_jobs.manage' => ['Set up contractor work, rates and terms.', ['Admin', 'PMO', 'Accountant']],
        'contractor_jobs.approve' => ['Approve finished work and release held amounts.', ['Admin', 'PMO', 'DGM']],
        'project_costs.view' => ['See what each project costs.', ['Admin', 'CEO', 'Accountant']],
    ];

    public function up(): void
    {
        Schema::create('labour_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('labour_id')->constrained('labours')->cascadeOnDelete();
            $table->date('starts_on');
            // For one full day. Zero: no rate is known from this date.
            $table->decimal('day_rate', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['labour_id', 'starts_on'], 'labour_rates_start_unique');
        });

        Schema::table('contractors', function (Blueprint $table): void {
            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->decimal('hold_percent', 5, 2)->default(0);
        });

        Schema::create('contractor_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contractor_id')->constrained('contractors')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('name');
            $table->string('kind', 30);
            $table->string('status', 20)->default('Open');
            $table->decimal('hold_percent', 5, 2)->default(0);
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // A stage of a fixed contract is quantity 1 at its amount; measured work is quantity at a rate.
        Schema::create('contractor_job_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contractor_job_id')->constrained('contractor_jobs')->restrictOnDelete();
            $table->string('name');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('rate', 15, 2);
            $table->decimal('approved_quantity', 15, 3)->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('removed')->default(false);
            $table->timestamps();
        });

        Schema::table('account_bills', function (Blueprint $table): void {
            $table->foreignId('contractor_job_id')->nullable()->constrained('contractor_jobs')->restrictOnDelete();
            $table->foreignId('labour_register_id')->nullable()->constrained('weekly_labour_payment_registers')->restrictOnDelete();
            $table->decimal('hold_percent', 5, 2)->default(0);
            // Part of the amount that may not be paid yet.
            $table->decimal('held_amount', 15, 2)->default(0);
            $table->foreignId('hold_released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hold_released_at')->nullable();
        });

        Schema::create('account_bill_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_bill_id')->constrained('account_bills')->restrictOnDelete();
            $table->foreignId('contractor_job_item_id')->nullable()->constrained('contractor_job_items')->restrictOnDelete();
            $table->string('name');
            $table->decimal('quantity', 15, 3)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        // One labourer's day on one project, billed or covered by a contract. The key stops it being billed twice.
        Schema::create('contractor_labour_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contractor_id')->constrained('contractors')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('labour_id')->constrained('labours')->restrictOnDelete();
            $table->date('work_date');
            $table->foreignId('account_bill_id')->nullable()->constrained('account_bills')->restrictOnDelete();
            $table->foreignId('contractor_job_id')->nullable()->constrained('contractor_jobs')->restrictOnDelete();
            $table->decimal('days', 5, 2)->default(0);
            $table->decimal('day_rate', 12, 2)->default(0);
            $table->decimal('ot_hours', 6, 2)->default(0);
            $table->decimal('ot_amount', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('active_key', 60)->nullable()->unique('contractor_labour_days_key_unique');
            $table->timestamps();

            $table->index(['contractor_id', 'project_id', 'work_date'], 'contractor_labour_days_find_idx');
        });

        $now = now();

        // Today's rates count for every day before today too, as they did until now.
        DB::table('labours')->orderBy('id')->chunkById(500, function ($labours) use ($now): void {
            $rows = [];
            foreach ($labours as $labour) {
                $rate = LabourRate::forDay($labour->wage_basis, $labour->current_daily_rate, $labour->current_hourly_rate, $labour->current_monthly_rate, $labour->normal_shift_hours);
                if ($rate > 0) {
                    $rows[] = ['labour_id' => $labour->id, 'starts_on' => LabourRate::ALWAYS, 'day_rate' => $rate, 'created_at' => $now, 'updated_at' => $now];
                }
            }
            DB::table('labour_rates')->insert($rows);
        });

        foreach (self::PERMISSIONS as $name => [$description, $roles]) {
            DB::table('permissions')->updateOrInsert(['name' => $name], [
                'module' => 'Accounts', 'description' => $description, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('permission_role')->updateOrInsert(
                    ['permission_id' => $permissionId, 'role_id' => $roleId],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        Schema::dropIfExists('contractor_labour_days');
        Schema::dropIfExists('account_bill_lines');
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contractor_job_id');
            $table->dropConstrainedForeignId('labour_register_id');
            $table->dropConstrainedForeignId('hold_released_by');
            $table->dropColumn(['hold_percent', 'held_amount', 'hold_released_at']);
        });
        Schema::dropIfExists('contractor_job_items');
        Schema::dropIfExists('contractor_jobs');
        Schema::table('contractors', fn (Blueprint $table) => $table->dropColumn(['commission_percent', 'hold_percent']));
        Schema::dropIfExists('labour_rates');
    }
};
