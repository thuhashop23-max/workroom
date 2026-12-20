# NexCall AI — AI-Powered Voice Marketing & Student Campaign Management System

Internal voice marketing automation and student follow-up CRM platform built for **NovoNex**. Administrators manage Bangladeshi student rosters, organize groups, author Bangla & English AI Text-to-Speech scripts, launch queue-driven outbound IVR voice campaigns via **ePBX Bangladesh (REST API v1)**, capture DTMF keypad responses (`1` = Confirmed Interest, `2` = Cancelled) via signed webhooks, and track interested leads in a dedicated Follow-up CRM.

> **Important**: A Press `1` confirmation records **student interest**, not payment or confirmed course enrollment. The default mode is **MOCK** so you can test the entire platform safely without external credentials or billable calls.

---

## Technology Stack

- **Backend**: Laravel 12 (PHP 8.2 / 8.3+), Sanctum Auth, Eloquent ORM, Database Queue, Task Scheduler, Laravel Excel (`maatwebsite/excel`), PHPUnit 11
- **Frontend**: React 18, Vite 6, Tailwind CSS 3, React Router 6, Axios, TanStack Query 5, Recharts, Lucide React, React Hook Form + Zod, Vitest, Playwright
- **Database**: MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`) — 25+ normalized tables
- **Telephony Provider**: Official ePBX API (`https://epbx.bd/api/v1`) with strict **Mock** / **Live** isolation

---

## Project Structure

```text
nexcall-ai/
├── backend/              # Laravel REST API, Queue Jobs, Services, Migrations, PHPUnit Tests
├── frontend/             # React + Vite Admin Dashboard, Vitest & Playwright E2E Tests
├── docs/                 # Architecture, DB Design, ER Diagram, API/OpenAPI, ePBX, Webhook, Queue, Security, Deployment, Testing
├── IMPLEMENTATION_CHECKLIST.md
└── README.md
```

---

## Local Development Setup (Windows / macOS / XAMPP)

### Prerequisites
- PHP 8.2 or 8.3+ (`pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`, `xml`, `gd` recommended for XLSX)
- Composer 2.x
- Node.js 20+ & npm
- MySQL 8.0+ (or XAMPP MySQL)
- Git

### 1. Backend Setup
```bash
cd nexcall-ai/backend
composer install
cp .env.example .env
php artisan key:generate
```

Configure MySQL credentials in `backend/.env` (for XAMPP default: `DB_HOST=127.0.0.1`, `DB_DATABASE=nexcall`, `DB_USERNAME=root`, `DB_PASSWORD=`). Create the `nexcall` database in phpMyAdmin or MySQL CLI, then run:

```bash
php artisan migrate --seed
```

Optional: Load synthetic **Mock Mode** demo students, groups, and a sample campaign:
```bash
php artisan db:seed --class=DemoMockDataSeeder
```

Start the API server, queue worker, and task scheduler (3 terminals):
```bash
php artisan serve
php artisan queue:work --sleep=3 --tries=1
php artisan schedule:work
```

> **Development-Only Seeded Accounts** (`APP_ENV=local` only; never seeded in production):
> - Super Admin: `admin@novonex.local` / `NexCall@Dev2026!`
> - Campaign Manager: `manager@novonex.local` / `NexCall@Dev2026!`
> - Follow-up Agent: `agent@novonex.local` / `NexCall@Dev2026!`
> - Viewer (masked phones): `viewer@novonex.local` / `NexCall@Dev2026!`
>
> For production admin creation, use:
> ```bash
> php artisan nexcall:create-admin
> ```

### 2. Frontend Setup
```bash
cd nexcall-ai/frontend
cp .env.example .env
npm install
npm run dev
```

Access the application:
- **Frontend Dashboard**: `http://localhost:5173`
- **Backend API**: `http://localhost:8000/api`
- **Health Check**: `http://localhost:8000/api/health`

### 3. Testing Live Webhooks Locally
ePBX cannot reach `localhost`. To test real provider webhooks locally, expose port `8000` with an approved HTTPS tunnel (e.g., Cloudflare Tunnel or ngrok), set the tunnel HTTPS URL in **Administration → ePBX Integration → Public Webhook Base URL**, verify connection, and run an authorized test call first.

---

## Documentation Index

- [System Architecture](docs/ARCHITECTURE.md)
- [Database Design](docs/DATABASE_DESIGN.md)
- [Entity Relationship Diagram](docs/ER_DIAGRAM.md)
- [API Documentation](docs/API_DOCUMENTATION.md) ([OpenAPI 3.0 Spec](docs/openapi.yaml) • [Postman Collection](docs/postman_collection.json))
- [ePBX API Integration](docs/EPBX_INTEGRATION.md)
- [Webhook Security & Flow](docs/WEBHOOK_FLOW.md)
- [Queue & Retry System](docs/QUEUE_SYSTEM.md)
- [Security & Marketing Safeguards](docs/SECURITY.md)
- [Production Deployment (Hostinger / VPS)](docs/DEPLOYMENT.md)
- [Testing & Troubleshooting Guide](docs/TESTING.md)
- [Implementation Checklist](IMPLEMENTATION_CHECKLIST.md)
