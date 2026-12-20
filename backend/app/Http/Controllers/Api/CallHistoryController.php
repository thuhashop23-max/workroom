<?php

namespace App\Http\Controllers\Api;

use App\Enums\CallAttemptStatus;
use App\Enums\CallOutcome;
use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\CallAttempt;
use App\Models\IntegrationSetting;
use App\Services\ActivityLogService;
use App\Services\PhoneNormalizer;
use App\Services\Telephony\TelephonyProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CallHistoryController extends Controller
{
    public function __construct(
        private readonly TelephonyProviderFactory $providerFactory,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $query = $this->filteredQuery($request);
        $paginator = $query->latest('started_at')->paginate(min(100, max(5, (int) $request->query('per_page', 25))));

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (CallAttempt $a) => [
                'id' => $a->id,
                'attempt_uuid' => $a->attempt_uuid,
                'student_id' => $a->student_id,
                'student_name' => $a->student?->full_name ?? ($a->is_test_call ? 'Authorized Test Call' : 'Student'),
                'phone_number' => $mask ? PhoneNormalizer::mask($a->phone_number) : $a->phone_number,
                'campaign_id' => $a->campaign_id,
                'campaign_name' => $a->campaign?->name ?? 'Direct Test Call',
                'attempt_number' => $a->attempt_number,
                'is_test_call' => $a->is_test_call,
                'execution_mode' => $a->execution_mode?->value,
                'status' => $a->status?->value,
                'normalized_outcome' => $a->normalized_outcome?->value,
                'dtmf_digit' => $a->dtmf_digit,
                'started_at' => $a->started_at?->timezone($tz)?->toIso8601String(),
                'callback_received_at' => $a->callback_received_at?->timezone($tz)?->toIso8601String(),
                'duration_seconds' => $a->duration_seconds,
                'provider_call_id' => $a->provider_call_id,
                'reconciliation_required' => $a->reconciliation_required,
                'estimated_cost' => $a->estimated_cost !== null ? (float) $a->estimated_cost : null,
                'actual_cost' => $a->actual_cost !== null ? (float) $a->actual_cost : null,
                'error_message' => $a->error_message,
            ]),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, CallAttempt $call): JsonResponse
    {
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $call->load(['student:id,full_name,university,department', 'campaign:id,name,execution_mode', 'webhookEvents']);

        return response()->json([
            'success' => true,
            'data' => [
                ...$call->toArray(),
                'phone_number' => $mask ? PhoneNormalizer::mask($call->phone_number) : $call->phone_number,
            ],
        ]);
    }

    /**
     * Reconcile stale or uncertain attempts against ePBX GET /api/v1/calls/history.
     * Strictly matches by provider_call_id (never guesses when multiple calls share a phone
     * and never infers Press 1 CONFIRMED from CDR duration alone).
     */
    public function reconcileCdr(Request $request): JsonResponse
    {
        $setting = IntegrationSetting::epbx();
        $provider = $this->providerFactory->forMode($setting->mode);
        $cdr = $provider->getCallHistory($setting, [
            'page' => 1,
            'per_page' => 100,
            'from' => $request->input('from'),
            'to' => $request->input('to'),
        ]);

        if (! $cdr['ok']) {
            return response()->json([
                'success' => false,
                'message' => $cdr['error'] ?? 'Failed to fetch CDR history from provider.',
            ], 502);
        }

        $reconciled = 0;
        $ambiguousSkipped = 0;

        foreach ($cdr['records'] as $record) {
            $providerCallId = $record['call_id'] ?? $record['id'] ?? null;
            if (! $providerCallId) {
                $ambiguousSkipped++;
                continue;
            }

            $attempt = CallAttempt::query()
                ->where('provider_call_id', (string) $providerCallId)
                ->first();

            if (! $attempt) {
                continue;
            }

            $duration = isset($record['duration']) && is_numeric($record['duration']) ? (int) $record['duration'] : $attempt->duration_seconds;
            $billable = isset($record['billable_seconds']) && is_numeric($record['billable_seconds']) ? (int) $record['billable_seconds'] : $attempt->billable_seconds;
            $cost = isset($record['cost']) && is_numeric($record['cost']) ? (float) $record['cost'] : $attempt->actual_cost;

            // Never infer CONFIRMED from CDR disposition alone!
            $updates = [
                'duration_seconds' => $duration,
                'billable_seconds' => $billable,
                'actual_cost' => $cost,
                'cdr_synced_at' => now(),
            ];

            if ($attempt->reconciliation_required && $attempt->normalized_outcome === null) {
                $disp = strtoupper((string) ($record['disposition'] ?? $record['status'] ?? ''));
                if ($disp === 'NO ANSWER' || $disp === 'NOANSWER') {
                    $updates['normalized_outcome'] = CallOutcome::NO_ANSWER;
                    $updates['status'] = CallAttemptStatus::COMPLETED;
                    $updates['reconciliation_required'] = false;
                } elseif ($disp === 'BUSY') {
                    $updates['normalized_outcome'] = CallOutcome::BUSY;
                    $updates['status'] = CallAttemptStatus::COMPLETED;
                    $updates['reconciliation_required'] = false;
                } elseif ($disp === 'FAILED') {
                    $updates['normalized_outcome'] = CallOutcome::FAILED;
                    $updates['status'] = CallAttemptStatus::COMPLETED;
                    $updates['reconciliation_required'] = false;
                }
            }

            $attempt->update($updates);
            $reconciled++;
        }

        $this->activityLog->log('calls.cdr_reconciled', "CDR sync checked ".count($cdr['records'])." records; updated {$reconciled}.", $request->user());

        return response()->json([
            'success' => true,
            'message' => "CDR synchronization finished ({$reconciled} matched, {$ambiguousSkipped} skipped without unique call ID).",
            'data' => [
                'fetched' => count($cdr['records']),
                'reconciled' => $reconciled,
                'ambiguous_skipped' => $ambiguousSkipped,
                'simulated' => $cdr['simulated'] ?? false,
            ],
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $format = strtolower((string) $request->query('format', 'csv')) === 'xlsx' ? 'xlsx' : 'csv';
        $mask = (bool) $request->user()?->shouldMaskPhoneNumbers();
        $tz = config('nexcall.timezone', 'Asia/Dhaka');

        $attempts = $this->filteredQuery($request)->latest('started_at')->limit(5000)->get();
        $headings = ['Attempt UUID', 'Student Name', 'Phone Number', 'Campaign', 'Mode', 'Attempt #', 'Status', 'Outcome', 'DTMF', 'Duration (s)', 'Provider Call ID', 'Started At (Asia/Dhaka)'];
        $rows = $attempts->map(fn (CallAttempt $a) => [
            $a->attempt_uuid,
            $a->student?->full_name ?? 'Test Call',
            $mask ? PhoneNormalizer::mask($a->phone_number) : $a->phone_number,
            $a->campaign?->name ?? 'Test Call',
            $a->execution_mode?->value ?? '',
            $a->attempt_number,
            $a->status?->value ?? '',
            $a->normalized_outcome?->value ?? '',
            $a->dtmf_digit ?? '',
            $a->duration_seconds ?? '',
            $a->provider_call_id ?? '',
            $a->started_at?->timezone($tz)?->toDateTimeString() ?? '',
        ])->all();

        $writerType = $format === 'xlsx' ? \Maatwebsite\Excel\Excel::XLSX : \Maatwebsite\Excel\Excel::CSV;

        return Excel::download(new ArrayExport($headings, $rows), "nexcall-call-history.{$format}", $writerType);
    }

    private function filteredQuery(Request $request)
    {
        $query = CallAttempt::query()->with(['student:id,full_name', 'campaign:id,name']);

        if ($campaignId = $request->query('campaign_id')) {
            $query->where('campaign_id', $campaignId);
        }
        if ($outcome = $request->query('outcome')) {
            $query->where('normalized_outcome', $outcome);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($mode = $request->query('execution_mode')) {
            $query->where('execution_mode', $mode);
        }
        if ($attemptNum = $request->query('attempt_number')) {
            $query->where('attempt_number', (int) $attemptNum);
        }
        if ($phone = trim((string) $request->query('phone', ''))) {
            $norm = PhoneNormalizer::normalize($phone) ?? $phone;
            $query->where('phone_number', 'like', "%{$norm}%");
        }
        if ($groupId = $request->query('group_id')) {
            $query->whereHas('student.groups', fn ($q) => $q->where('student_groups.id', $groupId));
        }
        if ($from = $request->query('from')) {
            $query->whereDate('started_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('started_at', '<=', $to);
        }

        return $query;
    }
}
