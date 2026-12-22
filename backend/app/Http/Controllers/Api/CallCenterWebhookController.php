<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MetaWebhookEvent;
use App\Services\EpbxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CallCenterWebhookController extends Controller
{
    public function __construct(protected EpbxService $epbxService) {}

    /**
     * Handle incoming ePBX.bd webhook events (CDR, call status, recording, DTMF).
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = array_merge($request->query(), $request->all());
        if (empty($payload) || count($payload) === count($request->query())) {
            $rawContent = $request->getContent();
            $decoded = json_decode($rawContent, true);
            if (is_array($decoded)) {
                $payload = array_merge($request->query(), $decoded);
            }
        }

        Log::info('ePBX Call Center Webhook Received:', $payload);

        try {
            MetaWebhookEvent::create([
                'platform' => 'epbx_callcenter',
                'event_id' => (string) ($payload['call_id'] ?? ($payload['uniqueid'] ?? ('epbx_' . uniqid()))),
                'event_type' => (string) ($payload['status'] ?? ($payload['digit_pressed'] ?? ($payload['event'] ?? 'call_callback'))),
                'payload' => $payload,
                'processed' => false,
            ]);
        } catch (\Throwable) {
            // Non-blocking audit log
        }

        try {
            $processed = $this->epbxService->processWebhook($payload);

            return response()->json([
                'status' => 'success',
                'processed' => $processed,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('ePBX Call Center Webhook Error: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
