<?php

namespace App\Http\Middleware;

use App\Models\MobileAccessToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthenticateMobile
{
    public function handle(Request $request, Closure $next)
    {
        $bearer = $request->bearerToken();
        $token = $bearer ? MobileAccessToken::where('token_hash', hash('sha256', $bearer))->where('expires_at', '>', now())->first() : null;
        $user = $token ? User::find($token->user_id) : null;
        if ($bearer && str_contains($bearer, '|')) {
            $sanctum = PersonalAccessToken::findToken($bearer);
            if (! $sanctum || ($sanctum->expires_at && $sanctum->expires_at->isPast())) {
                $user = null;
            }
        }
        if (! $user || ! $user->is_active || ! hash_equals($token->password_stamp, hash('sha256', $user->password))) {
            return response()->json(['message' => 'Please sign in again.'], 401);
        }
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('mobile_token', $token);
        $token->update(['last_used_at' => now()]);

        return $next($request);
    }
}
