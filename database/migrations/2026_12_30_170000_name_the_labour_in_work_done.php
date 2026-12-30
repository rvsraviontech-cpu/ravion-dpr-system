<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per labourer who did the work. Older rows keep only a count, without a labourer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_done_item_labours', function (Blueprint $table): void {
            $table->foreignId('labour_id')->nullable()->after('work_done_item_id')
                ->constrained('labours', 'id', 'wdil_labour_fk')->restrictOnDelete();
            $table->unique(['work_done_item_id', 'labour_id'], 'wdil_item_labour_unique');
        });
    }

    public function down(): void
    {
        Schema::table('work_done_item_labours', function (Blueprint $table): void {
            // The foreign key on work_done_item_id has other indexes to use.
            $table->dropForeign('wdil_labour_fk');
            $table->dropUnique('wdil_item_labour_unique');
            $table->dropColumn('labour_id');
        });
    }
};
