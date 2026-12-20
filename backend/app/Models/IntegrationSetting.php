<?php

namespace App\Models;

use App\Enums\ExecutionMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class IntegrationSetting extends Model
{
    protected $fillable = [
        'provider',
        'mode',
        'base_url',
        'api_token_encrypted',
        'api_token_last4',
        'caller_id',
        'webhook_base_url',
        'calls_per_minute',
        'max_concurrent_calls',
        'balance_warning_threshold',
        'estimated_rate_per_minute',
        'retry_enabled_default',
        'retry_max_attempts_default',
        'retry_delay_minutes_default',
        'last_connection_status',
        'last_connection_tested_at',
        'last_connection_error',
        'last_webhook_received_at',
        'live_test_call_verified_at',
        'live_test_call_phone',
        'updated_by',
    ];

    protected $hidden = [
        'api_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'mode' => ExecutionMode::class,
            'retry_enabled_default' => 'boolean',
            'balance_warning_threshold' => 'decimal:2',
            'estimated_rate_per_minute' => 'decimal:4',
            'last_connection_tested_at' => 'datetime',
            'last_webhook_received_at' => 'datetime',
            'live_test_call_verified_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function setApiTokenPlain(?string $plainToken): void
    {
        if ($plainToken === null || trim($plainToken) === '') {
            return;
        }

        $trimmed = trim($plainToken);
        $this->api_token_encrypted = Crypt::encryptString($trimmed);
        $this->api_token_last4 = strlen($trimmed) >= 4 ? substr($trimmed, -4) : '****';
    }

    public function getApiTokenPlain(): ?string
    {
        if ($this->api_token_encrypted) {
            try {
                return Crypt::decryptString($this->api_token_encrypted);
            } catch (\Throwable) {
                return null;
            }
        }

        $envToken = config('epbx.api_token');

        return is_string($envToken) && trim($envToken) !== '' ? trim($envToken) : null;
    }

    public function hasApiToken(): bool
    {
        return $this->getApiTokenPlain() !== null;
    }

    public function getMaskedToken(): ?string
    {
        if (! $this->hasApiToken()) {
            return null;
        }

        if ($this->api_token_last4) {
            return '••••••••••••'.$this->api_token_last4;
        }

        $token = $this->getApiTokenPlain();
        if (! $token) {
            return null;
        }

        return '••••••••••••'.substr($token, -4);
    }

    public static function epbx(): self
    {
        return self::firstOrCreate(
            ['provider' => 'epbx'],
            [
                'mode' => config('epbx.mode', 'mock'),
                'base_url' => config('epbx.base_url', 'https://epbx.bd/api/v1'),
                'caller_id' => config('epbx.caller_id') ?: null,
                'webhook_base_url' => config('epbx.webhook_base_url', config('app.url')),
                'calls_per_minute' => (int) config('epbx.calls_per_minute', 10),
                'max_concurrent_calls' => (int) config('epbx.max_concurrent_calls', 1),
                'balance_warning_threshold' => 100.00,
                'retry_enabled_default' => false,
                'retry_max_attempts_default' => 2,
                'retry_delay_minutes_default' => 30,
            ]
        );
    }
}
