<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogService
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'api_token',
        'api_token_encrypted',
        'token',
        'authorization',
        'secret',
        'webhook_secret',
        'callback_token',
    ];

    public function log(
        string $action,
        string $description,
        ?User $actor = null,
        ?Model $subject = null,
        array $properties = [],
        ?Request $request = null
    ): ActivityLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return ActivityLog::create([
            'user_id' => $actor?->id ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $this->redact($properties),
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    public function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::REDACTED_KEYS as $sensitive) {
                if (str_contains($lower, $sensitive)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = $this->redact($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
