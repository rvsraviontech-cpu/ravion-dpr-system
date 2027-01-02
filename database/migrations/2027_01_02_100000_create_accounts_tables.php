<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts, Part 1: what the company owes (bills and expenses), the payments made against it,
 * the accounts they are paid from, and the photos and proofs. Nothing here is ever deleted.
 */
return new class extends Migration
{
    /** Permission => [what it allows, roles that get it]. */
    private const PERMISSIONS = [
        'accounts.view' => ['See bills, balances and payments.', ['Admin', 'CEO', 'Accountant']],
        'accounts.manage' => ['Check expenses, enter bills and record payments.', ['Admin', 'Accountant']],
        'accounts.approve' => ['Approve payments above the limit.', ['Admin', 'CEO']],
        'accounts.expenses' => ['Enter own expenses and see when they are paid.', ['Admin', 'PMO', 'DGM', 'Accountant', 'Engineer', 'Site Engineer', 'Site Supervisor']],
    ];

    public function up(): void
    {
        Schema::create('money_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('kind', 30)->default('Company bank account');
            $table->string('details', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('account_bills', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 30);
            $table->string('status', 20)->default('Open');

            // Who is paid. The name is kept as it was on the day.
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->restrictOnDelete();
            $table->foreignId('contractor_id')->nullable()->constrained('contractors')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('payee_name');

            // No project: Head Office, or a vendor bill for several sites.
            $table->foreignId('project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->string('category', 100)->nullable();
            $table->string('bill_number', 100)->nullable();
            $table->date('bill_date');
            $table->date('due_date');
            $table->text('description')->nullable();

            $table->decimal('amount', 15, 2);
            $table->decimal('paid_amount', 15, 2)->default(0);

            $table->string('approval', 20)->default('Not needed');
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            // The accountant noted a phone approval; the CEO confirms it later.
            $table->boolean('approved_by_call')->default(false);
            $table->timestamp('call_confirmed_at')->nullable();
            $table->string('approval_note', 500)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date'], 'account_bills_due_idx');
            $table->index(['vendor_id', 'bill_number'], 'account_bills_number_idx');
        });

        Schema::create('account_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 20)->default('Paid');
            $table->date('paid_on');
            // Empty when an earlier advance is used instead of money.
            $table->foreignId('money_account_id')->nullable()->constrained('money_accounts')->restrictOnDelete();
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('payee_name');
            $table->decimal('amount', 15, 2);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index('reference', 'account_payments_reference_idx');
            $table->index(['status', 'paid_on'], 'account_payments_paid_idx');
        });

        Schema::create('account_payment_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_payment_id')->constrained('account_payments')->restrictOnDelete();
            $table->foreignId('account_bill_id')->constrained('account_bills')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('account_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_bill_id')->nullable()->constrained('account_bills')->restrictOnDelete();
            $table->foreignId('account_payment_id')->nullable()->constrained('account_payments')->restrictOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->date('bill_date')->nullable();
            $table->foreignId('account_bill_id')->nullable()->constrained('account_bills')->restrictOnDelete();
        });

        Schema::table('material_received_charges', function (Blueprint $table): void {
            $table->foreignId('account_bill_id')->nullable()->constrained('account_bills')->restrictOnDelete();
        });

        $now = now();
        foreach ([
            ['Accountant\'s bank account', 'Company bank account'],
            ['Main bank account', 'Company bank account'],
            ['CEO personal account', 'Personal account'],
            ['Cash', 'Cash'],
        ] as [$name, $kind]) {
            DB::table('money_accounts')->insert(['name' => $name, 'kind' => $kind, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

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

        Schema::table('material_received_charges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('account_bill_id');
        });
        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('account_bill_id');
            $table->dropColumn('bill_date');
        });

        foreach (['account_files', 'account_payment_lines', 'account_payments', 'account_bills', 'money_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
