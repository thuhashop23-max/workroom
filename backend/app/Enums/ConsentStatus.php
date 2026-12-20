<?php

namespace App\Enums;

enum ConsentStatus: string
{
    case VERIFIED = 'verified';
    case PENDING = 'pending';
    case REVOKED = 'revoked';
    case UNKNOWN = 'unknown';

    public function isEligibleForMarketing(): bool
    {
        return $this === self::VERIFIED;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
