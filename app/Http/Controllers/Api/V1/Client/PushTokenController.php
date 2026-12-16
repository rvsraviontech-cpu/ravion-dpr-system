<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

final class PushTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:4096', 'regex:/^[!-~]+$/D'],
            'platform' => ['required', 'in:android,ios'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $session = $this->lockedSession($request);
            if (!str_starts_with($session->name, $data['platform'].' | ')) {
                throw ValidationException::withMessages(['platform' => 'Platform does not match the session.']);
            }
            $hash = hash('sha256', $data['token']);
            // A physical installation may sign in again or switch accounts.
            // Transfer the token to the current session; never return its value.
            DB::table('client_mobile_push_tokens')->where('token_hash', $hash)
                ->where('personal_access_token_id', '!=', $session->id)->delete();
            DB::table('client_mobile_push_tokens')->updateOrInsert(
                ['personal_access_token_id' => $session->id],
                ['token_hash' => $hash, 'encrypted_token' => Crypt::encryptString($data['token']),
                 'platform' => $data['platform'], 'created_at' => now(), 'updated_at' => now()]
            );
        }, 3);
        return $this->success('Push registration saved.');
    }

    public function destroy(Request $request): JsonResponse
    {
        DB::transaction(function () use ($request) {
            $session = $this->lockedSession($request);
            DB::table('client_mobile_push_tokens')->where('personal_access_token_id', $session->id)->delete();
        }, 3);
        return $this->success('Push registration removed.');
    }

    private function lockedSession(Request $request): PersonalAccessToken
    {
        $authenticated = $request->user('client_mobile');
        $client = ClientUser::whereKey($authenticated->id)->lockForUpdate()->firstOrFail();
        abort_unless($client->status === 'Active' && $client->deactivated_at === null && !$client->must_change_password, 403);
        $session = $client->tokens()->whereKey($authenticated->currentAccessToken()->id)->lockForUpdate()->first();
        $ability = 'credentials:'.hash_hmac('sha256', $client->getAuthPassword(), (string) config('app.key'));
        $expiration = config('sanctum.expiration');
        abort_unless($session && $session->expires_at && $session->expires_at->isFuture()
            && (!$expiration || $session->created_at->gt(now()->subMinutes((int) $expiration)))
            && in_array('client-mobile', $session->abilities ?? [], true)
            && in_array($ability, $session->abilities ?? [], true), 401);
        return $session;
    }

    private function success(string $message): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => []])
            ->header('Cache-Control', 'private, no-store');
    }
}
