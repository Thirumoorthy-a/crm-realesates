<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'address', 'timezone', 'currency', 'followup_hours', 'assignment_settings', 'notification_settings'];

    protected function casts(): array
    {
        return ['assignment_settings' => 'array', 'notification_settings' => 'array'];
    }
}
