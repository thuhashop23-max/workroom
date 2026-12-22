<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YoutubeAccount extends Model
{
    protected $fillable = [
        'channel_id',
        'channel_title',
        'thumbnail_url',
        'client_id',
        'client_secret',
        'refresh_token',
        'access_token',
        'token_expires_at',
        'is_active',
        'last_error',
    ];

    protected $hidden = [
        'client_id',
        'client_secret',
        'refresh_token',
        'access_token',
    ];

    protected function casts(): array
    {
        return [
            'client_id' => 'encrypted',
            'client_secret' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
