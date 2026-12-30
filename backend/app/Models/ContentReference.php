<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReference extends Model
{
    protected $fillable = [
        'content_profile_id',
        'type',
        'title',
        'url_or_handle',
        'resolved_id',
        'sample_notes',
        'cached_items',
        'last_fetched_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cached_items' => 'array',
            'last_fetched_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ContentProfile::class, 'content_profile_id');
    }
}
