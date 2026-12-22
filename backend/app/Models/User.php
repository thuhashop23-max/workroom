<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar_url',
        'password',
        'is_active',
        'timezone',
        'last_login_at',
        'last_login_ip',
        'archived_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withTimestamps();
    }

    public function assignedFollowUps(): HasMany
    {
        return $this->hasMany(FollowUpTask::class, 'assigned_to');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function assignedSocialAccounts(): BelongsToMany
    {
        return $this->belongsToMany(SocialAccount::class, 'social_account_assignments');
    }

    public function assignedConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'assigned_to_user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function isAdmin(): bool
    {
        return $this->hasRole([UserRole::SUPER_ADMIN->value, UserRole::CAMPAIGN_MANAGER->value]);
    }

    public function isModerator(): bool
    {
        return $this->hasRole(UserRole::FOLLOW_UP_AGENT->value)
            && ! $this->hasRole([UserRole::SUPER_ADMIN->value, UserRole::CAMPAIGN_MANAGER->value]);
    }

    public function primaryRole(): ?Role
    {
        return $this->roles->first();
    }

    public function roleNames(): array
    {
        return $this->roles->pluck('name')->all();
    }

    public function permissionNames(): array
    {
        if ($this->hasRole(UserRole::SUPER_ADMIN->value)) {
            return Permission::query()->pluck('name')->all();
        }

        return $this->roles
            ->loadMissing('permissions')
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values()
            ->all();
    }

    public function hasRole(string|array $roles): bool
    {
        $targets = (array) $roles;

        return $this->roles->pluck('name')->intersect($targets)->isNotEmpty();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->hasRole(UserRole::SUPER_ADMIN->value)) {
            return true;
        }

        return in_array($permission, $this->permissionNames(), true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(UserRole::SUPER_ADMIN->value);
    }

    public function shouldMaskPhoneNumbers(): bool
    {
        return $this->hasRole(UserRole::VIEWER->value)
            && ! $this->hasRole([UserRole::SUPER_ADMIN->value, UserRole::CAMPAIGN_MANAGER->value, UserRole::FOLLOW_UP_AGENT->value]);
    }
}
