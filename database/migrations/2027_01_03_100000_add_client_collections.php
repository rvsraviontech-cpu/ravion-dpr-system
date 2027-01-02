<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client collections use the agreements, stages and receipts of Client Control. Added here: who marked
 * a stage complete, the account the client's money came into, and cancelling a receipt with a reason.
 */
return new class extends Migration
{
    /** Permission => [what it allows, roles that get it]. */
    private const PERMISSIONS = [
        'client_collections.view' => ['See what clients owe, have paid and are late with.', ['Admin', 'CEO', 'Accountant', 'PMO', 'DGM']],
        'client_collections.complete' => ['Mark a client’s payment stage as complete, so that its amount is due.', ['Admin', 'PMO', 'DGM']],
        'client_collections.receive' => ['Record money received from clients.', ['Admin', 'Accountant']],
    ];

    /** Client Control's own receipt form is replaced, so its permission moves over. */
    private const OLD = 'client_control.payments.receipts.record';

    public function up(): void
    {
        Schema::table('client_payment_milestones', function (Blueprint $table): void {
            $table->foreignId('certified_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('client_payment_contracts', function (Blueprint $table): void {
            // Paid out for the project before Accounts was used. Empty means nobody has entered it.
            $table->decimal('paid_out_before', 18, 2)->nullable();
        });
        Schema::table('client_payment_receipts', function (Blueprint $table): void {
            // One payment over several stages is one row for each stage; the others point to the first.
            $table->foreignId('first_receipt_id')->nullable()->constrained('client_payment_receipts')->restrictOnDelete();
            $table->foreignId('money_account_id')->nullable()->constrained('money_accounts')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 1000)->nullable();
        });
        Schema::table('account_files', function (Blueprint $table): void {
            $table->foreignId('client_payment_receipt_id')->nullable()->constrained('client_payment_receipts')->restrictOnDelete();
        });

        $now = now();
        $had = DB::table('permission_role')->whereIn('permission_id', DB::table('permissions')->where('name', self::OLD)->pluck('id'))->pluck('role_id');
        foreach (self::PERMISSIONS as $name => [$description, $roles]) {
            DB::table('permissions')->updateOrInsert(['name' => $name], [
                'module' => 'Accounts', 'description' => $description, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');
            $roleIds = DB::table('roles')->whereIn('name', $roles)->pluck('id')->merge($name === 'client_collections.complete' ? [] : $had)->unique();

            foreach ($roleIds as $roleId) {
                DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId], ['created_at' => $now, 'updated_at' => $now]);
            }
        }
        DB::table('permissions')->where('name', self::OLD)->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', self::OLD)->update(['is_active' => true]);
        $ids = DB::table('permissions')->whereIn('name', array_keys(self::PERMISSIONS))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        Schema::table('account_files', fn (Blueprint $table) => $table->dropConstrainedForeignId('client_payment_receipt_id'));
        Schema::table('client_payment_receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('first_receipt_id');
            $table->dropConstrainedForeignId('money_account_id');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
        Schema::table('client_payment_contracts', fn (Blueprint $table) => $table->dropColumn('paid_out_before'));
        Schema::table('client_payment_milestones', fn (Blueprint $table) => $table->dropConstrainedForeignId('certified_by'));
    }
};
