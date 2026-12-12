<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\MobileAccessToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'device_name' => ['required', 'string', 'max:100']]);
        $user = User::whereRaw('LOWER(email) = ?', [strtolower(trim($data['email']))])->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email or password is incorrect, or this account is disabled.']);
        }
        $plain = $user->createToken($data['device_name'], ['mobile'], now()->addDays(30))->plainTextToken;
        MobileAccessToken::where('user_id', $user->id)->where('expires_at', '<', now())->delete();
        MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $user->password), 'device_name' => $data['device_name'], 'expires_at' => now()->addDays(30)]);

        return response()->json(['token' => $plain, 'user' => $user->only(['id', 'name', 'email', 'role']), 'expires_in_days' => 30]);
    }

    public function me(Request $request)
    {
        return ['user' => $request->user()->only(['id', 'name', 'email', 'role']), 'can_assign' => $request->user()->hasPermission('lead.assign'), 'can_announce' => $request->user()->isAdmin(), 'push_configured' => (bool) (config('mobile.firebase_project_id') && is_file(config('mobile.firebase_credentials'))), 'can_create_lead' => $request->user()->hasPermission('lead.create'), 'sources' => config('crm.sources'), 'stages' => config('crm.stages'), 'statuses' => config('crm.statuses'), 'timezone' => config('app.timezone')];
    }

    public function device(Request $request)
    {
        $data = $request->validate(['push_token' => ['nullable', 'string', 'max:4096'], 'notifications_enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data) {
            $current = $request->attributes->get('mobile_token');
            if (! array_key_exists('push_token', $data)) {
                $current->update($data);

                return;
            }
            $hash = ! empty($data['push_token']) ? hash('sha256', $data['push_token']) : null;
            if ($hash) {
                MobileAccessToken::where('push_token_hash', $hash)->where('id', '!=', $current->id)->update(['push_token' => null, 'push_token_hash' => null]);
            }
            $current->update($data + ['push_token_hash' => $hash]);
        }, 3);

        return ['saved' => true];
    }

    public function logout(Request $request)
    {
        PersonalAccessToken::findToken($request->bearerToken())?->delete();
        $request->attributes->get('mobile_token')->delete();

        return ['logged_out' => true];
    }
}
