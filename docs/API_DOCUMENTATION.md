# NexCall AI — Application REST API Documentation

> **Note**: These routes are **NexCall AI's own application REST API** (`/api/*`), not external ePBX provider endpoints. See [EPBX_INTEGRATION.md](EPBX_INTEGRATION.md) for the official ePBX v1 provider API.
>
> Machine-readable specs: [`docs/openapi.yaml`](openapi.yaml) and [`docs/postman_collection.json`](postman_collection.json).

## Authentication & Response Format

All protected routes require `Authorization: Bearer <sanctum_token>` (or same-origin Sanctum stateful session cookie).

Standard JSON envelope:
```json
{
  "success": true,
  "message": "Optional status message",
  "data": {},
  "meta": { "current_page": 1, "last_page": 5, "total": 100 }
}
```

Validation errors (`422`), authorization failures (`403`), and unauthenticated requests (`401`) return:
```json
{
  "success": false,
  "message": "Human readable explanation",
  "errors": { "field": ["Error detail"] }
}
```

## Endpoints Overview

### Auth & Sessions
| Method | Route | Permission | Description |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | Public (rate limited) | Authenticate admin & issue Sanctum token |
| POST | `/api/auth/forgot-password` | Public (rate limited) | Request reset email if mail configured |
| POST | `/api/auth/logout` | Authenticated | Revoke current token |
| GET | `/api/auth/me` | Authenticated | Current user, roles, permissions, ePBX mode |
| POST | `/api/auth/change-password` | Authenticated | Change password & optionally revoke other sessions |
| GET | `/api/auth/sessions` | Authenticated | List active Sanctum sessions |
| DELETE | `/api/auth/sessions/{tokenId}` | Authenticated | Revoke a session |

### Dashboard & Analytics
| Method | Route | Permission | Description |
| --- | --- | --- | --- |
| GET | `/api/dashboard/stats` | `dashboard.view` | Summary KPIs, 5 charts, queue/integration health (`?range=today|7d|30d|custom`) |
| GET | `/api/dashboard/activity` | `dashboard.view` | Recent campaigns, recent calls, follow-up queue |
| GET | `/api/analytics/overview` | `analytics.view` | Overall + per-campaign analytics with exact denominators |
| GET | `/api/reports/export` | `reports.export` | Export `confirmed`, `cancelled`, `no_answer`, `followup`, or `all` as CSV/XLSX |

### Students, Imports, Groups & Suppression
| Method | Route | Permission | Description |
| --- | --- | --- | --- |
| GET/POST | `/api/students` | `students.view` / `students.manage` | List/filter students (masked for Viewer) or create normalized student |
| GET/PUT/DELETE | `/api/students/{id}` | `students.view` / `students.manage` | Student profile + history, update, or archive |
| POST | `/api/students/bulk-archive` | `students.manage` | Archive selected students |
| POST | `/api/students/{id}/merge` | `students.manage` | Safe merge preserving consent revocations |
| GET | `/api/students/export` | `reports.export` | Export CSV/XLSX (formula-injection protected) |
| POST | `/api/imports/students/preview` | `students.import` | Upload CSV/XLSX, preview & validate rows |
| POST | `/api/imports/{id}/revalidate` | `students.import` | Revalidate custom column mapping |
| POST | `/api/imports/students/confirm` | `students.import` | Confirm duplicate strategy & enqueue chunked import |
| GET | `/api/imports/{id}` | `students.import` | Poll import batch status & counts |
| GET | `/api/imports/{id}/errors` | `students.import` | Download formula-safe CSV error report |
| GET | `/api/imports/sample-template` | `students.import` | Download sample CSV import template |
| GET/POST | `/api/groups` | `groups.view` / `groups.manage` | List or create student groups |
| GET/PUT/DELETE | `/api/groups/{id}` | `groups.view` / `groups.manage` | Group detail, edit, or archive |
| POST/DELETE | `/api/groups/{id}/members` | `groups.manage` | Add or remove students from group |
| GET/POST/DELETE | `/api/suppression` | `suppression.view` / `suppression.manage` | Global do-not-call list |

### Voice Templates, Campaigns & Call History
| Method | Route | Permission | Description |
| --- | --- | --- | --- |
| GET/POST/PUT/DELETE | `/api/voice-templates` | `templates.view` / `templates.manage` | Manage Bangla & English AI TTS templates |
| POST | `/api/voice-templates/preview` | `templates.view` | Validate & resolve `{{variables}}` for a sample student |
| GET/POST/GET/PUT/DELETE | `/api/campaigns` | `campaigns.view` / `campaigns.manage` | Campaign CRUD & draft updates |
| POST | `/api/campaigns/estimate-audience` | `campaigns.manage` | Real-time eligible/excluded count & cost estimate |
| POST | `/api/campaigns/{id}/test-call` | `campaigns.test_call` | Explicitly authorized test call |
| POST | `/api/campaigns/{id}/launch` | `campaigns.control` | Snapshot audience & launch/schedule (requires `confirm_launch: true`) |
| POST | `/api/campaigns/{id}/pause` | `campaigns.control` | Pause future call dispatches |
| POST | `/api/campaigns/{id}/resume` | `campaigns.control` | Resume paused campaign |
| POST | `/api/campaigns/{id}/stop` | `campaigns.control` | Stop future calls permanently |
| POST | `/api/campaigns/{id}/duplicate` | `campaigns.manage` | Clone campaign as draft |
| GET | `/api/campaigns/{id}/analytics` | `campaigns.view` | Campaign metrics & outcome breakdown |
| GET | `/api/campaigns/{id}/recipients` | `campaigns.view` | Paginated audience snapshot recipients |
| GET | `/api/campaigns/{id}/export` | `reports.export` | Export `all`, `confirmed`, `cancelled`, `no_answer` CSV/XLSX |
| GET | `/api/calls` & `/api/calls/{id}` | `calls.view` | Call attempt history & webhook trace |
| POST | `/api/calls/reconcile-cdr` | `calls.reconcile` | Reconcile stale/uncertain calls with ePBX CDR |

### Follow-up CRM, ePBX Integration, Wallet, Team & Settings
| Method | Route | Permission | Description |
| --- | --- | --- | --- |
| GET/POST/PUT | `/api/follow-ups` | `followups.view` / `followups.manage` | Manage interested student leads |
| POST | `/api/follow-ups/{id}/notes` | `followups.manage` | Append staff note |
| GET | `/api/follow-ups/workload` | `followups.view` | Agent workload summary |
| GET/PUT | `/api/integrations/epbx` | `integrations.manage` | Read (masked) & update encrypted ePBX settings |
| POST | `/api/integrations/epbx/test` | `integrations.manage` | Verify ePBX API connectivity |
| GET | `/api/integrations/epbx/balance` | `wallet.view` | Refresh global & IP balances |
| GET | `/api/webhooks/events` | `integrations.manage` | Incoming webhook event monitor |
| GET/POST | `/api/webhooks/epbx` | Public (token-hash validated) | Live & mock ePBX callback receiver |
| GET | `/api/wallet/usage` | `wallet.view` | Balances, actual vs estimated charges, history |
| GET/POST/PUT/DELETE | `/api/team` | `users.manage` | Team & role management |
| GET | `/api/activity-logs` | `activity_logs.view` | Security & admin audit logs |
| GET/PUT | `/api/settings` | `settings.manage` | Organization & compliance settings |
