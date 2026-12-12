<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileAccessToken extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash', 'password_stamp', 'push_token', 'push_token_hash'];

    protected function casts(): array
    {
        return ['push_token' => 'encrypted', 'expires_at' => 'datetime', 'notifications_enabled' => 'boolean'];
    }
}
