<?php

namespace App\Models;

use App\Enums\CampaignType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoiceTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'language',
        'campaign_type',
        'script_body',
        'confirm_message',
        'cancel_message',
        'custom_audio_url',
        'detected_variables',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'campaign_type' => CampaignType::class,
            'detected_variables' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }
}
