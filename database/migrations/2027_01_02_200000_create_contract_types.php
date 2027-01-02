<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Contract types, how each contract is measured, and extra work that needs its own approval. */
return new class extends Migration
{
    private const TYPES = [
        'Plumbing', 'Electrical', 'Masonry', 'Centring', 'Excavation', 'Flooring', 'Doors and windows', 'Unit contract', 'Labour contract',
        'Bar bending', 'Concreting', 'Plastering', 'Painting', 'Waterproofing', 'False ceiling', 'Fabrication',
    ];

    public function up(): void
    {
        $now = now();

        Schema::create('contract_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::table('contract_types')->insert(array_map(fn (string $name): array => ['name' => $name, 'created_at' => $now, 'updated_at' => $now], self::TYPES));

        Schema::table('contractor_jobs', function (Blueprint $table): void {
            $table->foreignId('contract_type_id')->nullable()->constrained('contract_types')->restrictOnDelete();
            $table->string('basis', 30)->default('Lump sum');
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('awarded_at')->nullable();
        });
        DB::table('contractor_jobs')->where('kind', 'Measured work')->update(['basis' => 'Other measure']);
        DB::table('contractor_jobs')->update(['awarded_at' => DB::raw('created_at'), 'awarded_by' => DB::raw('created_by')]);

        // Extra work sits beside the agreed lines, so the agreed amount never changes.
        Schema::table('contractor_job_items', function (Blueprint $table): void {
            $table->string('extra_status', 20)->nullable();
            $table->string('extra_reason', 500)->nullable();
            $table->foreignId('extra_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('extra_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('extra_decided_at')->nullable();
            $table->string('extra_note', 500)->nullable();
        });

        DB::table('permissions')->updateOrInsert(['name' => 'contract_extras.approve'], [
            'module' => 'Accounts', 'description' => 'Approve extra work and extra amounts on a contract.', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $permissionId = DB::table('permissions')->where('name', 'contract_extras.approve')->value('id');
        foreach (DB::table('roles')->whereIn('name', ['Admin', 'CEO'])->pluck('id') as $roleId) {
            DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId], ['created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'contract_extras.approve')->value('id');
        DB::table('permission_role')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();

        Schema::table('contractor_job_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('extra_by');
            $table->dropConstrainedForeignId('extra_decided_by');
            $table->dropColumn(['extra_status', 'extra_reason', 'extra_decided_at', 'extra_note']);
        });
        Schema::table('contractor_jobs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('contract_type_id');
            $table->dropConstrainedForeignId('awarded_by');
            $table->dropColumn(['basis', 'awarded_at']);
        });
        Schema::dropIfExists('contract_types');
    }
};
