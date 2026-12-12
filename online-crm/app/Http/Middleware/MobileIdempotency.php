<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class MobileIdempotency
{
    public function handle(Request $request, Closure $next)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || $request->isMethod('GET') || $request->is('api/mobile/v1/device') || $request->is('api/mobile/v1/reminders/*') || $request->is('api/mobile/v1/notifications/*')) {
            return $next($request);
        }
        abort_unless(preg_match('/^[a-zA-Z0-9_-]{16,100}$/D', $key), 422, 'Invalid request key.');
        $fingerprint = hash('sha256', $request->method().'|'.$request->path().'|'.json_encode($request->all()));

        return DB::transaction(function () use ($request, $next, $key, $fingerprint) {
            DB::table('mobile_requests')->insertOrIgnore(['user_id' => $request->user()->id, 'request_key' => $key, 'fingerprint' => $fingerprint, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('mobile_requests')->where('user_id', $request->user()->id)->where('request_key', $key)->lockForUpdate()->first();
            abort_unless(hash_equals($row->fingerprint, $fingerprint), 409, 'Request key was already used for different data.');
            if ($row->response !== null) {
                return response(Crypt::decryptString($row->response), $row->status)->header('Content-Type', 'application/json')->header('Idempotency-Replayed', 'true');
            }
            $response = $next($request);
            if ($response->isSuccessful()) {
                DB::table('mobile_requests')->where('id', $row->id)->update(['response' => Crypt::encryptString($response->getContent()), 'status' => $response->getStatusCode(), 'updated_at' => now()]);
            }

            return $response;
        }, 3);
    }
}
