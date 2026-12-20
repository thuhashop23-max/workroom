# NexCall AI — Database Design

## 1. Design Principles

- **Database Engine**: MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`) for full Bangla Unicode support (`আসসালামু আলাইকুম...`) and ACID transactions with row-level locking (`SELECT ... FOR UPDATE`).
- **Timestamps**: Stored consistently and rendered in `Asia/Dhaka` (`UTC+06:00`).
- **Currency Precision**: All financial/balance/cost columns use `DECIMAL(12,4)` or `DECIMAL(10,4)` — never floating-point types.
- **Phone Normalization**: Bangladeshi mobile numbers are stored strictly as 11-character strings (`01XXXXXXXXX`) after stripping `+880` / `880` / whitespace / hyphens.
- **Audience Snapshots**: Launching a campaign snapshots eligible recipients into `campaign_recipients` (`student_name_snapshot`, `normalized_phone`, `student_meta_snapshot`, `resolved_script`) so later group edits never mutate running or historical campaigns.
- **Immutable Audit Trails**: Consent transitions are logged in `student_consents`, call attempts are never overwritten (each retry creates a new `call_attempts` row with unique `(campaign_recipient_id, attempt_number)`), and webhook callbacks are logged in `webhook_events`.

## 2. Table Inventory (25+ Normalized Tables)

| # | Table | Purpose | Key Constraints & Indexes |
| --- | --- | --- | --- |
| 1 | `users` | Admin & staff accounts | Unique `email`, index `(is_active, archived_at)` |
| 2 | `roles` | RBAC roles (`super_admin`, `campaign_manager`, `follow_up_agent`, `viewer`) | Unique `name` |
| 3 | `permissions` | Granular backend authorization abilities | Unique `name`, index `group` |
| 4 | `role_user` | Many-to-many User ↔ Role pivot | Unique `(role_id, user_id)` |
| 5 | `permission_role` | Many-to-many Permission ↔ Role pivot | Unique `(permission_id, role_id)` |
| 6 | `students` | Student CRM master records | Unique `mobile_number`, indexes on `university`, `department`, `batch`, `interested_course`, `consent_status`, `archived_at` |
| 7 | `student_groups` | Reusable audience segments | Unique `slug`, index `archived_at` |
| 8 | `student_group_members` | Many-to-many Student ↔ Group pivot | Unique `(student_group_id, student_id)` |
| 9 | `student_consents` | Immutable consent verification & revocation history | FK `student_id`, index `(student_id, recorded_at)` |
| 10 | `suppression_list` | Global do-not-call list | Unique `phone_number`, index `(scope, suppressed_at)` |
| 11 | `import_batches` | CSV/XLSX import wizard preview, stats, and async processing | Unique `batch_uuid`, index `status` |
| 12 | `voice_templates` | Reusable Bangla & English TTS / audio templates | Indexes `language`, `campaign_type` |
| 13 | `campaigns` | Campaign config, schedule, limits, mode (`mock`/`live`), status | Indexes `(status, scheduled_at)`, `(execution_mode, status)` |
| 14 | `campaign_recipients` | Deduplicated audience snapshot per campaign | Unique `(campaign_id, normalized_phone)`, indexes `(campaign_id, status)`, `(campaign_id, final_outcome)` |
| 15 | `call_attempts` | Individual outbound call attempts & provider tracking | Unique `attempt_uuid`, unique `(campaign_recipient_id, attempt_number)`, index `reconciliation_required` |
| 16 | `webhook_events` | Redacted ePBX webhook audit log & deduplication tracking | Indexes `attempt_uuid_received`, `processing_status`, `is_duplicate`, `received_at` |
| 17 | `follow_up_tasks` | Interested student CRM leads (auto-created on Press 1) | Unique `(campaign_id, student_id)`, index `(assigned_to, status)` |
| 18 | `follow_up_notes` | Staff call/follow-up notes timeline | Index `(follow_up_task_id, created_at)` |
| 19 | `integration_settings` | Encrypted ePBX API config, mode, limits, health metadata | Unique `provider` |
| 20 | `system_settings` | Organization, calling window, retention & privacy settings | Unique `key`, index `group` |
| 21 | `activity_logs` | Security & admin audit trail | Indexes `action`, `(subject_type, subject_id)`, `created_at` |
| 22 | `balance_snapshots` | Historical ePBX global & IP balance sync snapshots | Indexes `mode`, `fetched_at` |
| 23 | `jobs` | Laravel database queue jobs | Standard Laravel index |
| 24 | `failed_jobs` | Laravel failed queue jobs | Unique `uuid` |
| 25 | `personal_access_tokens` | Laravel Sanctum API tokens & active sessions | Unique `token` |

## 3. Attempt State Machine

```mermaid
stateDiagram-v2
    [*] --> queued
    queued --> submitting : Worker acquires DB lock
    submitting --> submitted : ePBX HTTP 2xx Accepted
    submitting --> failed : Provider 4xx/5xx or non-timeout failure
    submitting --> reconciliation_required : HTTP Timeout / Ambiguous response
    submitted --> completed : Valid Webhook Outcome Received
    submitted --> stale : Exceeds stale threshold without callback
    reconciliation_required --> completed : Late Webhook or CDR Match
    stale --> completed : Late Webhook or CDR Match
```
