<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A vendor can deliver a little more than ordered. The extra is marked for PMO. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_received_items', function (Blueprint $table) {
            $table->decimal('excess_quantity', 14, 3)->default(0)->after('quantity_received');
        });
    }

    public function down(): void
    {
        Schema::table('material_received_items', function (Blueprint $table) {
            $table->dropColumn('excess_quantity');
        });
    }
};
