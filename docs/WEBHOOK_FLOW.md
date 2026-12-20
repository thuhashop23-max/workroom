# NexCall AI — Webhook Security & Outcome Flow

## Public Callback Endpoint
- `GET /api/webhooks/epbx`
- `POST /api/webhooks/epbx` (supports JSON & form payloads)
- Excluded from browser session authentication and browser CSRF middleware while the rest of the application keeps full Sanctum/CSRF protection.

## Webhook Processing Flow

```mermaid
flowchart TD
    IN["Incoming GET/POST /api/webhooks/epbx"] --> LOG["Insert redacted WebhookEvent (token=[REDACTED])"]
    LOG --> SIG{"Optional HMAC secret set?"}
    SIG -->|Invalid| REJ401["Reject 401 + Log Reason"]
    SIG -->|OK / Not Set| REQ{"attempt_id & token present?"}
    REQ -->|No| REJ401
    REQ -->|Yes| LOCK["DB Transaction + SELECT ... FOR UPDATE on CallAttempt"]
    LOCK -->|Not Found| REJ404["Reject 404"]
    LOCK -->|Found| TOK{"hash_equals(callback_token_hash, sha256(token))"}
    TOK -->|Mismatch| REJ401
    TOK -->|Valid| PHN{"Normalized phone matches attempt.phone_number?"}
    PHN -->|Mismatch| REJ422["Reject 422"]
    PHN -->|Match| MAP["Normalize Provider Status & Digit"]
    MAP --> DUP{"Same outcome & digit already applied?"}
    DUP -->|Yes| IDEMP["200 OK (processing_status=duplicate)"]
    DUP -->|No| OOO{"Existing resolved CONFIRMED/CANCELLED vs non-decision?"}
    OOO -->|Yes| IGN["200 OK (ignored_out_of_order, preserve student decision)"]
    OOO -->|No| UPD["Update CallAttempt + Lock & Update CampaignRecipient"]
    UPD --> DEC{"Outcome == CONFIRMED?"}
    DEC -->|Yes| LEAD["FirstOrCreate deduplicated FollowUpTask (new_lead)"]
    DEC -->|No| RET{"Retry enabled & eligible & under max_attempts?"}
    RET -->|Yes| QRET["Schedule delayed ProcessCallAttemptJob"]
    RET -->|No| DONE["Refresh Campaign Completion Status -> 200 OK"]
    LEAD --> DONE
    QRET --> DONE
```

## Exact Outcome Normalization Table

| Incoming Status / Digit | Mapped `CallOutcome` | Notes |
| --- | --- | --- |
| `confirmed`, `pressed_1`, or `digit=1` | `CONFIRMED` | Creates deduplicated Follow-up Lead (interest only, not payment) |
| `rejected`, `pressed_2`, or `digit=2` | `CANCELLED` | Cancels interest for current campaign; never retried |
| `No Response`, `timeout`, `ivr_timeout` | `NO_RESPONSE` | Answered call with no keypad input |
| `NOANSWER`, `unanswered` | `NO_ANSWER` | Retry-eligible when enabled |
| `BUSY`, `user_busy` | `BUSY` | Retry-eligible when enabled |
| `FAILED`, `congestion` | `FAILED` | Retry-eligible when enabled |
| `CANCELLED` (carrier, no digit 2) | `CARRIER_CANCELLED` | Distinct from student Press 2 |
| `pressed_0` or unsupported digit (`3`–`9`, `*`, `#`) | `INVALID_INPUT` | Answered call with unsupported keypress |
| `completed` (one-way broadcast) | `BROADCAST_COMPLETED` | Never confused with `CONFIRMED` |
| Conflicting values (e.g. `confirmed` + `digit=2`) or unknown | `REQUIRES_REVIEW` | Flagged for admin inspection |

## Log Redaction Guidance (Nginx / Apache)
Because live ePBX GET callbacks include `token=...` in the query string, mask `token` in web server access logs (see `docs/DEPLOYMENT.md` for the Nginx `$request_uri` map rule). Inside Laravel, `WebhookProcessingService` always stores `token: "[REDACTED]"` in `webhook_events.payload_redacted`.
