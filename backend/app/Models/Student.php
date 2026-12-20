<?php

namespace App\Models;

use App\Enums\ConsentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'mobile_number',
        'alt_mobile_number',
        'email',
        'university',
        'department',
        'batch',
        'student_code',
        'interested_course',
        'district',
        'lead_source',
        'consent_status',
        'consent_source',
        'consented_at',
        'tags',
        'notes',
        'created_by',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'consent_status' => ConsentStatus::class,
            'consented_at' => 'datetime',
            'archived_at' => 'datetime',
            'tags' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(StudentGroup::class, 'student_group_members')
            ->withPivot('added_by')
            ->withTimestamps();
    }

    public function consents(): HasMany
    {
        return $this->hasMany(StudentConsent::class)->latest('recorded_at');
    }

    public function suppression(): HasOne
    {
        return $this->hasOne(SuppressionEntry::class, 'phone_number', 'mobile_number');
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class)->latest();
    }

    public function callAttempts(): HasMany
    {
        return $this->hasMany(CallAttempt::class)->latest();
    }

    public function followUpTasks(): HasMany
    {
        return $this->hasMany(FollowUpTask::class)->latest();
    }

    public function followUpNotes(): HasMany
    {
        return $this->hasMany(FollowUpNote::class)->latest();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeMarketingEligible(Builder $query): Builder
    {
        return $query->whereNull('archived_at')
            ->where('consent_status', ConsentStatus::VERIFIED->value)
            ->whereNotIn('mobile_number', SuppressionEntry::query()->select('phone_number'));
    }

    public function isSuppressed(): bool
    {
        if ($this->relationLoaded('suppression')) {
            return $this->suppression !== null;
        }

        return SuppressionEntry::query()->where('phone_number', $this->mobile_number)->exists();
    }

    public function isMarketingEligible(): bool
    {
        return $this->archived_at === null
            && $this->consent_status === ConsentStatus::VERIFIED
            && ! $this->isSuppressed();
    }
}
