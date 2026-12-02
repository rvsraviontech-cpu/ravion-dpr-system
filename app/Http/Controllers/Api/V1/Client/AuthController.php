<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

            'password' => [
                'required',
                'string',
                'max:1024',
            ],

            'device_name' => [
                'required',
                'string',
                'max:100',
            ],

            'platform' => [
                'required',
                'in:android,ios',
            ],
        ]);

        $email = mb_strtolower(
            trim($validated['email'])
        );

        return DB::transaction(function () use (
            $request,
            $validated,
            $email
        ): JsonResponse {

            $client = ClientUser::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if (
                !$client
                || $client->status !== 'Active'
                || $client->deactivated_at !== null
                || !Hash::check(
                    $validated['password'],
                    $client->password
                )
            ) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'The provided credentials are invalid or access is unavailable.',
                    'code' => 'INVALID_CREDENTIALS',
                ], 401);
            }

            $deviceName = trim(
                $validated['device_name']
            );

            $platform = $validated['platform'];

            $expiresAt = now()->addDays(30);

            $credentialAbility = 'credentials:' . hash_hmac(
                'sha256',
                $client->getAuthPassword(),
                (string) config('app.key')
            );

            $token = $client->createToken(
                $platform . ' | ' . $deviceName,
                [
                    'client-mobile',
                    $credentialAbility,
                ],
                $expiresAt
            );

            $client->forceFill([
                'last_login_at' => now(),
            ])->save();

            $this->audit(
                $request,
                $client,
                'client.mobile_login',
                [
                    'platform' => $platform,
                    'device_name' => $deviceName,
                    'token_id' => $token->accessToken->id,
                ]
            );

            return response()->json([
                'success' => true,

                'message' => $client->must_change_password
                    ? 'Password change is required.'
                    : 'Signed in successfully.',

                'data' => [
                    'token_type' => 'Bearer',

                    'access_token' =>
                        $token->plainTextToken,

                    'expires_at' =>
                        $expiresAt->toIso8601String(),

                    'must_change_password' =>
                        (bool) $client->must_change_password,

                    'client' => $this->profile($client),
                ],
            ])->header(
                'Cache-Control',
                'no-store, private'
            );
        });
    }

    public function me(Request $request): JsonResponse
    {
        $client = $request->user('client_mobile');

        return response()->json([
            'success' => true,
            'message' => 'Client profile retrieved.',
            'data' => [
                'client' => $this->profile($client),
            ],
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $client = $request->user('client_mobile');

        $token = $client->currentAccessToken();

        DB::transaction(function () use (
            $request,
            $client,
            $token
        ): void {

            $this->audit(
                $request,
                $client,
                'client.mobile_logout',
                [
                    'token_id' => $token->id,
                ]
            );

            $token->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Signed out successfully.',
        ])->header(
            'Cache-Control',
            'no-store, private'
        );
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:1024'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', 'max:72', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Password must not exceed 72 bytes.']);
        }
        return DB::transaction(function () use ($request, $data) {
            $client = $this->lockedClient($request);
            if (!Hash::check($data['current_password'], $client->password)) {
                throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
            }
            $client->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
            $count = $client->tokens()->delete();
            $this->audit($request, $client, 'client.mobile_password_changed', ['revoked_tokens' => $count]);
            return $this->success('Password changed. Please sign in again.');
        });
    }

    public function devices(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $client = $this->lockedClient($request);
            $current = $request->user('client_mobile')->currentAccessToken()->id;
            $devices = $client->tokens()->where('expires_at', '>', now())
                ->where('created_at', '>', now()->subMinutes((int) config('sanctum.expiration', 43200)))
                ->orderByDesc('created_at')->get()->filter(fn ($token) => in_array('client-mobile', $token->abilities ?? [], true))
                ->map(fn ($token) => [
                    'id' => $token->id, 'name' => $token->name,
                    'created_at' => $token->created_at->toIso8601String(),
                    'last_used_at' => $token->last_used_at?->toIso8601String(),
                    'expires_at' => $token->expires_at?->toIso8601String(),
                    'current' => $token->id === $current,
                ])->values();
            return $this->success('Device sessions retrieved.', ['devices' => $devices]);
        });
    }

    public function revokeDevice(Request $request, int $device): JsonResponse
    {
        return DB::transaction(function () use ($request, $device) {
            $client = $this->lockedClient($request);
            $token = $client->tokens()->whereKey($device)->firstOrFail();
            abort_unless(in_array('client-mobile', $token->abilities ?? [], true), 404);
            $token->delete();
            $this->audit($request, $client, 'client.mobile_device_revoked', ['token_id' => $device]);
            return $this->success('Device session revoked.');
        });
    }

    public function logoutAll(Request $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $client = $this->lockedClient($request);
            $count = $client->tokens()->delete();
            $this->audit($request, $client, 'client.mobile_logout_all', ['revoked_tokens' => $count]);
            return $this->success('Signed out from all mobile devices.');
        });
    }

    private function lockedClient(Request $request): ClientUser
    {
        $authenticated = $request->user('client_mobile');
        $client = ClientUser::whereKey($authenticated->id)->lockForUpdate()->firstOrFail();
        $token = $client->tokens()->whereKey($authenticated->currentAccessToken()->id)->first();
        abort_unless($client->status === 'Active' && $client->deactivated_at === null, 403);
        $ability = 'credentials:' . hash_hmac('sha256', $client->getAuthPassword(), (string) config('app.key'));
        abort_unless($token && $token->expires_at && $token->expires_at->isFuture()
            && in_array('client-mobile', $token->abilities ?? [], true)
            && in_array($ability, $token->abilities ?? [], true), 401);
        return $client;
    }

    private function success(string $message, array $data = []): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data])
            ->header('Cache-Control', 'no-store, private');
    }

    private function profile(ClientUser $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'email' => $client->email,
            'mobile' => $client->mobile,
            'status' => $client->status,
            'must_change_password' =>
                (bool) $client->must_change_password,
        ];
    }

    private function audit(
        Request $request,
        ClientUser $client,
        string $action,
        array $metadata = []
    ): void {
        DB::table('client_audit_events')->insert([
            'project_id' => null,
            'actor_type' => 'Client User',
            'actor_id' => $client->id,
            'action' => $action,
            'subject_type' => 'ClientUser',
            'subject_id' => $client->id,
            'metadata' => json_encode(
                $metadata,
                JSON_THROW_ON_ERROR
            ),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}