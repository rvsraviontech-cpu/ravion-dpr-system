<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything that was in Odoo, kept as it was and counted nowhere. A bill made from an entry here
 * points back to it, so that an entry can never be brought into Accounts twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name');
            $table->string('path');
            $table->string('sheet', 30);
            $table->unsignedInteger('rows');
            $table->unsignedInteger('added');
            $table->unsignedInteger('updated');
            $table->unsignedInteger('repeated');
            $table->unsignedInteger('sorted_before');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('odoo_entries', function (Blueprint $table): void {
            $table->id();
            // Recognises the same entry when a sheet is added again.
            $table->char('identity', 40)->unique();
            $table->string('kind', 20);
            $table->string('journal', 100)->nullable();
            $table->string('number', 150)->nullable();
            $table->string('party')->nullable();
            $table->text('reference')->nullable();
            $table->date('entry_date');
            $table->date('bill_date')->nullable();
            $table->decimal('amount', 15, 2);
            $table->decimal('tax', 15, 2)->nullable();
            $table->decimal('amount_due', 15, 2)->nullable();
            $table->string('odoo_status', 30)->nullable();
            $table->string('journal_status', 30)->nullable();
            // Every column of every sheet the entry was in, unchanged.
            $table->json('sheets');

            $table->string('state', 20)->default('To sort');
            $table->string('note', 500)->nullable();
            $table->foreignId('sorted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sorted_at')->nullable();
            // The bill that this payment paid.
            $table->foreignId('paid_entry_id')->nullable()->constrained('odoo_entries')->nullOnDelete();
            $table->foreignId('looks_like_id')->nullable()->constrained('odoo_entries')->nullOnDelete();
            $table->boolean('not_a_repeat')->default(false);
            $table->timestamps();

            $table->index(['kind', 'state', 'entry_date'], 'odoo_entries_list_idx');
            $table->index('party', 'odoo_entries_party_idx');
        });

        Schema::table('account_bills', function (Blueprint $table): void {
            $table->foreignId('odoo_entry_id')->nullable()->constrained('odoo_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('odoo_entry_id');
        });
        Schema::dropIfExists('odoo_entries');
        Schema::dropIfExists('odoo_imports');
    }
};
