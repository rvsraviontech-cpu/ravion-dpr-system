<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Products, sizes, grades, brands and specifications that engineers add from site.
 * They can be used straight away; Admin and PMO correct and approve them here.
 */
return new class extends Migration
{
    private const PERMISSION = 'material_types.approve';

    public function up(): void
    {
        Schema::create('product_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_type_id')->constrained('material_types')->cascadeOnDelete();
            // product, variant, grade, brand or specification
            $table->string('entry_type', 20);
            // Id in the table of that type; for a brand, the material_product_brand row.
            $table->unsignedBigInteger('entry_id');
            $table->string('entry_name', 255);
            // False when the product was already in the master, only without a category.
            $table->boolean('is_new')->default(true);
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('status', 20)->default('Pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('outcome', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'entry_type'], 'product_reviews_status_idx');
            $table->index(['entry_type', 'entry_id'], 'product_reviews_entry_idx');
        });

        DB::table('permissions')->updateOrInsert(
            ['name' => self::PERMISSION],
            [
                'module' => 'Material Masters',
                'description' => 'Approve products, sizes, grades and brands added by engineers.',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        foreach (DB::table('roles')->whereIn('name', ['Admin', 'PMO'])->pluck('id') as $roleId) {
            DB::table('permission_role')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $roleId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        DB::table('permission_role')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();

        Schema::dropIfExists('product_reviews');
    }
};
