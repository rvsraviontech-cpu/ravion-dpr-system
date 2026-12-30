<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * Also shown to someone who is already logged in, so that a shared phone
     * can change from one user to another.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $previousUser = $request->user();

        $request->authenticate();

        $user = Auth::user();

        if ($previousUser && $previousUser->isNot($user)) {
            // Nothing of the previous user stays on a shared phone,
            // including their "Remember me" cookie.
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            Auth::login($user, $request->boolean('remember'));
        }

        $request->session()->regenerate();

        /*
         * Record successful login information.
         */
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        /*
         * Users whose password was reset by an administrator
         * must change it before continuing to the ERP.
         *
         * We will connect this route in the next step.
         */
        if ($user->must_change_password) {
            return redirect()
                ->route('password.change-required');
        }

        /*
         * Role-specific dashboards.
         */
        return match ($user->role?->name) {
            'Admin' => redirect('/admin-dashboard'),

            'Engineer',
            'Site Engineer',
            'Site Supervisor' => redirect('/engineer-dashboard'),

            'PMO',
            'DGM' => redirect('/pmo-dashboard'),

            'CEO' => redirect('/ceo-dashboard'),

            default => redirect('/dashboard'),
        };
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}