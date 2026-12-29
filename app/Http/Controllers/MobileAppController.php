<?php

namespace App\Http\Controllers;

use App\Support\RoleHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Support endpoints for the installed phone app (PWA).
 */
class MobileAppController extends Controller
{
    /**
     * Entry forms whose typed values may be restored from the phone.
     */
    private const DRAFT_PATHS = '#^/(labour-attendances|work-done|material-received|material-consumed|material-requirements|site-issues|site-photos|tomorrow-plans|machinery-daily-usages|dprs)/(create|\d+/edit)$#D';

    /**
     * Home-screen icon entry point: the user's own dashboard, or login.
     */
    public function launch(Request $request): RedirectResponse
    {
        return $request->user()
            ? redirect()->route(RoleHome::routeName($request->user()))
            : redirect()->route('login');
    }

    /**
     * Lets an open form confirm, just before saving, that the server is
     * reachable, the login is still valid and its CSRF token is current.
     */
    public function session(Request $request): JsonResponse
    {
        return response()
            ->json([
                'user_id' => $request->user()?->id,
                'token' => csrf_token(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Reopen an entry form with the values that were kept on the phone.
     *
     * The values are flashed as old input, exactly as after a validation
     * error. Nothing is saved here; the form's own rules apply on submit.
     */
    public function restoreDraft(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:255', 'regex:'.self::DRAFT_PATHS],
            'query' => ['nullable', 'string', 'max:1000'],
            'fields' => ['required', 'string', 'max:1000000', 'json'],
        ]);

        // A list of [name, value] pairs, so PHP's max_input_vars does not
        // cut a long attendance sheet short.
        $pairs = collect(json_decode($validated['fields'], true))
            ->filter(fn ($pair): bool => is_array($pair)
                && is_string($pair[0] ?? null)
                && is_string($pair[1] ?? null)
                && ! str_starts_with($pair[0], '_'));

        $input = [];

        foreach ($pairs as [$name, $value]) {
            $this->assign($input, $name, $value);
        }

        $query = ltrim((string) ($validated['query'] ?? ''), '?');

        return redirect(
            url($validated['path']).($query !== '' ? '?'.$query : '')
        )->withInput($input);
    }

    /**
     * Put "details[3][labour_id]" style names into a nested array.
     */
    private function assign(array &$input, string $name, string $value): void
    {
        $keys = preg_split('/\]\[|\[|\]/', $name, 12);

        if (str_ends_with($name, ']')) {
            array_pop($keys);
        }

        $target = &$input;

        foreach ($keys as $key) {
            $target ??= [];

            if (! is_array($target)) {
                return;
            }

            if ($key === '') {
                $target[] = null;
                $key = array_key_last($target);
            }

            $target = &$target[$key];
        }

        $target = $value;
    }
}
