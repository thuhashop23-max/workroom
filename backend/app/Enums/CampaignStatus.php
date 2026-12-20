<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case DRAFT = 'draft';
    case SCHEDULED = 'scheduled';
    case RUNNING = 'running';
    case PAUSED = 'paused';
    case COMPLETED = 'completed';
    case STOPPED = 'stopped';
    case FAILED = 'failed';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::DRAFT => in_array($next, [self::SCHEDULED, self::RUNNING, self::STOPPED], true),
            self::SCHEDULED => in_array($next, [self::RUNNING, self::PAUSED, self::STOPPED, self::FAILED], true),
            self::RUNNING => in_array($next, [self::PAUSED, self::STOPPED, self::COMPLETED, self::FAILED], true),
            self::PAUSED => in_array($next, [self::RUNNING, self::STOPPED, self::COMPLETED], true),
            self::COMPLETED, self::STOPPED, self::FAILED => false,
        };
    }

    public function allowsDispatch(): bool
    {
        return $this === self::RUNNING;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
