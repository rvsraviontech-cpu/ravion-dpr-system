<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * These three are times that people type, already in Indian time, but they
 * were TIMESTAMP columns, which move with the connection's time zone. As
 * DATETIME they stay exactly as entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->changeTo('DATETIME');
    }

    public function down(): void
    {
        $this->changeTo('TIMESTAMP');
    }

    private function changeTo(string $type): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // Convert in the zone the values were saved in (the database's own,
        // before config/database.php set one), so that none of them move.
        DB::statement('SET time_zone = @@global.time_zone');

        try {
            DB::statement("ALTER TABLE site_photos MODIFY captured_at {$type} NULL");
            DB::statement("ALTER TABLE client_project_grants MODIFY starts_at {$type} NULL, MODIFY expires_at {$type} NULL");
        } finally {
            DB::statement('SET time_zone = ?', [config('database.connections.'.DB::getDefaultConnection().'.timezone') ?? 'SYSTEM']);
        }
    }
};
