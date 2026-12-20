<?php

namespace App\Enums;

enum CallingMode: string
{
    case IVR = 'ivr';
    case BROADCAST = 'broadcast';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
