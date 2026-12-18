<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'phone_normalized',
        'email',
        'source',
        'campaign',
        'inquiry',
        'status',
        'team_id',
        'assigned_user_id',
        'created_by',
        'project_id',
        'customer_id', 'stage', 'temperature', 'priority', 'budget_min', 'budget_max', 'plot_size', 'facing', 'preferred_location', 'purchase_timeline', 'lost_reason',
    ];

    public function latestMetaEnquiry(): HasOne
    {
        return $this->hasOne(LeadEnquiry::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereIn('source', ['Facebook Ads', 'Instagram']));
    }

    public function latestEnquiry(): HasOne
    {
        return $this->hasOne(LeadEnquiry::class)->latestOfMany();
    }

    public function latestAssignment(): HasOne
    {
        return $this->hasOne(LeadAssignment::class)->latestOfMany();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function enquiries(): HasMany
    {
        return $this->hasMany(LeadEnquiry::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }
        if ($user->role === 'receptionist') {
            return $query->where('leads.created_by', $user->id);
        }
        if ($user->role === 'sales_manager') {
            $branchIds = $user->branchIds();

            return $query->where(function (Builder $leads) use ($user, $branchIds): void {
                $leads->where('leads.assigned_user_id', $user->id)
                    ->orWhereHas('team', fn (Builder $teams) => $teams->whereIn('branch_id', $branchIds));
            });
        }
        if ($user->role === 'team_leader' && $user->team_id) {
            return $query->where('leads.team_id', $user->team_id);
        }

        return $query->where('leads.assigned_user_id', $user->id);
    }
}
