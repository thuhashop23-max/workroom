# NexCall AI — Security, Privacy & Marketing Safeguards

## 1. Application Security Controls
- **Authentication**: Laravel Sanctum token & stateful SPA authentication, `bcrypt` (12 rounds), login rate limiting (5 failures/min per email+IP), active account middleware (`EnsureUserIsActive`), and self-service session revocation. No public registration endpoint exists.
- **Backend RBAC Enforcement**: Every API route is gated by `permission:*` middleware (`EnsureUserHasPermission`). Frontend sidebar hiding never substitutes for backend checks.
- **Viewer Data Minimization**: The `VIEWER` role receives masked Bangladeshi mobile numbers (`017****5678`) across Students, Calls, Recipients, Dashboard, and Exports.
- **Zero Credential Exposure**: The ePBX tenant API token is stored encrypted at rest using Laravel `Crypt::encryptString` (`APP_KEY` AES-256-CBC), masked (`••••••••••••1234`) in responses, redacted in `activity_logs` and `webhook_events`, and never placed in React code, `VITE_*` variables, or Git commits.
- **SSRF Protection**: `EpBxService::validateBaseUrl()` requires HTTPS and restricts ePBX hostnames to `EPBX_ALLOWED_HOSTS` (`epbx.bd`, `www.epbx.bd`, `api.epbx.bd`, `sandbox.epbx.bd`). Prerecorded `custom_audio_url` also rejects non-HTTPS and localhost targets.
- **Webhook Cryptographic Verification**: Each `CallAttempt` generates a 48-hex-character random callback token (`bin2hex(random_bytes(24))`) stored solely as a SHA-256 hash (`callback_token_hash`), verified in constant time (`hash_equals`) alongside normalized phone matching and optional HMAC signatures.
- **Spreadsheet Formula Injection Protection**: All CSV & XLSX exports (including import error reports) neutralize cells starting with `=`, `+`, `-`, `@`, `\t`, or `\r` via `PhoneNormalizer::sanitizeSpreadsheetCell()`.
- **HTTP Security Headers**: `SecurityHeaders` middleware injects `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, and `Permissions-Policy`.

## 2. EdTech & Telecom Marketing Compliance Safeguards
- **Verified Consent Required**: Importing a phone number never grants marketing permission. Missing consent rows default to `pending` (ineligible for promotional calls until explicitly verified).
- **Immutable Consent Audit**: Every consent status change appends a row to `student_consents` with source, actor, and timestamp. Merging duplicates preserves any prior revocation.
- **Global Suppression List**: Any phone number in `suppression_list` is blocked at audience estimation, campaign snapshot, initial dispatch, and every retry.
- **Campaign-Specific Opt-Out (Press 2)**: Pressing `2` marks the student `CANCELLED` for that campaign and blocks retries. Global opt-outs are honored via Suppression List.
- **Calling Window & Automated Disclosure**: Every voice template identifies **NovoNex** and states that the call is automated. Outbound calls respect `Asia/Dhaka` calling hours (`09:00`–`21:00` default).
- **Minors Safeguard**: Scripts remain non-sensitive, purely educational, and require verified permission before dialing. Always verify current Bangladesh telecom / BTRC promotional calling regulations prior to live bulk deployment.
