<?php

namespace App\Models;

use App\Enums\CallOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookEvent extends Model
{
    protected $fillable = [
        'call_attempt_id',
        'attempt_uuid_received',
        'http_method',
        'source_ip',
        'payload_redacted',
        'raw_status',
        'raw_digit',
        'mapped_outcome',
        'processing_status',
        'validation_error',
        'is_duplicate',
        'received_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'mapped_outcome' => CallOutcome::class,
            'payload_redacted' => 'array',
            'is_duplicate' => 'boolean',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function callAttempt(): BelongsTo
    {
        return $this->belongsTo(CallAttempt::class);
    }
}
