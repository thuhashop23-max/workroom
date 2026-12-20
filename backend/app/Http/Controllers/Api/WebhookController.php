<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebhookEvent;
use App\Services\WebhookProcessingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(private readonly WebhookProcessingService $webhookService) {}

    /**
     * Public ePBX webhook receiver supporting both GET query params and POST JSON/form payloads.
     * Authenticated via cryptographically random per-attempt token hash + phone matching.
     */
    public function handleEpbx(Request $request): JsonResponse
    {
        $result = $this->webhookService->handle($request);

        return response()->json([
            'success' => $result['accepted'],
            'status' => $result['status'],
            'outcome' => $result['outcome'] ?? null,
            'message' => $result['message'],
            'event_id' => $result['event_id'],
        ], $result['http_status']);
    }

    /**
     * Authenticated webhook monitor for Super Admins.
     */
    public function events(Request $request): JsonResponse
    {
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = WebhookEvent::query()
            ->with('callAttempt:id,attempt_uuid,campaign_id,phone_number,execution_mode')
            ->when($request->query('status'), fn ($q, $s) => $q->where('processing_status', $s));

        $paginator = $query->latest('received_at')->paginate(25);

        $stats = [
            'total_24h' => WebhookEvent::query()->where('received_at', '>=', now()->subDay())->count(),
            'processed_24h' => WebhookEvent::query()->where('received_at', '>=', now()->subDay())->where('processing_status', 'processed')->count(),
            'duplicates_24h' => WebhookEvent::query()->where('received_at', '>=', now()->subDay())->where('is_duplicate', true)->count(),
            'rejected_24h' => WebhookEvent::query()->where('received_at', '>=', now()->subDay())->where('processing_status', 'rejected')->count(),
        ];

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'data' => collect($paginator->items())->map(fn (WebhookEvent $e) => [
                'id' => $e->id,
                'attempt_uuid_received' => $e->attempt_uuid_received,
                'call_attempt_id' => $e->call_attempt_id,
                'http_method' => $e->http_method,
                'source_ip' => $e->source_ip,
                'raw_status' => $e->raw_status,
                'raw_digit' => $e->raw_digit,
                'mapped_outcome' => $e->mapped_outcome?->value,
                'processing_status' => $e->processing_status,
                'validation_error' => $e->validation_error,
                'is_duplicate' => $e->is_duplicate,
                'payload_redacted' => $e->payload_redacted,
                'received_at' => $e->received_at?->timezone($tz)?->toIso8601String(),
                'processed_at' => $e->processed_at?->timezone($tz)?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
