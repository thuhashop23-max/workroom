<?php

namespace App\Models;

use App\Enums\CallOutcome;
use App\Enums\RecipientStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CampaignRecipient extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'student_id',
        'student_name_snapshot',
        'normalized_phone',
        'student_meta_snapshot',
        'resolved_script',
        'status',
        'final_outcome',
        'dtmf_digit',
        'attempts_count',
        'next_retry_at',
        'last_attempt_at',
        'responded_at',
        'is_excluded',
        'exclusion_reason',
    ];

    protected function casts(): array
    {
        return [
            'student_meta_snapshot' => 'array',
            'status' => RecipientStatus::class,
            'final_outcome' => CallOutcome::class,
            'next_retry_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'responded_at' => 'datetime',
            'is_excluded' => 'boolean',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function callAttempts(): HasMany
    {
        return $this->hasMany(CallAttempt::class)->orderBy('attempt_number');
    }

    public function followUpTask(): HasOne
    {
        return $this->hasOne(FollowUpTask::class);
    }
}
