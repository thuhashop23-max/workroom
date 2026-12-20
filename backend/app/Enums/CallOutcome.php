<?php

namespace App\Enums;

enum CallOutcome: string
{
    case CONFIRMED = 'CONFIRMED';
    case CANCELLED = 'CANCELLED';
    case NO_RESPONSE = 'NO_RESPONSE';
    case NO_ANSWER = 'NO_ANSWER';
    case BUSY = 'BUSY';
    case FAILED = 'FAILED';
    case CARRIER_CANCELLED = 'CARRIER_CANCELLED';
    case INVALID_INPUT = 'INVALID_INPUT';
    case BROADCAST_COMPLETED = 'BROADCAST_COMPLETED';
    case REQUIRES_REVIEW = 'REQUIRES_REVIEW';

    /**
     * Definitive student keypad decisions that must never be overwritten
     * by delayed/older failure or carrier callbacks.
     */
    public function isResolvedStudentDecision(): bool
    {
        return in_array($this, [self::CONFIRMED, self::CANCELLED], true);
    }

    /**
     * Outcomes that represent verified answered calls.
     */
    public function isVerifiedAnswered(): bool
    {
        return in_array($this, [
            self::CONFIRMED,
            self::CANCELLED,
            self::NO_RESPONSE,
            self::INVALID_INPUT,
            self::BROADCAST_COMPLETED,
        ], true);
    }

    /**
     * Outcomes that represent valid keypad input (Press 1 or Press 2).
     */
    public function isValidKeypadInput(): bool
    {
        return in_array($this, [self::CONFIRMED, self::CANCELLED], true);
    }

    /**
     * Outcomes eligible for controlled automatic retry when enabled on the campaign.
     */
    public function isRetryEligible(): bool
    {
        return in_array($this, [
            self::NO_ANSWER,
            self::BUSY,
            self::FAILED,
        ], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
