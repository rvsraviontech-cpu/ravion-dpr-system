<?php

namespace App\Http\Middleware;

use App\Models\ClientUser;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureClientMobileAccess
{
    public function handle(
        Request $request,
        Closure $next,
        string $mode = 'standard'
    ): Response {
        $client = $request->user('client_mobile');

        if (
            !$request->bearerToken()
            || !($client instanceof ClientUser)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        }

        $token = $client->currentAccessToken();

        if (
            !($token instanceof PersonalAccessToken)
            || !in_array(
                'client-mobile',
                $token->abilities ?? [],
                true
            )
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid mobile access token.',
                'code' => 'INVALID_TOKEN',
            ], 401);
        }

        if (
            $client->status !== 'Active'
            || $client->deactivated_at !== null
        ) {
            $token->delete();

            return response()->json([
                'success' => false,
                'message' => 'Client access is unavailable.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        $credentialAbility = 'credentials:' . hash_hmac(
            'sha256',
            $client->getAuthPassword(),
            (string) config('app.key')
        );

        if (
            !in_array(
                $credentialAbility,
                $token->abilities ?? [],
                true
            )
        ) {
            $token->delete();

            return response()->json([
                'success' => false,
                'message' => 'Please sign in again.',
                'code' => 'SESSION_REVOKED',
            ], 401);
        }

        if (
            $client->must_change_password
            && $mode !== 'password-pending'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Password change is required.',
                'code' => 'PASSWORD_CHANGE_REQUIRED',
            ], 403);
        }

        return $next($request);
    }
}