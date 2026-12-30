<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * These pages once opened for any signed-in user because their routes had no permission.
 */
class RoutePermissionTest extends TestCase
{
    private const PROTECTED_PREFIXES = [
        'purchase-orders',
        'material-dispatches',
        'incoming-materials',
        'dispatch-receipts',
        'material-received',
        'machinery-equipment',
        'machinery-equipment-allocations',
        'labour-groups',
        'material-grades',
        'material-specifications',
        'material-catalog-mapping',
        'material-requirements',
        'product-reviews',
    ];

    public function test_every_route_in_the_protected_areas_requires_a_permission(): void
    {
        $seen = [];
        $open = [];

        foreach (Route::getRoutes() as $route) {
            $area = explode('/', $route->uri())[0];

            if (! in_array($area, self::PROTECTED_PREFIXES, true)) {
                continue;
            }

            $seen[$area] = true;

            $guarded = collect($route->gatherMiddleware())
                ->contains(fn ($name): bool => is_string($name) && str_starts_with($name, 'permission:'));

            if (! $guarded) {
                $open[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        $this->assertSame([], $open);
        $this->assertCount(count(self::PROTECTED_PREFIXES), $seen);
    }
}
