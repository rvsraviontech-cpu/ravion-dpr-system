<?php
namespace App\Services\ClientControl\Push;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class FirebaseAccessToken
{
    private const ENDPOINT = 'https://oauth2.googleapis.com/token';

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public function get(): string
    {
        $path = config('my_ravion_push.credentials');
        if (!is_string($path) || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Firebase credentials unavailable.');
        }
        $credentials = json_decode(file_get_contents($path), true);
        if (!is_array($credentials) || ($credentials['type'] ?? null) !== 'service_account'
            || ($credentials['project_id'] ?? null) !== config('my_ravion_push.project_id')
            || empty($credentials['client_email']) || empty($credentials['private_key'])) {
            throw new RuntimeException('Invalid Firebase credential configuration.');
        }
        $cacheKey = 'my-ravion:fcm:oauth:'.hash('sha256', $credentials['client_email'].'|'.($credentials['private_key_id'] ?? ''));
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') return $cached;
        $now = time();
        $jwt = $this->encode(json_encode(['alg'=>'RS256','typ'=>'JWT'], JSON_THROW_ON_ERROR)).'.'.$this->encode(json_encode([
            'iss'=>$credentials['client_email'], 'scope'=>'https://www.googleapis.com/auth/firebase.messaging',
            'aud'=>self::ENDPOINT, 'iat'=>$now, 'exp'=>$now+3600,
        ], JSON_THROW_ON_ERROR));
        if (!openssl_sign($jwt, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Firebase credential signing failed.');
        }
        try {
            $response = Http::asForm()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false])->post(self::ENDPOINT, [
                'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion'=>$jwt.'.'.$this->encode($signature),
            ]);
        } catch (\Exception) {
            throw new RuntimeException('Firebase OAuth connection failed.');
        }
        $token = $response->json('access_token');
        $expires = (int) $response->json('expires_in');
        if (!$response->successful() || !is_string($token) || $token === '' || $expires <= 60) {
            throw new RuntimeException('Firebase OAuth failed (HTTP '.$response->status().').');
        }
        Cache::put($cacheKey, $token, min(3300, $expires-60));
        return $token;
    }
}
