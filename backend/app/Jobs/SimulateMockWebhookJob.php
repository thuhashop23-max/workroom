<?php

namespace App\Jobs;

use App\Enums\CallOutcome;
use App\Models\CallAttempt;
use App\Services\WebhookProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Delivers a simulated signed ePBX webhook callback in MOCK MODE.
 * Exercises the exact same WebhookProcessingService code path as live callbacks.
 */
class SimulateMockWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly int $callAttemptId,
        public readonly string $rawCallbackToken,
        public readonly string $outcomeValue,
    ) {}

    public function handle(WebhookProcessingService $webhookService): void
    {
        $attempt = CallAttempt::query()->find($this->callAttemptId);
        if (! $attempt) {
            return;
        }

        $outcome = CallOutcome::tryFrom($this->outcomeValue) ?? CallOutcome::NO_RESPONSE;

        [$providerStatus, $digit, $duration, $cost] = match ($outcome) {
            CallOutcome::CONFIRMED => ['confirmed', '1', 35, 2.80],
            CallOutcome::CANCELLED => ['rejected', '2', 22, 1.90],
            CallOutcome::NO_RESPONSE => ['No Response', null, 18, 1.50],
            CallOutcome::NO_ANSWER => ['NOANSWER', null, 0, 0.00],
            CallOutcome::BUSY => ['BUSY', null, 0, 0.00],
            CallOutcome::FAILED => ['FAILED', null, 0, 0.00],
            CallOutcome::CARRIER_CANCELLED => ['CANCELLED', null, 0, 0.00],
            CallOutcome::INVALID_INPUT => ['pressed_0', '0', 19, 1.50],
            CallOutcome::BROADCAST_COMPLETED => ['completed', null, 28, 2.20],
            default => ['unknown', null, 0, 0.00],
        };

        $query = array_filter([
            'attempt_id' => $attempt->attempt_uuid,
            'token' => $this->rawCallbackToken,
            'phone' => $attempt->phone_number,
            'status' => $providerStatus,
            'digit' => $digit,
            'digit_pressed' => $digit,
            'duration' => $duration,
            'billable_seconds' => $duration,
            'cost' => $cost,
            'simulated' => '1',
        ], fn ($v) => $v !== null);

        $request = Request::create('/api/webhooks/epbx', 'GET', $query, [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
        ]);

        $webhookService->handle($request);
    }
}
