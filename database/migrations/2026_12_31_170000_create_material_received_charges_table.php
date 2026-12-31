<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auto, hamali, loading and other charges of a delivery, each by its name: on the vendor's bill, or paid separately.
 * What was saved in other_charges and in the transport columns moves here; other_charges stays as the bill's total of charges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_received_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('material_received_id')->constrained('material_receiveds', 'id', 'mrc_receipt_fk')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('paid_separately')->default(false);
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_percent', 8, 4)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->string('paid_to')->nullable();
            $table->string('paid_by', 50)->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (DB::table('material_receiveds')->where('other_charges', '!=', 0)->whereNotNull('grand_total')->get(['id', 'other_charges']) as $receipt) {
            DB::table('material_received_charges')->insert([
                'material_received_id' => $receipt->id, 'name' => 'Other charges', 'paid_separately' => false,
                'amount' => $receipt->other_charges, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        foreach (DB::table('material_receiveds')->where('transport_amount', '>', 0)->get(['id', 'transport_amount', 'transport_paid_to', 'transport_paid_by']) as $receipt) {
            DB::table('material_received_charges')->insert([
                'material_received_id' => $receipt->id, 'name' => 'Auto charges', 'paid_separately' => true,
                'amount' => $receipt->transport_amount, 'paid_to' => $receipt->transport_paid_to, 'paid_by' => $receipt->transport_paid_by,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->dropColumn(['transport_amount', 'transport_paid_to', 'transport_paid_by']);
        });
    }

    public function down(): void
    {
        Schema::table('material_receiveds', function (Blueprint $table): void {
            $table->decimal('transport_amount', 15, 2)->nullable();
            $table->string('transport_paid_to')->nullable();
            $table->string('transport_paid_by', 50)->nullable();
        });

        foreach (DB::table('material_received_charges')->where('paid_separately', true)->orderBy('id')->get()->groupBy('material_received_id') as $id => $charges) {
            DB::table('material_receiveds')->where('id', $id)->update([
                'transport_amount' => $charges->sum('amount'),
                'transport_paid_to' => $charges[0]->paid_to,
                'transport_paid_by' => $charges[0]->paid_by,
            ]);
        }

        Schema::dropIfExists('material_received_charges');
    }
};
