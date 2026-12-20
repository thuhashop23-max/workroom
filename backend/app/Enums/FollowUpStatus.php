<?php

namespace App\Enums;

enum FollowUpStatus: string
{
    case NEW_LEAD = 'new_lead';
    case ASSIGNED = 'assigned';
    case CONTACTED = 'contacted';
    case INTERESTED = 'interested';
    case FOLLOW_UP_REQUIRED = 'follow_up_required';
    case ENROLLED = 'enrolled';
    case NOT_INTERESTED = 'not_interested';
    case CLOSED = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::NEW_LEAD => 'New Lead',
            self::ASSIGNED => 'Assigned',
            self::CONTACTED => 'Contacted',
            self::INTERESTED => 'Interested',
            self::FOLLOW_UP_REQUIRED => 'Follow-up Required',
            self::ENROLLED => 'Enrolled',
            self::NOT_INTERESTED => 'Not Interested',
            self::CLOSED => 'Closed',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
