<?php

namespace App\Enums;

enum ExecutionMode: string
{
    case MOCK = 'mock';
    case LIVE = 'live';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
