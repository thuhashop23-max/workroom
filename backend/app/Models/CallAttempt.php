<?php

namespace App\Models;

use App\Enums\CallAttemptStatus;
use App\Enums\CallOutcome;
use App\Enums\ExecutionMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CallAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'attempt_uuid',
        'campaign_id',
        'campaign_recipient_id',
        'student_id',
        'attempt_number',
        'is_test_call',
        'execution_mode',
        'phone_number',
        'callback_token_hash',
        'provider_call_id',
        'status',
        'normalized_outcome',
        'dtmf_digit',
        'request_payload_redacted',
        'provider_response_redacted',
        'http_status',
        'error_message',
        'reconciliation_required',
        'started_at',
        'answered_at',
        'callback_received_at',
        'completed_at',
        'duration_seconds',
        'billable_seconds',
        'estimated_cost',
        'actual_cost',
        'cdr_synced_at',
    ];

    protected $hidden = [
        'callback_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'execution_mode' => ExecutionMode::class,
            'status' => CallAttemptStatus::class,
            'normalized_outcome' => CallOutcome::class,
            'is_test_call' => 'boolean',
            'reconciliation_required' => 'boolean',
            'request_payload_redacted' => 'array',
            'provider_response_redacted' => 'array',
            'started_at' => 'datetime',
            'answered_at' => 'datetime',
            'callback_received_at' => 'datetime',
            'completed_at' => 'datetime',
            'cdr_synced_at' => 'datetime',
            'estimated_cost' => 'decimal:4',
            'actual_cost' => 'decimal:4',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class, 'campaign_recipient_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class)->latest('received_at');
    }
}
