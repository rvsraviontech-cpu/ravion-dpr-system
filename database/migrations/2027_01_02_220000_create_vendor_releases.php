<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The CEO releases money for vendors, all of a bill or a part. account_bills.approved_amount holds
 * how much of a vendor's bill is released so far; these tables keep each release.
 */
return new class extends Migration
{
    private const ACCOUNTANT = [
        'vendors.view', 'material_received.view', 'material_received.accountant_verify',
        'weekly_labour_payments.view', 'weekly_labour_payments.mark_paid', 'weekly_labour_payments.export',
    ];

    public function up(): void
    {
        Schema::create('vendor_releases', function (Blueprint $table): void {
            $table->id();
            // Below zero when unpaid money is taken back.
            $table->decimal('amount', 15, 2);
            $table->boolean('by_call')->default(false);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('vendor_release_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_release_id')->constrained('vendor_releases')->restrictOnDelete();
            $table->foreignId('account_bill_id')->constrained('account_bills')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->timestamp('urgent_at')->nullable();
            $table->foreignId('urgent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('urgent_reason', 500)->nullable();
        });
        Schema::create('account_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('value', 255)->nullable();
            $table->timestamps();
        });
        // 2 is Tuesday.
        DB::table('account_settings')->insert(['name' => 'vendor_payment_day', 'value' => '2', 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('vendors', function (Blueprint $table): void {
            $table->boolean('no_gst')->default(false);
            $table->string('account_holder')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number', 30)->nullable();
            $table->string('ifsc_code', 11)->nullable();
            $table->string('upi_id', 100)->nullable();
        });

        // The accountant works with everything in Accounts. Only ticks are added, and none of them is the CEO's approval.
        $roles = DB::table('roles')->where('name', 'Accountant')->pluck('id');
        foreach (DB::table('permissions')->whereIn('name', self::ACCOUNTANT)->pluck('id') as $permissionId) {
            foreach ($roles as $roleId) {
                DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId], ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn(['no_gst', 'account_holder', 'bank_name', 'account_number', 'ifsc_code', 'upi_id']));
        Schema::dropIfExists('account_settings');
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('urgent_by');
            $table->dropColumn(['urgent_at', 'urgent_reason']);
        });
        Schema::dropIfExists('vendor_release_lines');
        Schema::dropIfExists('vendor_releases');
    }
};
