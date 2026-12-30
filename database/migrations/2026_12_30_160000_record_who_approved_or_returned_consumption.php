<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Material Consumed can be sent back for correction, and shows who approved it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_consumeds', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('status');
            $table->foreignId('approved_by')->nullable()->after('submitted_at')
                ->constrained('users', 'id', 'mc_approved_by_fk')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('return_reason', 1000)->nullable()->after('approved_at');
            $table->foreignId('returned_by')->nullable()->after('return_reason')
                ->constrained('users', 'id', 'mc_returned_by_fk')->nullOnDelete();
            $table->timestamp('returned_at')->nullable()->after('returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('material_consumeds', function (Blueprint $table) {
            $table->dropForeign('mc_approved_by_fk');
            $table->dropForeign('mc_returned_by_fk');
            $table->dropColumn(['submitted_at', 'approved_by', 'approved_at', 'return_reason', 'returned_by', 'returned_at']);
        });
    }
};
