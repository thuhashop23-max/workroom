<?php

namespace App\Enums;

enum UserRole: string
{
    case SUPER_ADMIN = 'super_admin';
    case CAMPAIGN_MANAGER = 'campaign_manager';
    case FOLLOW_UP_AGENT = 'follow_up_agent';
    case VIEWER = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super Admin',
            self::CAMPAIGN_MANAGER => 'Campaign Manager',
            self::FOLLOW_UP_AGENT => 'Follow-up Agent',
            self::VIEWER => 'Viewer',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
