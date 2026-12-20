<?php

namespace App\Enums;

enum CallAttemptStatus: string
{
    case QUEUED = 'queued';
    case SUBMITTING = 'submitting';
    case SUBMITTED = 'submitted';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case RECONCILIATION_REQUIRED = 'reconciliation_required';
    case STALE = 'stale';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
