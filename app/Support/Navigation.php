<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Reads config/navigation.php for the sidebar, the topbar and page titles.
 */
class Navigation
{
    /**
     * Sections with only the pages this user can open.
     */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return collect(config('navigation'))
            ->map(function (array $section) use ($user): array {
                $section['items'] = array_values(array_filter(
                    $section['items'],
                    fn (array $item): bool => ! empty($item['route'])
                        && Route::has($item['route'])
                        && $user->hasPermission((string) ($item['permission'] ?? ''))
                ));

                return $section;
            })
            ->filter(fn (array $section): bool => $section['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * The menu entry for the current page: section title, item title and route.
     * The most specific entry wins, so a nested module does not light up its parent.
     */
    public static function current(): ?array
    {
        $best = null;

        foreach (config('navigation') as $section) {
            foreach ($section['items'] as $item) {
                $route = $item['route'] ?? null;

                if (! $route) {
                    continue;
                }

                $matches = request()->routeIs($route)
                    || (str_ends_with($route, '.index')
                        && request()->routeIs(substr($route, 0, -5) . '*'));

                // A page with its own entry is that entry, even when a module's list has a longer name.
                $exact = request()->routeIs($route);

                if ($matches && (! $best || ($exact && ! request()->routeIs($best['route'])) || (! request()->routeIs($best['route']) && strlen($route) > strlen($best['route'])))) {
                    $best = [
                        'section' => $section['title'],
                        'title' => $item['title'],
                        'route' => $route,
                    ];
                }
            }
        }

        return $best;
    }
}
