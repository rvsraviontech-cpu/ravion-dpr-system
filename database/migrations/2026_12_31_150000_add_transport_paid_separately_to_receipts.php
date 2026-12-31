<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The auto or lorry paid by us, not by the vendor: a cost of the delivery that is not on the vendor's bill. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->decimal('transport_amount', 15, 2)->nullable();
            $table->string('transport_paid_to')->nullable();
            $table->string('transport_paid_by', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->dropColumn(['transport_amount', 'transport_paid_to', 'transport_paid_by']);
        });
    }
};
