<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationAccount extends Model
{
    protected $fillable = ['provider', 'name', 'credentials', 'settings', 'is_active', 'status', 'assigned_user_id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'settings' => 'array', 'is_active' => 'boolean'];
    }
}
