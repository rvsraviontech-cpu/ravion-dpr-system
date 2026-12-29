<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Support\PermissionCatalogue;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PermissionCatalogueTest extends TestCase
{
    public function test_every_permission_appears_exactly_once_even_when_unknown(): void
    {
        $names = ['dpr.edit', 'dpr.view', 'client_control.payments.view', 'client_control.view', 'boq.manage', 'brand_new_module.view', 'oddname'];

        $areas = PermissionCatalogue::arrange($this->permissions($names));

        $shown = collect($areas)->flatten(2)->pluck('name');
        $this->assertEqualsCanonicalizing($names, $shown->all());
        $this->assertArrayHasKey('Brand New Module', $areas['Other']);
        $this->assertArrayHasKey('Payments', $areas['Client Control']);
        $this->assertSame(['View', 'Edit'], array_column($areas['Daily Execution']['DPR Entries'], 'label'));
    }

    /** @param list<string> $names */
    private function permissions(array $names): Collection
    {
        return collect($names)->map(function (string $name, int $index): Permission {
            $permission = new Permission();
            $permission->forceFill(['id' => $index + 1, 'name' => $name]);

            return $permission;
        });
    }
}
