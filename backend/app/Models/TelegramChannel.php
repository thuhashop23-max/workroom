<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramChannel extends Model
{
    protected $fillable = [
        'chat_id',
        'title',
        'bot_username',
        'bot_token',
        'is_active',
        'last_error',
    ];

    protected $hidden = [
        'bot_token',
    ];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }
}
