# NexCall AI — Production Deployment Guide (Hostinger / VPS)

Example production domain: **`https://nexcall.novonex.tech`**

## 1. Hosting Recommendation: Shared Hosting vs VPS

| Requirement | Hostinger Shared Hosting | Hostinger KVM VPS (Recommended) |
| --- | --- | --- |
| Laravel REST API + MySQL | Supported (PHP 8.2/8.3) | Full control |
| Persistent `queue:work` daemon | **Not supported on most shared plans** (processes killed after timeout) | **Supported via Supervisor / systemd** |
| High-throughput bulk calling | Limited to 1-min cron batches | Full continuous worker throughput + Redis upgrade |
| Access log token redaction | Limited | Full Nginx config control |

> **Recommendation**: Use a **VPS** (e.g. Ubuntu 24.04 + Nginx + PHP-FPM 8.3 + MySQL 8 + Supervisor) whenever running sustained voice campaigns. On shared hosting plans without persistent daemons, use the controlled cron queue fallback documented in Section 5 below.

## 2. Same-Origin Production Architecture (Recommended)

Deploy both the React production build (`frontend/dist`) and Laravel API (`backend/public`) under **`https://nexcall.novonex.tech`** so cookies, Sanctum CSRF, and HTTPS webhooks operate seamlessly without cross-origin friction:
- `/api/*` and `/sanctum/*` → Laravel `backend/public/index.php`
- All other paths (`/*`) → Static React SPA (`frontend/dist/index.html`)

## 3. Build & Environment Setup

### Frontend Build
```bash
cd nexcall-ai/frontend
cat > .env.production << 'EOF'
VITE_API_BASE_URL=https://nexcall.novonex.tech/api
VITE_APP_NAME="NexCall AI"
EOF
npm ci
npm run build
```

### Backend Production Setup
```bash
cd nexcall-ai/backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Key `backend/.env` production values:
```ini
APP_NAME="NexCall AI"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://nexcall.novonex.tech
APP_TIMEZONE=Asia/Dhaka

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nexcall_prod
DB_USERNAME=nexcall_user
DB_PASSWORD=STRONG_DB_PASSWORD

SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=nexcall.novonex.tech
FRONTEND_URL=https://nexcall.novonex.tech
CORS_ALLOWED_ORIGINS=https://nexcall.novonex.tech

QUEUE_CONNECTION=database
EPBX_MODE=mock
EPBX_BASE_URL=https://epbx.bd/api/v1
EPBX_WEBHOOK_BASE_URL=https://nexcall.novonex.tech
```

Run migrations (non-destructive) and provision the first Super Admin securely:
```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=DefaultSettingsSeeder --force
php artisan nexcall:create-admin
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

## 4. Nginx Configuration (with Webhook Token Masking)

```nginx
# /etc/nginx/conf.d/nexcall-log-redaction.conf
map $request_uri $redacted_request_uri {
    "~^(.*token=)[^&]+(.*)$" "${1}[REDACTED]${2}";
    default $request_uri;
}

log_format nexcall_safe '$remote_addr - $remote_user [$time_local] '
                        '"$request_method $redacted_request_uri $server_protocol" '
                        '$status $body_bytes_sent "$http_referer" "$http_user_agent"';

# /etc/nginx/sites-available/nexcall.novonex.tech
server {
    listen 443 ssl http2;
    server_name nexcall.novonex.tech;

    ssl_certificate /etc/letsencrypt/live/nexcall.novonex.tech/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/nexcall.novonex.tech/privkey.pem;

    access_log /var/log/nginx/nexcall-access.log nexcall_safe;
    error_log  /var/log/nginx/nexcall-error.log warn;

    root /var/www/nexcall-ai/frontend/dist;
    index index.html;

    location ~ ^/(api|sanctum|up) {
        root /var/www/nexcall-ai/backend/public;
        try_files $uri $uri/ /index.php?$query_string;

        location ~ \.php$ {
            include snippets/fastcgi-php.conf;
            fastcgi_pass unix:/run/php/php8.3-fpm.sock;
            fastcgi_param SCRIPT_FILENAME /var/www/nexcall-ai/backend/public/index.php;
        }
    }

    location / {
        try_files $uri $uri/ /index.html;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### Apache Alternative (`.htaccess` / VirtualHost)
Point `/api` alias to `backend/public` with `AllowOverride All` and serve `frontend/dist` with SPA fallback (`RewriteRule ^ index.html [L]`). Ensure HTTPS redirect via Let's Encrypt / Hostinger SSL.

## 5. Persistent Queue Worker (Supervisor on VPS) & Cron Fallback

### VPS Supervisor (`/etc/supervisor/conf.d/nexcall-worker.conf`)
```ini
[program:nexcall-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/nexcall-ai/backend/artisan queue:work database --sleep=3 --tries=1 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/nexcall-ai/backend/storage/logs/worker.log
stopwaitsecs=60
```

### Task Scheduler Cron (Required on ALL Plans)
```cron
* * * * * cd /var/www/nexcall-ai/backend && php artisan schedule:run >> /dev/null 2>&1
```

### Shared Hosting Cron Queue Fallback (No Persistent Worker)
If your Hostinger shared plan does not allow Supervisor:
```cron
* * * * * flock -n /tmp/nexcall-queue.lock php /home/USER/nexcall-ai/backend/artisan queue:work database --stop-when-empty --max-time=50 --tries=1 >> /dev/null 2>&1
```
**Limitations**: Up to 60-second delay between batches, lower concurrency ceiling, and strict PHP execution timeouts. Upgrade to a VPS for large campaigns.

## 6. Operations: Backups, Log Rotation, Health Checks & Safe Restart
- **Daily MySQL Backup**: `mysqldump --single-transaction -u nexcall_user -p nexcall_prod | gzip > /backups/nexcall-$(date +%F).sql.gz`
- **Log Rotation**: Configure `/etc/logrotate.d/nexcall` (`daily`, `rotate 14`, `compress`, `copytruncate`) for `backend/storage/logs/*.log`.
- **Health Check**: Monitor `GET https://nexcall.novonex.tech/api/health` (HTTP 200) and `GET /up`.
- **Zero-Duplicate Deployment Restart**:
  1. `git pull` & `composer install --no-dev` & `npm run build`
  2. `php artisan migrate --force`
  3. `php artisan config:cache && php artisan route:cache`
  4. `php artisan queue:restart` (gracefully finishes active call jobs before reloading workers)
