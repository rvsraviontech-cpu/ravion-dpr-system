<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HR: the company's employees with their salary, their attendance, and the salaries sent to the CEO.
 * The labourers on the sites stay in the Labour Master.
 */
return new class extends Migration
{
    /** Salaries and personal details are private, so engineers and PMO do not get these. */
    private const PERMISSIONS = [
        'employees.view' => ['See employees, their personal details, attendance and salaries.', ['Admin', 'CEO', 'Accountant']],
        'employees.manage' => ['Add employees, mark their attendance and send salaries to the CEO.', ['Admin', 'Accountant']],
    ];

    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            // Empty for someone who does not use the ERP.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('employee_designation_id')->nullable()->constrained('employee_designations')->nullOnDelete();
            $table->date('joining_date');
            $table->date('exit_date')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address', 1000)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_mobile', 20)->nullable();
            $table->string('aadhaar_number', 12)->nullable();
            $table->string('pan_number', 10)->nullable();
            $table->string('account_holder')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number', 30)->nullable();
            $table->string('ifsc_code', 11)->nullable();
            $table->string('upi_id', 100)->nullable();
            $table->string('remarks', 2000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Every salary a person has had, so that an older month is still worked out with the salary of that time.
        Schema::create('employee_salaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('from_month');
            $table->decimal('amount', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'from_month']);
        });

        // What was marked by hand. It counts before the use of the ERP on that day.
        Schema::create('employee_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('date');
            $table->string('status', 20);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        // One row for each day on which a login used the ERP.
        Schema::create('user_active_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->timestamp('first_used_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unique(['user_id', 'date']);
        });

        Schema::table('account_bills', function (Blueprint $table): void {
            $table->foreignId('employee_id')->nullable()->after('user_id')->constrained('employees')->restrictOnDelete();
        });

        // How a salary was worked out when it was sent to the CEO. No days: it was entered by hand and linked later.
        Schema::create('employee_salary_slips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('month');
            $table->foreignId('account_bill_id')->unique()->constrained('account_bills')->restrictOnDelete();
            $table->decimal('monthly_salary', 12, 2);
            $table->json('days');
            $table->decimal('worked_out', 12, 2);
            $table->decimal('extra', 12, 2)->default(0);
            $table->string('extra_note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'month']);
        });

        // Until today the ERP did not keep the days someone used it. The Audit Trail knows the days on which they saved something.
        DB::table('user_active_days')->insertUsing(['user_id', 'date', 'first_used_at', 'last_used_at'], DB::table('audit_logs')
            ->join('users', 'users.id', '=', 'audit_logs.user_id')->where('audit_logs.created_at', '>=', '2026-12-01')
            ->groupBy('audit_logs.user_id', DB::raw('date(audit_logs.created_at)'))
            ->select('audit_logs.user_id', DB::raw('date(audit_logs.created_at)'), DB::raw('min(audit_logs.created_at)'), DB::raw('max(audit_logs.created_at)')));

        $settings = ['hr_day_base' => 'month', 'hr_weekly_off' => '0', 'hr_weekly_off_paid' => '1', 'hr_paid_leave' => '1.5', 'hr_leave_carried' => 'year', 'hr_use_kept_from' => today()->toDateString()];
        foreach ($settings as $name => $value) {
            DB::table('account_settings')->insert(['name' => $name, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        foreach (self::PERMISSIONS as $name => [$description, $roles]) {
            DB::table('permissions')->updateOrInsert(['name' => $name], ['module' => 'Employees', 'description' => $description, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');
            foreach (DB::table('roles')->whereIn('name', $roles)->pluck('id') as $roleId) {
                DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId], ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
        DB::table('account_settings')->where('name', 'like', 'hr\_%')->delete();
        Schema::dropIfExists('employee_salary_slips');
        Schema::table('account_bills', fn (Blueprint $table) => $table->dropConstrainedForeignId('employee_id'));
        Schema::dropIfExists('user_active_days');
        Schema::dropIfExists('employee_attendances');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('employees');
    }
};
