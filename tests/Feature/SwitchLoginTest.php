<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesSimpleTables;
use Tests\TestCase;

/** One phone, several users: nobody gets stuck in someone else's login. */
class SwitchLoginTest extends TestCase
{
    use CreatesSimpleTables;

    private User $admin;

    private User $engineer;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createSimpleTables([
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token', 'last_login_at', 'last_login_ip'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
        ]);

        $this->admin = $this->user('Admin');
        $this->engineer = $this->user('Engineer');
    }

    private function user(string $role): User
    {
        $user = new User;
        $user->forceFill([
            'name' => "The {$role}",
            'email' => strtolower($role).'@example.com',
            'password' => Hash::make('Password1'),
            'account_status' => 'Active',
            'role_id' => Role::forceCreate(['name' => $role])->id,
        ])->save();

        return $user;
    }

    private function logIn(User $user, string $password = 'Password1')
    {
        return $this->from('/login')->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_the_login_page_says_who_is_logged_in_and_offers_log_out(): void
    {
        $this->actingAs($this->admin)->get('/login')
            ->assertOk()
            ->assertSee('The Admin')
            ->assertSee(route('logout'))
            ->assertSee('name="password"', false);

        $this->post('/logout');
        $this->get('/login')->assertOk()->assertDontSee(route('logout'))->assertSee('Ravion Vertex Systems Private Limited');
    }

    public function test_an_engineer_can_log_in_over_an_admin_login(): void
    {
        $this->logIn($this->admin)->assertRedirect('/admin-dashboard');
        $this->withSession(['left_by_admin' => 'x']);

        $this->logIn($this->engineer)
            ->assertRedirect('/engineer-dashboard')
            ->assertSessionMissing('left_by_admin');

        $this->assertAuthenticatedAs($this->engineer);
    }

    public function test_a_wrong_password_keeps_the_present_login(): void
    {
        $this->logIn($this->admin);

        $this->logIn($this->engineer, 'wrong')->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_the_no_permission_page_offers_log_out(): void
    {
        $this->actingAs($this->engineer)->get('/admin-dashboard')
            ->assertForbidden()
            ->assertSee('The Engineer')
            ->assertSee(route('engineer-dashboard'))
            ->assertSee(route('logout'));

        // Their own dashboard may be the page they can't open: no button back to it.
        $this->get('/engineer-dashboard')
            ->assertForbidden()
            ->assertDontSee('Go to my dashboard')
            ->assertSee(route('logout'));
    }

    public function test_an_unknown_address_leads_to_the_login_page(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee(route('login'))->assertSee(route('mobile-app.launch'));
        $this->get('/client/no-such-page')->assertNotFound()->assertSee(route('client.projects.index'))->assertDontSee(route('login'));
    }

    public function test_an_expired_login_or_log_out_form_returns_to_the_login_page(): void
    {
        Route::post('/logout', fn () => abort(419))->middleware('web');
        $this->post('/logout')->assertRedirect(route('login'));

        Route::post('/expired', fn () => abort(419))->middleware('web');
        $this->post('/expired')->assertStatus(419)->assertSee('open for too long');
    }

    public function test_a_server_error_page_does_not_look_up_the_user(): void
    {
        Route::get('/broken', fn () => abort(500))->middleware('web');

        $this->actingAs($this->engineer)->get('/broken')
            ->assertStatus(500)
            ->assertDontSee('The Engineer')
            ->assertSee('Try again');
    }

    public function test_the_forced_password_change_page_offers_log_out(): void
    {
        $this->engineer->forceFill(['must_change_password' => 1])->save();

        $this->actingAs($this->engineer)->get(route('password.change-required'))
            ->assertOk()
            ->assertSee(route('logout'));
    }

    public function test_guest_pages_send_a_logged_in_user_to_their_own_dashboard(): void
    {
        $this->actingAs($this->engineer)->get('/forgot-password')->assertRedirect(route('mobile-app.launch'));
        $this->get('/')->assertRedirect(route('engineer-dashboard'));
    }
}
