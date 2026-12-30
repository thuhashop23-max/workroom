<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPostSuggestion extends Model
{
    protected $fillable = [
        'content_profile_id',
        'user_id',
        'suggested_for_date',
        'topic_title',
        'post_type',
        'inspiration_source',
        'caption',
        'hashtags',
        'image_prompt',
        'image_aspect_ratio',
        'image_path',
        'image_url',
        'image_source',
        'selected_targets',
        'status',
        'published_post_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'suggested_for_date' => 'date',
            'selected_targets' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ContentProfile::class, 'content_profile_id');
    }

    public function publishedPost(): BelongsTo
    {
        return $this->belongsTo(PublishedPost::class, 'published_post_id');
    }
}
