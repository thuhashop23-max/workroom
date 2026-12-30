<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishedPostTarget extends Model
{
    protected $fillable = [
        'published_post_id',
        'platform',
        'post_format',
        'social_account_id',
        'account_name',
        'status',
        'platform_post_id',
        'permalink',
        'error_message',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(PublishedPost::class, 'published_post_id');
    }
}
