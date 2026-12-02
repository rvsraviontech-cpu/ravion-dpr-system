<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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