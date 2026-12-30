<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublishedPost extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'caption',
        'hashtags',
        'media_type',
        'post_format',
        'media_url',
        'media_path',
        'youtube_visibility',
        'youtube_is_short',
        'targets',
        'status',
        'scheduled_at',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'youtube_is_short' => 'boolean',
            'targets' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function targetResults(): HasMany
    {
        return $this->hasMany(PublishedPostTarget::class);
    }

    public function fullCaption(): string
    {
        $parts = array_filter([
            trim((string) $this->caption),
            trim((string) $this->hashtags),
        ]);

        return implode("\n\n", $parts);
    }
}
