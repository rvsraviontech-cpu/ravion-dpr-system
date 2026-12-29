<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The original rule allowed one sheet per project, date and shift, so an
 * Additional Work sheet could not be saved beside the Regular one. Sheets are
 * now unique per project, date, shift, attendance type and work session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('labour_attendances', function (Blueprint $table) {
            // MySQL treats NULLs as different in a unique index, and Regular
            // sheets have no work session, so the index uses this instead.
            $table->string('work_session_key', 150)
                ->virtualAs("coalesce(work_session_name, '')");
        });

        // The new index goes in before the old one is dropped, so that the
        // table is never without a duplicate check.
        Schema::table('labour_attendances', function (Blueprint $table) {
            $table->unique(
                [
                    'project_id',
                    'attendance_date',
                    'shift_id',
                    'attendance_type',
                    'work_session_key',
                ],
                'labour_attendance_sheet_unique'
            );
        });

        Schema::table('labour_attendances', function (Blueprint $table) {
            $table->dropUnique('labour_attendance_project_date_shift_unique');
        });
    }

    /**
     * Fails if a Regular and an Additional Work sheet share a shift by then.
     */
    public function down(): void
    {
        Schema::table('labour_attendances', function (Blueprint $table) {
            $table->unique(
                [
                    'project_id',
                    'attendance_date',
                    'shift_id',
                ],
                'labour_attendance_project_date_shift_unique'
            );
        });

        Schema::table('labour_attendances', function (Blueprint $table) {
            $table->dropUnique('labour_attendance_sheet_unique');
        });

        Schema::table('labour_attendances', function (Blueprint $table) {
            $table->dropColumn('work_session_key');
        });
    }
};
