<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

class LeadPolicy
{
    public function update(User $user, Lead $lead): bool
    {
        return $user->hasPermission('lead.update') && Lead::visibleTo($user)->whereKey($lead->id)->exists();
    }
}
