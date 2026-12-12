<?php

namespace App\Services;

use App\Models\MobileAccessToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MobilePushService
{
    public function send(MobileAccessToken $device, array $data, ?string $message = null): void
    {
        $project = config('mobile.firebase_project_id');
        $file = config('mobile.firebase_credentials');
        if (! $project || ! is_file($file)) {
            return;
        }
        $access = Cache::remember('mobile-firebase-oauth:'.hash('sha256', $project.'|'.$file), 3300, function () use ($file) {
            $key = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $now = time();
            $body = $b64(json_encode(['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
            if (! openssl_sign($head.'.'.$body, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Firebase credential signing failed.');
            }
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $head.'.'.$body.'.'.$b64($signature)]);
            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Firebase authentication failed. Check the private service account configuration.');
            }

            return $response->json('access_token');
        });
        $payload = ['token' => $device->push_token, 'data' => array_map(fn ($value) => (string) $value, $data), 'android' => ['priority' => 'high'], 'apns' => ['headers' => ['apns-priority' => $message ? '10' : '5'], 'payload' => ['aps' => ['content-available' => 1]]]];
        if ($message !== null) {
            $payload['notification'] = ['title' => 'Murugan CRM', 'body' => $message];
            $payload['android']['notification'] = ['channel_id' => 'crm_alerts_v1', 'sound' => 'crm_alert', 'default_vibrate_timings' => true];
            $payload['apns']['payload']['aps']['sound'] = 'default';
        }
        $response = Http::withToken($access)->timeout(15)->post('https://fcm.googleapis.com/v1/projects/'.$project.'/messages:send', ['message' => $payload]);
        if (! $response->successful()) {
            $details = $response->json('error.details', []);
            $unregistered = collect($details)->contains(fn ($row) => ($row['errorCode'] ?? '') === 'UNREGISTERED');
            if ($unregistered) {
                $device->update(['push_token' => null, 'push_token_hash' => null]);

                return;
            }
            throw new RuntimeException('Mobile push delivery failed (HTTP '.$response->status().'). Check Firebase setup.');
        }
    }
}
