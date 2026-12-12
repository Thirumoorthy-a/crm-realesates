<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'phone_normalized', 'alternate_phone', 'whatsapp', 'email', 'address', 'city', 'notes'];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }
}
