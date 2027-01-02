<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A "Pay by" date that someone chose stays when the bill is worked out again. A move between sites keeps where it came from. The approval limit becomes a setting. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->boolean('pay_by_chosen')->default(false)->after('due_date');
            $table->foreignId('from_project_id')->nullable()->after('project_id')->constrained('projects')->nullOnDelete();
        });
        // Until now it was fixed in the code. Admin and the CEO can change it under Accounts Masters.
        DB::table('account_settings')->insert(['name' => 'approval_limit', 'value' => '2000', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('account_settings')->where('name', 'approval_limit')->delete();
        DB::table('account_bills')->where('kind', 'Site expense')->update(['kind' => 'Other']);
        Schema::table('account_bills', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('from_project_id');
            $table->dropColumn('pay_by_chosen');
        });
    }
};
