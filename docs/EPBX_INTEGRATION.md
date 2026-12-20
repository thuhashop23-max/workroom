# ePBX Bangladesh API Integration Guide

## Official Provider Reference
- **Provider**: [https://epbx.bd/](https://epbx.bd/)
- **Official API Docs**: [https://epbx.bd/docs/api](https://epbx.bd/docs/api)
- **Base URL**: `https://epbx.bd/api/v1`
- **Authentication**: `Authorization: Bearer YOUR_API_TOKEN` (tenant-scoped, kept strictly on Laravel backend)
- **Documented Rate Limit**: 120 requests / minute (throttled further by tenant channel capacity in NexCall AI)

## Documented Endpoints Used by `EpBxService`

1. **Outbound Verification / IVR Call**: `POST /api/v1/calls/verify`
   ```json
   {
     "phone_number": "01712345678",
     "is_ivr": true,
     "custom_text": "Resolved Bangla or English script",
     "confirm_text": "Press 1 feedback message",
     "cancel_text": "Press 2 feedback message",
     "play_count": 1,
     "ivr_timeout": 10,
     "caller_id": "Optional authorized caller_id",
     "custom_audio_url": "Optional HTTPS .mp3/.wav URL",
     "webhook_url": "https://nexcall.novonex.tech/api/webhooks/epbx?attempt_id=UUID&token=CALLBACK_TOKEN"
   }
   ```
   - `agent_extension` is intentionally omitted unless agent transfer is explicitly enabled.
   - HTTP `2xx` means **submitted**, NOT answered or confirmed. Final status is determined by webhook callback.

2. **Global Wallet Balance**: `GET /api/v1/balance/global`
3. **SIP Trunk / IP Balance**: `GET /api/v1/balance/ip`
4. **Call Detail Records (CDR)**: `GET /api/v1/calls/history`

## Outbound Call Request Flow

```mermaid
sequenceDiagram
    participant Job as ProcessCallAttemptJob
    participant DB as MySQL
    participant EpBx as EpBxService (LIVE) / MockEpBxService (MOCK)
    participant API as https://epbx.bd/api/v1

    Job->>DB: Lock recipient, re-verify consent & suppression
    Job->>DB: Insert CallAttempt (attempt_uuid + sha256(token))
    Job->>EpBx: initiateVerificationCall(payload + signed webhook_url)
    alt LIVE Mode
        EpBx->>API: POST /calls/verify (Bearer token)
        alt HTTP 200 OK
            API-->>EpBx: provider_call_id
            EpBx-->>Job: accepted=true -> status=submitted
        else HTTP 401/403
            EpBx-->>Job: authFailed=true -> Pause campaign immediately (no mock fallback)
        else HTTP 429
            EpBx-->>Job: rateLimited=true -> Re-queue with 60s backoff
        else Connection Timeout
            EpBx-->>Job: ambiguousTimeout=true -> status=reconciliation_required (NO blind retry)
        end
    else MOCK Mode
        EpBx-->>Job: Simulated MOCK-CALL-* accepted + dispatch SimulateMockWebhookJob
    end
```

## Live Verification Disclosure

- **Automated tests** in this repository are **100% network-isolated** using `MockEpBxService` and Laravel `Http::fake()`. No automated test places a real billable call.
- **Live provider verification status**: Real ePBX tenant credentials were not provided during build time, so live network calls against `https://epbx.bd/api/v1` have **not** been executed here. Before launching a production live campaign, Super Admins must:
  1. Enter the tenant API token in **Administration → ePBX Integration**.
  2. Configure a public HTTPS `webhook_base_url` (e.g., `https://nexcall.novonex.tech`).
  3. Click **Test Connection** and verify HTTP 200.
  4. Send an **Authorized Test Call** to a staff mobile phone and confirm both voice playback and Press 1/2 webhook delivery in the Webhook Monitor.
  5. Verify exact tenant JSON field names returned by `/balance/global`, `/balance/ip`, and `/calls/history` against the tenant sandbox if ePBX updates response nesting.
