<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A receipt can come from a purchase order, a requirement or a dispatch, and a
 * dispatch can leave from the head office, a warehouse or another site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_receiveds', function (Blueprint $table) {
            $table->foreignId('material_requirement_id')->nullable()->after('material_dispatch_receipt_id')
                ->constrained('material_requirements', 'id', 'mr_requirement_fk')->nullOnDelete();
            $table->string('return_reason', 1000)->nullable()->after('approved_by');
            $table->foreignId('returned_by')->nullable()->after('return_reason')
                ->constrained('users', 'id', 'mr_returned_by_fk')->nullOnDelete();
            $table->timestamp('returned_at')->nullable()->after('returned_by');
        });

        Schema::table('material_received_items', function (Blueprint $table) {
            $table->foreignId('material_requirement_item_id')->nullable()->after('purchase_order_item_allocation_id')
                ->constrained('material_requirement_items', 'id', 'mri_requirement_item_fk')->nullOnDelete();
            $table->foreignId('material_dispatch_item_id')->nullable()->after('material_requirement_item_id')
                ->constrained('material_dispatch_items', 'id', 'mri_dispatch_item_fk')->nullOnDelete();
        });

        Schema::table('material_dispatches', function (Blueprint $table) {
            $table->string('source_type', 20)->default('HEAD_OFFICE')->after('project_id');
            $table->foreignId('source_project_id')->nullable()->after('source_type')
                ->constrained('projects', 'id', 'md_source_project_fk')->restrictOnDelete();
        });

        Schema::table('material_dispatch_items', function (Blueprint $table) {
            $table->foreignId('material_variant_id')->nullable()->after('material_type_id')
                ->constrained('material_variants', 'id', 'mdi_variant_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('material_dispatch_items', function (Blueprint $table) {
            $table->dropForeign('mdi_variant_fk');
            $table->dropColumn('material_variant_id');
        });

        Schema::table('material_dispatches', function (Blueprint $table) {
            $table->dropForeign('md_source_project_fk');
            $table->dropColumn(['source_type', 'source_project_id']);
        });

        Schema::table('material_received_items', function (Blueprint $table) {
            $table->dropForeign('mri_requirement_item_fk');
            $table->dropForeign('mri_dispatch_item_fk');
            $table->dropColumn(['material_requirement_item_id', 'material_dispatch_item_id']);
        });

        Schema::table('material_receiveds', function (Blueprint $table) {
            $table->dropForeign('mr_requirement_fk');
            $table->dropForeign('mr_returned_by_fk');
            $table->dropColumn(['material_requirement_id', 'return_reason', 'returned_by', 'returned_at']);
        });
    }
};
