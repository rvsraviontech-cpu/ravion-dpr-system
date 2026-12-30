<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Builds only the tables a test needs, because the migrations do not run on SQLite. */
trait CreatesSimpleTables
{
    /** @param array<string, array{list<string>, list<string>}> $tables name => [text columns, number columns] */
    private function createSimpleTables(array $tables): void
    {
        foreach ($tables as $name => [$texts, $numbers]) {
            Schema::create($name, function (Blueprint $table) use ($texts, $numbers): void {
                $table->id();
                foreach ($texts as $column) {
                    $table->text($column)->nullable();
                }
                foreach ($numbers as $column) {
                    $table->integer($column)->nullable();
                }
                if ($table->getTable() !== 'permission_role') {
                    $table->boolean('is_active')->default(true);
                }
                $table->timestamps();
            });
        }
    }
}
