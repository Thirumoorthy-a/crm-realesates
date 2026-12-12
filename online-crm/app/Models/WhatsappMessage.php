<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    protected $fillable = ['integration_account_id', 'lead_id', 'customer_id', 'external_id', 'external_key', 'phone', 'contact_name', 'type', 'body', 'referral', 'sent_at'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'referral' => 'array', 'sent_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdmin() ? $query : $query->whereHas('lead', fn (Builder $leads) => $leads->visibleTo($user));
    }
}
