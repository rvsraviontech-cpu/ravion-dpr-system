<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every expense needs the CEO's approval, whatever the amount. Small amounts for materials and for the
 * charges on a delivery do not. The CEO also writes instructions on a month's expenses, which Accounts marks as noted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_instructions', function (Blueprint $table): void {
            $table->id();
            // First day of the month it is about.
            $table->date('month');
            // Kind of expense, or empty for the whole month.
            $table->string('topic', 100)->nullable();
            $table->string('text', 1000);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('noted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('noted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->index('month');
        });

        DB::table('account_bills')->where('kind', 'Engineer expense')->where('category', 'Small materials')->update(['category' => 'Materials']);

        // Small expenses that are not paid yet now wait for the CEO too. What is paid stays as it is.
        $this->small()->where('approval', 'Not needed')->update(['approval' => 'Waiting']);
        $this->describe('Approve expenses, contractor bills and vendor payments, and write instructions.');
    }

    public function down(): void
    {
        $this->small()->where('approval', 'Waiting')->where('amount', '<=', 2000)->whereNull('approved_amount')->update(['approval' => 'Not needed']);
        $this->describe('Approve payments above the limit.');
        Schema::dropIfExists('expense_instructions');
    }

    private function small(): Builder
    {
        return DB::table('account_bills')->where('status', '!=', 'Cancelled')->whereColumn('paid_amount', '<', 'amount')
            ->where('kind', '!=', 'Vendor bill')
            ->whereNot(fn (Builder $materials) => $materials->where('kind', 'Engineer expense')->whereNotNull('category')->where('category', 'Materials'))
            ->whereNotExists(fn (Builder $charge) => $charge->from('material_received_charges')->whereColumn('material_received_charges.account_bill_id', 'account_bills.id'));
    }

    private function describe(string $text): void
    {
        DB::table('permissions')->where('name', 'accounts.approve')->update(['description' => $text]);
    }
};
