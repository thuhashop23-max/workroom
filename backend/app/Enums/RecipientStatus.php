<?php

namespace App\Enums;

enum RecipientStatus: string
{
    case PENDING = 'pending';
    case QUEUED = 'queued';
    case CALLING = 'calling';
    case RETRY_SCHEDULED = 'retry_scheduled';
    case CONFIRMED = 'confirmed';
    case CANCELLED = 'cancelled';
    case NO_RESPONSE = 'no_response';
    case NO_ANSWER = 'no_answer';
    case BUSY = 'busy';
    case FAILED = 'failed';
    case CARRIER_CANCELLED = 'carrier_cancelled';
    case INVALID_INPUT = 'invalid_input';
    case BROADCAST_COMPLETED = 'broadcast_completed';
    case REQUIRES_REVIEW = 'requires_review';
    case SKIPPED = 'skipped';
    case EXCLUDED = 'excluded';

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::CONFIRMED,
            self::CANCELLED,
            self::NO_RESPONSE,
            self::NO_ANSWER,
            self::BUSY,
            self::FAILED,
            self::CARRIER_CANCELLED,
            self::INVALID_INPUT,
            self::BROADCAST_COMPLETED,
            self::REQUIRES_REVIEW,
            self::SKIPPED,
            self::EXCLUDED,
        ], true);
    }

    public static function fromOutcome(CallOutcome $outcome): self
    {
        return match ($outcome) {
            CallOutcome::CONFIRMED => self::CONFIRMED,
            CallOutcome::CANCELLED => self::CANCELLED,
            CallOutcome::NO_RESPONSE => self::NO_RESPONSE,
            CallOutcome::NO_ANSWER => self::NO_ANSWER,
            CallOutcome::BUSY => self::BUSY,
            CallOutcome::FAILED => self::FAILED,
            CallOutcome::CARRIER_CANCELLED => self::CARRIER_CANCELLED,
            CallOutcome::INVALID_INPUT => self::INVALID_INPUT,
            CallOutcome::BROADCAST_COMPLETED => self::BROADCAST_COMPLETED,
            CallOutcome::REQUIRES_REVIEW => self::REQUIRES_REVIEW,
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
