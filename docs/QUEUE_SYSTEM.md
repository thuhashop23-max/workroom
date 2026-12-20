# NexCall AI — Queue & Controlled Retry System

## Architecture

Bulk outbound voice calling runs asynchronously through **Laravel Queue** backed by MySQL (`QUEUE_CONNECTION=database`) with optional Redis upgrade (`QUEUE_CONNECTION=redis`) for higher throughput. Queue execution is completely independent of administrator browser sessions.

```mermaid
flowchart LR
    L["Campaign Launch"] --> SNAP["Snapshot Eligible Deduplicated Recipients"]
    SNAP --> BATCH["DispatchCampaignBatchJob"]
    BATCH -->|Rate-paced delays (calls_per_minute)| CALL["ProcessCallAttemptJob (tries=1)"]
    CALL --> CHK1{"Campaign RUNNING & Window Open?"}
    CHK1 -->|Paused/Stopped| EXIT["Stop Dispatching"]
    CHK1 -->|Window Closed| DELAY["Re-queue +15m"]
    CHK1 -->|Open| CHK2{"Consent Verified, Not Suppressed, Under Budget Cap?"}
    CHK2 -->|Budget Exceeded| PAUSE["Auto-Pause Campaign"]
    CHK2 -->|Ineligible| SKIP["Mark Recipient SKIPPED"]
    CHK2 -->|Eligible| LOCK["Cache Lock + DB Row Lock"]
    LOCK --> SEND["Submit to ePBX / Mock Provider"]
    SEND -->|Accepted| SUB["Status=SUBMITTED -> Wait for Webhook"]
    SEND -->|Timeout| REC["Status=RECONCILIATION_REQUIRED (No Blind Retry)"]
    SEND -->|401 Auth Error| PAUSE
    SEND -->|429 Rate Limit| RETRY60["Re-queue +60s"]
```

## Safety Controls
1. **No Blind Queue Retries (`$tries = 1`)**: `ProcessCallAttemptJob` never blindly retries an HTTP connection timeout because ePBX may have already initiated a real carrier call. Instead, timeouts set `status = reconciliation_required` for safe CDR reconciliation.
2. **Per-Recipient Concurrency Lock**: Atomic cache lock (`nexcall:recipient:{id}`) + `SELECT ... FOR UPDATE` row locking prevents two workers from dialing the same student simultaneously.
3. **Budget Safety Cap**: Sums `COALESCE(actual_cost, estimated_cost, 0)` across all non-failed attempts before every call. Automatically pauses the campaign if the limit is reached. (Note: Does not claim a guaranteed carrier-side hard billing cap for calls already in progress.)
4. **Controlled Automatic Retries**:
   - Disabled by default (`retry_enabled = false`, `max_attempts = 1`).
   - When enabled, defaults to max `2` attempts total with configurable delay (default 30 min).
   - **Never retries** on `CONFIRMED` (Press 1), `CANCELLED` (Press 2), opted-out/suppressed contacts, paused/stopped campaigns, uncertain outcomes, closed calling windows, or budget exhaustion.
   - Re-verifies consent and global suppression immediately before every retry attempt.
   - Each attempt is stored as a separate `call_attempts` row (never overwrites prior history).

## Scheduled Maintenance Commands (`routes/console.php`)
- `campaigns:process-scheduled` (every minute): Launches due scheduled campaigns once inside their Asia/Dhaka calling window.
- `calls:detect-stale` (every 5 minutes): Flags submitted calls with no webhook after `EPBX_STALE_ATTEMPT_MINUTES` (default 15m) as `stale` + `reconciliation_required = true`.
- `epbx:sync-balance` (every 30 minutes): Synchronizes global & IP wallet balances into `balance_snapshots`.
