<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentProfile extends Model
{
    protected $fillable = [
        'name',
        'niche',
        'target_audience',
        'language',
        'tone',
        'post_types',
        'custom_instructions',
        'default_hashtags',
        'image_style_guide',
        'default_targets',
        'daily_post_count',
        'schedule_time',
        'auto_generate_enabled',
        'last_generated_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'post_types' => 'array',
            'default_targets' => 'array',
            'daily_post_count' => 'integer',
            'auto_generate_enabled' => 'boolean',
            'last_generated_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function references(): HasMany
    {
        return $this->hasMany(ContentReference::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(AiPostSuggestion::class);
    }
}
