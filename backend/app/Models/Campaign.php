<?php

namespace App\Models;

use App\Enums\CallingMode;
use App\Enums\CampaignStatus;
use App\Enums\CampaignType;
use App\Enums\ExecutionMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'description',
        'execution_mode',
        'calling_mode',
        'language',
        'voice_template_id',
        'voice_script',
        'confirm_message',
        'cancel_message',
        'custom_audio_url',
        'key_1_label',
        'key_2_label',
        'play_count',
        'ivr_timeout',
        'audience_config',
        'script_context',
        'scheduled_at',
        'calling_window_start',
        'calling_window_end',
        'retry_enabled',
        'max_attempts',
        'retry_delay_minutes',
        'retry_outcomes',
        'calls_per_minute',
        'concurrent_call_limit',
        'max_recipients',
        'estimated_cost',
        'actual_cost',
        'budget_limit',
        'status',
        'total_targeted_count',
        'eligible_recipients_count',
        'excluded_recipients_count',
        'snapshot_taken_at',
        'launched_at',
        'paused_at',
        'completed_at',
        'stopped_at',
        'status_reason',
        'created_by',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => CampaignType::class,
            'execution_mode' => ExecutionMode::class,
            'calling_mode' => CallingMode::class,
            'status' => CampaignStatus::class,
            'audience_config' => 'array',
            'script_context' => 'array',
            'retry_outcomes' => 'array',
            'retry_enabled' => 'boolean',
            'scheduled_at' => 'datetime',
            'snapshot_taken_at' => 'datetime',
            'launched_at' => 'datetime',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'stopped_at' => 'datetime',
            'archived_at' => 'datetime',
            'estimated_cost' => 'decimal:4',
            'actual_cost' => 'decimal:4',
            'budget_limit' => 'decimal:4',
        ];
    }

    public function voiceTemplate(): BelongsTo
    {
        return $this->belongsTo(VoiceTemplate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function callAttempts(): HasMany
    {
        return $this->hasMany(CallAttempt::class);
    }

    public function followUpTasks(): HasMany
    {
        return $this->hasMany(FollowUpTask::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function isWithinCallingWindow(?\Carbon\CarbonInterface $at = null): bool
    {
        $now = ($at ?? now())->copy()->timezone(config('nexcall.timezone', 'Asia/Dhaka'));
        $currentHm = $now->format('H:i');
        $start = $this->calling_window_start ?: '09:00';
        $end = $this->calling_window_end ?: '21:00';

        if ($start <= $end) {
            return $currentHm >= $start && $currentHm <= $end;
        }

        // Overnight window fallback (e.g., 22:00 to 06:00)
        return $currentHm >= $start || $currentHm <= $end;
    }
}
