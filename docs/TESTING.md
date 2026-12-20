# NexCall AI — Testing & Troubleshooting Guide

## 1. Automated Test Suites (100% Network-Isolated)

No automated test ever places a real billable call. All backend, frontend, and end-to-end tests execute against `MockEpBxService` or Laravel `Http::fake()`.

### Backend PHPUnit Suite
```bash
cd nexcall-ai/backend
php artisan test
```
Covers:
- `DatabaseSchemaTest`: Verifies all 25+ tables and all seeders.
- `AuthAndRbacTest`: Login, `/me`, logout, login rate limiting (429), backend RBAC enforcement across all 4 roles, and Viewer phone masking.
- `StudentAndImportTest`: BD phone normalization (`+880`, `880`, `01`, Bangla digits), spreadsheet formula sanitization, duplicate detection, suppression list, chunked CSV import validation, missing consent marked `pending`, downloadable error report, and student groups.
- `CampaignAndQueueTest`: Multi-group deduplication, audience snapshot immutability, explicit launch confirmation, paused campaign call blocking, and budget safety cap auto-pause.
- `EpbxIntegrationTest`: SSRF host allowlist, encrypted token non-leakage, live 401 auth failure auto-pause (no mock fallback), live 429 rate-limit re-queue, and live connection timeout -> `reconciliation_required` (no blind retry).
- `WebhookEngineTest`: Invalid token (401), phone mismatch (422), GET & POST callbacks, Press 1 (`CONFIRMED`) + deduplicated `FollowUpTask`, Press 2 (`CANCELLED`) vs carrier `CANCELLED` (`CARRIER_CANCELLED`), duplicate idempotency, delayed/out-of-order protection, finite retry limits, and exact analytics formulas.

### Frontend Vitest + React Testing Library Suite
```bash
cd nexcall-ai/frontend
npm test
```

### Playwright 14-Step End-to-End Test (Mock Mode)
Start the local backend (`php artisan serve`, `QUEUE_CONNECTION=sync` or `php artisan queue:work`) and frontend (`npm run dev`), then run:
```bash
cd nexcall-ai/frontend
npx playwright test
```

---

## 2. Troubleshooting Guide

| Symptom | Likely Cause | Resolution |
| --- | --- | --- |
| **Database connection errors** | MySQL service stopped (XAMPP) or wrong `.env` credentials | Start MySQL in XAMPP, verify `DB_HOST=127.0.0.1`, `DB_DATABASE=nexcall`, run `php artisan config:clear`. |
| **React API connection errors** | Backend server not running on port `8000` or wrong `VITE_API_BASE_URL` | Run `php artisan serve` and verify `frontend/.env` points to `http://localhost:8000/api` (or use Vite proxy `/api`). |
| **Authentication / 401 / CSRF errors** | Mismatched `SANCTUM_STATEFUL_DOMAINS` / `CORS_ALLOWED_ORIGINS` or expired token | Check `backend/.env` matches frontend origin, clear browser storage, and sign in again. |
| **Invalid ePBX token (401/403)** | Expired or mistyped tenant Bearer token | Go to **ePBX Integration**, paste the rotated token from your ePBX Developer Settings, Save, and click **Test Connection**. |
| **Webhook not receiving callbacks** | `EPBX_WEBHOOK_BASE_URL` points to `localhost` or firewall blocks GET/POST | ePBX cannot call `localhost`. Use a public HTTPS domain (`https://nexcall.novonex.tech`) or an HTTPS tunnel locally. Check **Webhook Monitor** for rejected requests. |
| **Incorrect public callback URL** | Missing `https://` or trailing path mismatch | Set Webhook Base URL to `https://your-domain.com` (NexCall appends `/api/webhooks/epbx?attempt_id=...&token=...`). |
| **Queue worker not running** | `php artisan queue:work` or Supervisor stopped | Check Dashboard **Pending Jobs** count. Start `php artisan queue:work --tries=1` or `supervisorctl restart nexcall-worker:*`. |
| **Campaign stuck in `running` state** | Submitted attempts never received webhooks or worker crashed | Run `php artisan calls:detect-stale`, inspect Call History for `stale` / `reconciliation_required`, and click **Sync ePBX CDR**. |
| **Duplicate callbacks** | Provider retried webhook delivery | Handled automatically and idempotently (`processing_status=duplicate`). Verify in Webhook Monitor; recipient and follow-up counts remain unaffected. |
| **Insufficient balance** | Global or SIP trunk wallet depleted | Check **Wallet & Usage**, top up ePBX wallet, click **Sync Balances Now**, and resume paused campaigns. |
| **Unexpected call outcomes (`REQUIRES_REVIEW` or `CARRIER_CANCELLED`)** | Provider sent conflicting status+digit or carrier dropped call before IVR | Inspect the Call Attempt Trace modal in Call History to view redacted raw status & digit values. |
