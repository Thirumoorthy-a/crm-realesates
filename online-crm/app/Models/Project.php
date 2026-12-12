<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'type', 'location', 'city', 'district', 'address', 'maps_url', 'price_per_sqft', 'approval_reference', 'description', 'amenities', 'branch_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'price_per_sqft' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'project_teams');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }
        if (in_array($user->role, ['sales_manager', 'receptionist'], true)) {
            return $query->whereIn('branch_id', $user->branchIds());
        }

        return $query->whereHas('teams', fn (Builder $teams) => $teams->where('teams.id', $user->team_id ?? 0));
    }
}
