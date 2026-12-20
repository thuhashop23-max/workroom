<?php

namespace App\Models;

use App\Enums\ExecutionMode;
use Illuminate\Database\Eloquent\Model;

class BalanceSnapshot extends Model
{
    protected $fillable = [
        'provider',
        'mode',
        'global_balance',
        'ip_balance',
        'currency',
        'status',
        'error_message',
        'raw_summary',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'mode' => ExecutionMode::class,
            'global_balance' => 'decimal:4',
            'ip_balance' => 'decimal:4',
            'raw_summary' => 'array',
            'fetched_at' => 'datetime',
        ];
    }
}
