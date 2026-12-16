<?php
namespace App\Services\ClientControl\Push;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class FirebaseMessaging
{
    public function __construct(private FirebaseAccessToken $auth) {}

    // Transport only. Callers must authorize the recipient immediately before delivery.
    public function send(string $token, bool $validateOnly = true): array
    {
        if (!$validateOnly && !config('my_ravion_push.enabled')) {
            throw new RuntimeException('Live Firebase delivery is disabled.');
        }
        $project = config('my_ravion_push.project_id');
        if (!is_string($project) || !preg_match('/^[a-z][a-z0-9-]{4,62}$/D', $project)) {
            throw new RuntimeException('Invalid Firebase project ID.');
        }
        $access = $this->auth->get();
        try {
            $response = Http::withToken($access)->asJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects'=>false])->post('https://fcm.googleapis.com/v1/projects/'.$project.'/messages:send', [
                    'validate_only'=>$validateOnly,
                    'message'=>['token'=>$token,'notification'=>['title'=>'My Ravion','body'=>'Open My Ravion to view your latest updates.']],
                ]);
        } catch (\Exception) {
            throw new RuntimeException('Firebase messaging connection failed.');
        }
        $code = null;
        foreach ((array) $response->json('error.details', []) as $detail) {
            if (is_array($detail) && ($detail['@type'] ?? '') === 'type.googleapis.com/google.firebase.fcm.v1.FcmError') {
                $code = $detail['errorCode'] ?? null;
            }
        }
        return ['success'=>$response->successful(), 'http_status'=>$response->status(), 'fcm_error'=>$code];
    }
}
