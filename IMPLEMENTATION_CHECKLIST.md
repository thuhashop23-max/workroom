# NexCall AI — Implementation Checklist

Track progress across all 11 implementation phases and acceptance criteria.

## Phase 1: Architecture, Laravel, React, Database & Core Docs
- [x] Initialize repository, `.gitignore`, and folder structure (`backend/`, `frontend/`, `docs/`)
- [x] Install Laravel 12 backend with Sanctum and Laravel Excel (`maatwebsite/excel`)
- [x] Configure `config/epbx.php`, `config/nexcall.php`, `.env.example`, and `Asia/Dhaka` timezone
- [x] Install React + Vite + Tailwind CSS + React Router + Axios + TanStack Query + Recharts + Lucide + React Hook Form + Zod
- [x] Create all 25+ normalized MySQL migrations with foreign keys, unique constraints, and indexes
- [x] Create database seeders (roles, permissions, dev admin setup, sample voice templates, demo mock dataset)
- [x] Author initial architecture and database design docs

## Phase 2: Authentication, RBAC & Application Layouts
- [ ] Implement Sanctum authentication (`/api/auth/login`, `/logout`, `/me`, password change, forgot password, session management)
- [ ] Implement login rate limiting and RBAC (`super_admin`, `campaign_manager`, `follow_up_agent`, `viewer`)
- [ ] Implement backend Policies, permission middleware, and Viewer phone-masking in API Resources
- [ ] Build collapsible sidebar layout, topbar, theme switcher (light/dark), Inter + Hind Siliguri typography, and role-gated navigation
- [ ] Build Login and Forgot Password pages

## Phase 3: Student CRM, Excel/CSV Import, Consent & Groups
- [ ] Implement Bangladeshi phone normalizer (`+880`/`880`/`01` -> `01XXXXXXXXX`) and duplicate detection
- [ ] Implement Student CRUD, archiving, bulk archive, search/filters, safe duplicate merge, and student profile view
- [ ] Implement immutable `student_consents` audit log and global `suppression_list` enforcement
- [ ] Build 8-step CSV/XLSX Import Wizard with chunked background processing, downloadable template, and formula-safe error reports
- [ ] Implement Student Groups CRUD, multi-group membership, bulk assignment, export, and campaign launch shortcut

## Phase 4: Voice Templates & Campaign Creation Wizard
- [ ] Implement Voice Template CRUD (Bangla & English), variable validation/preview, character counter, and `custom_audio_url` validation
- [ ] Implement backend `ScriptTemplateService` for safe variable resolution
- [ ] Build 6-step Create Campaign Wizard (Details, Audience, Voice Config, Call Settings, Preview & Test Call, Review & Launch)

## Phase 5: Campaign Lifecycle, Queue Jobs & Mock Telephony Provider
- [ ] Implement `TelephonyProviderInterface`, `TelephonyProviderFactory`, and `MockEpBxService`
- [ ] Implement campaign audience snapshot at launch and deduplication by normalized phone
- [ ] Implement `DispatchCampaignBatchJob`, `ProcessCallAttemptJob`, and `SimulateMockWebhookJob`
- [ ] Enforce calling window, rate limiting, concurrency locking, pause/resume/stop controls, and budget safety checks
- [ ] Build All Campaigns and Campaign Detail pages with live progress and actions

## Phase 6: Real ePBX Integration & Admin Settings
- [ ] Implement `EpBxService` against documented ePBX v1 endpoints (`/calls/verify`, `/calls/history`, `/balance/global`, `/balance/ip`)
- [ ] Implement SSRF host allowlist, encrypted token storage, masked display, and audit logging
- [ ] Enforce live-mode guardrails (connection test, callback URL check, authorized test call before bulk launch, never fall back to mock)
- [ ] Build ePBX Integration Settings page and Webhook Monitor

## Phase 7: Webhook Security, Outcome Mapping & Retry Engine
- [ ] Implement public `GET`/`POST /api/webhooks/epbx` with hashed per-attempt callback token & phone matching
- [ ] Implement `WebhookProcessingService` with DB transactions, `lockForUpdate`, idempotency, out-of-order protection, and exact outcome mapping
- [ ] Implement controlled Automatic Retry Engine (`NO_ANSWER`, `BUSY`, confirmed connection `FAILED`, finite max attempts, re-eligibility check)
- [ ] Implement stale call detection and scheduled campaign launcher commands

## Phase 8: Call History, Analytics & Reports
- [ ] Implement Call History API & UI with filters, CDR reconciliation (`GET /api/v1/calls/history`), and formula-safe CSV/XLSX exports
- [ ] Implement Main Dashboard real DB-driven summary cards, 5 Recharts visualizations, date filters, and health widgets
- [ ] Implement Analytics & Reports pages with exact denominator formulas and filtered exports (confirmed, cancelled, no-answer, follow-up)

## Phase 9: Follow-up CRM, Wallet, Team & Settings
- [ ] Auto-create deduplicated `follow_up_tasks` leads on Press 1 (`CONFIRMED`)
- [ ] Build Interested Students & Follow-up Tasks CRM (assignment, statuses, notes timeline, due dates, agent workload, export)
- [ ] Build Wallet & Usage page (global & IP balance sync, estimated vs actual cost, low-balance warnings)
- [ ] Build Team Members (Super Admin), Activity Logs, and System Settings pages

## Phase 10: Security Hardening, UI Polish & Automated Testing
- [ ] Run comprehensive PHPUnit backend test suite (network-isolated)
- [ ] Run Vitest + React Testing Library frontend test suite
- [ ] Run Playwright 14-step end-to-end test in mock mode
- [ ] Audit security controls (no leaked tokens, RBAC, CSRF/CORS, CSV injection protection, responsive layouts)

## Phase 11: Production Deployment & Complete Documentation
- [ ] Finalize all 12 documentation files (`README.md` + `docs/*.md`) with Mermaid diagrams and troubleshooting guide
- [ ] Generate OpenAPI 3.0 specification and Postman collection
- [ ] Verify production builds (`npm run build`), queue/scheduler/Nginx/Apache/Hostinger deployment configs
- [ ] Final verification against all acceptance criteria
