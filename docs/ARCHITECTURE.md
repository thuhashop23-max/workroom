# NexCall AI — System Architecture

## 1. High-Level Overview

**NexCall AI** is NovoNex's internal AI voice marketing automation and student follow-up CRM platform. It separates a **Laravel 11 REST API + Queue Worker** backend from a **React + Vite** administrative SPA, backed by **MySQL** and integrated with the **ePBX Bangladesh REST API (v1)** via an abstracted telephony provider layer supporting isolated **Mock** and **Live** modes.

```mermaid
flowchart LR
    subgraph Client["Admin Browser (React + Vite SPA)"]
        UI["Dashboard / CRM / Campaign Wizard"]
        TQ["TanStack Query + Axios (Sanctum)"]
    end

    subgraph Backend["Laravel 11 Application"]
        API["REST API Controllers + Form Requests + Policies"]
        SVC["Domain Services (Campaign, Student, Script, Webhook, Analytics)"]
        Q["Laravel Queue Worker (MySQL / Redis)"]
        SCH["Laravel Task Scheduler"]
        PROV["TelephonyProviderFactory"]
        MOCK["MockEpBxService (Default)"]
        LIVE["EpBxService (Official v1)"]
    end

    subgraph Storage["Data Layer"]
        DB[("MySQL 8+ (25+ Tables)")]
        FS["Local / Private Storage (Imports, Exports, Error Reports)"]
    end

    subgraph External["External Telephony"]
        EPBX["ePBX API (https://epbx.bd/api/v1)"]
        PHONE["Student Mobile Handset (DTMF 1 / 2)"]
    end

    UI --> TQ --> API
    API --> SVC
    SVC --> DB
    SVC --> FS
    SVC --> Q
    SCH --> Q
    Q --> PROV
    PROV -->|EPBX_MODE=mock| MOCK
    PROV -->|EPBX_MODE=live| LIVE
    MOCK -->|Simulated signed webhook| API
    LIVE -->|POST /calls/verify| EPBX
    EPBX -->|Outbound Voice + IVR| PHONE
    PHONE -->|Keypad 1 or 2| EPBX
    EPBX -->|GET/POST /api/webhooks/epbx| API
```

## 2. Layered Backend Design

| Layer | Directory | Responsibility |
| --- | --- | --- |
| HTTP Controllers | `app/Http/Controllers/Api/` | Thin request orchestration, authorization checks, returning API Resources |
| Form Requests | `app/Http/Requests/` | Strict input validation, Bangladeshi phone normalization, allowed enums |
| Middleware | `app/Http/Middleware/` | Permission enforcement, active user checks, security headers |
| Policies | `app/Policies/` | Fine-grained model-level RBAC (`super_admin`, `campaign_manager`, `follow_up_agent`, `viewer`) |
| API Resources | `app/Http/Resources/` | Consistent JSON envelope, Viewer phone masking, secret omission |
| Services | `app/Services/` | Business logic (`StudentService`, `ImportService`, `CampaignService`, `ScriptTemplateService`, `Telephony/*`, `WebhookProcessingService`, `AnalyticsService`, `FollowUpService`, `ActivityLogService`) |
| Repositories | `app/Repositories/` | Complex query builders for analytics, filtering, and reporting |
| Jobs | `app/Jobs/` | Asynchronous campaign batching, single-attempt calling, chunked imports, mock callbacks |
| Enums | `app/Enums/` | Centralized state machines for CampaignStatus, CallOutcome, FollowUpStatus, ConsentStatus, UserRole |

## 3. Campaign Lifecycle State Machine

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> scheduled : Schedule Campaign
    draft --> running : Launch Now (Snapshot Taken)
    scheduled --> running : Scheduler Trigger (Window Open)
    scheduled --> paused : Pause Before Start
    running --> paused : Admin Pause / Budget Cap Reached
    paused --> running : Admin Resume
    running --> stopped : Admin Stop Future Calls
    paused --> stopped : Admin Stop Future Calls
    scheduled --> stopped : Admin Cancel Schedule
    running --> completed : All Recipients Terminal
    running --> failed : Fatal Configuration / Provider Failure
    stopped --> [*]
    completed --> [*]
```

> **Important**: Pausing or stopping a campaign immediately prevents new calls from being queued or dispatched. It does not claim to terminate calls already handed off to the external carrier.

## 4. Outbound Call & Webhook Data Flow

```mermaid
sequenceDiagram
    participant Admin
    participant API as Laravel API
    participant DB as MySQL
    participant Worker as Queue Worker
    participant ePBX as ePBX API / Mock
    participant Webhook as /api/webhooks/epbx

    Admin->>API: POST /api/campaigns/{id}/launch
    API->>DB: Snapshot eligible deduplicated recipients
    API->>Worker: Enqueue DispatchCampaignBatchJob
    Worker->>DB: Lock recipient, verify status, consent, suppression, budget
    Worker->>DB: Create CallAttempt (UUID + hashed callback token)
    Worker->>ePBX: POST /api/v1/calls/verify (with attempt_id & raw token in webhook_url)
    ePBX-->>Worker: 200 OK (provider_call_id) -> status=submitted
    Note over ePBX: Student answers & presses 1 or 2
    ePBX->>Webhook: GET/POST /api/webhooks/epbx?attempt_id=UUID&token=...&phone=...&status=...&digit=...
    Webhook->>DB: Validate token hash + phone, lock attempt & recipient
    Webhook->>DB: Normalize outcome, update attempt & recipient
    alt Outcome == CONFIRMED (Digit 1)
        Webhook->>DB: Upsert deduplicated FollowUpTask (status=new_lead)
    else Outcome retry-eligible & retries remaining
        Webhook->>Worker: Schedule delayed retry ProcessCallAttemptJob
    end
```

## 5. Strict Separation of Mock and Live Modes

- Every `campaigns` row and `call_attempts` row records its execution `mode` (`mock` or `live`).
- Dashboard statistics, campaign analytics, and wallet snapshots filter by mode or clearly partition simulated data so mock records can never contaminate live production metrics.
- Live failures (401, 429, 5xx, timeout) **never** fall back to mock success.
- Ambiguous HTTP timeouts mark the `call_attempts` row as `reconciliation_required = true` rather than blindly retrying and risking duplicate live calls.

## 6. Frontend Architecture

- **React 18+ + Vite + Tailwind CSS + Custom CSS3**
- **AuthContext**: Handles Sanctum session/token lifecycle, role & permission helpers, and theme state (Light/Dark).
- **TanStack Query**: Automatic background polling for live campaign progress, dashboard KPIs, and queue health.
- **Role-Gated Routing & Navigation**: Mirrors backend policies so unauthorized sections are hidden in the UI while backend middleware enforces all access controls.
