<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

/**
 * Phone app (PWA) endpoints and files. None of these need the database.
 */
class MobileAppTest extends TestCase
{
    private function engineer(): User
    {
        $user = new User(['name' => 'Engineer', 'account_status' => 'Active']);
        $user->id = 7;
        $user->setRelation('role', new Role(['name' => 'Engineer']));

        return $user;
    }

    public function test_app_icon_opens_login_for_guests(): void
    {
        $this->get('/app')->assertRedirect(route('login'));
    }

    public function test_app_icon_opens_the_engineer_dashboard(): void
    {
        $this->actingAs($this->engineer())
            ->get('/app')
            ->assertRedirect(route('engineer-dashboard'));
    }

    public function test_session_check_reports_the_user_and_is_never_cached(): void
    {
        $this->getJson('/app/session')->assertOk()->assertJson(['user_id' => null]);

        $response = $this->actingAs($this->engineer())->getJson('/app/session');

        $response->assertOk()->assertJson(['user_id' => 7]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_kept_entries_are_put_back_as_form_input(): void
    {
        $this->actingAs($this->engineer())
            ->post('/app/restore-draft', [
                'path' => '/labour-attendances/create',
                'fields' => json_encode([
                    ['project_id', '3'],
                    ['details[4][labour_id]', '12'],
                    ['details[4][remarks]', 'Left early'],
                    ['tags[]', 'a'],
                    ['tags[]', 'b'],
                    ['_method', 'DELETE'],
                ]),
            ])
            ->assertRedirect('/labour-attendances/create')
            ->assertSessionHas('_old_input', [
                'project_id' => '3',
                'details' => [4 => ['labour_id' => '12', 'remarks' => 'Left early']],
                'tags' => ['a', 'b'],
            ]);
    }

    public function test_kept_entries_only_reopen_entry_forms(): void
    {
        foreach (['https://example.com/dprs/create', '//example.com/dprs/create', '/users/create'] as $path) {
            $this->actingAs($this->engineer())
                ->from('/app')
                ->post('/app/restore-draft', ['path' => $path, 'fields' => '[]'])
                ->assertSessionHasErrors('path');
        }
    }

    public function test_restoring_needs_a_login(): void
    {
        $this->post('/app/restore-draft', ['path' => '/dprs/create', 'fields' => '[]'])
            ->assertRedirect(route('login'));
    }

    public function test_manifest_icons_exist_at_their_stated_size(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
    }
}
