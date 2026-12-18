<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, \Laravel\Sanctum\HasApiTokens, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'team_id',
        'is_active',
        'branch_id',
        'is_available',
        'assignment_capacity',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function assignedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_user_id');
    }

    public function branchIds(): array
    {
        return array_values(array_unique(array_filter(array_merge([$this->branch_id], DB::table('branch_user')->where('user_id', $this->id)->pluck('branch_id')->all()))));
    }

    public function scopeStaffVisibleTo(Builder $query, User $actor): Builder
    {
        if ($actor->isAdmin()) {
            return $query;
        }

        return $query->whereIn('role', ['member', 'sales_executive', 'team_leader'])->whereHas('team', fn ($teams) => $teams->whereIn('branch_id', $actor->branchIds()));
    }

    public function assignmentUnavailableReason(): ?string
    {
        if (! in_array($this->role, ['member', 'sales_executive', 'team_leader', 'sales_manager'], true)) return 'Role does not receive leads';
        if (! $this->is_available) return 'Unavailable';
        if (! $this->team?->is_active) return 'No active team';
        return null;
    }

    public function assignmentLabel(): string
    {
        $label = $this->name.' - '.ucwords(str_replace('_', ' ', $this->role));
        $reason = $this->assignmentUnavailableReason();
        return $reason ? $label.' ('.$reason.')' : $label;
    }

    public function scopeAssignableTo(Builder $query, User $actor): Builder
    {
        if ($actor->isAdmin()) {
            return $query;
        }
        if (in_array($actor->role, ['sales_manager', 'receptionist'], true)) {
            return $query->whereHas('team', fn ($teams) => $teams->whereIn('branch_id', $actor->branchIds()));
        }
        if ($actor->role === 'team_leader') {
            return $query->where('team_id', $actor->team_id ?? 0);
        }

        return $query->whereKey($actor->id);
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->role === 'super_admin') {
            return true;
        }

        return DB::table('role_permissions')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('roles.name', $this->role === 'member' ? 'sales_executive' : $this->role)
            ->where('permissions.name', $permission)->exists();
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['super_admin', 'admin'], true);
    }
}
