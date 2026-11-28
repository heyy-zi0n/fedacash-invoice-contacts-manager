# Environment Configuration
## Mini Invoice & Contacts Manager

## 1. Purpose

This document defines the environment variables needed to run the Laravel API locally. Commit `.env.example` with safe placeholders; never commit the real `.env`.

## 2. Required Laravel variables

The exact values depend on the developer's local machine. Do not copy real passwords into this document.

```dotenv
APP_NAME="Invoice & Contacts Manager"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

LOG_CHANNEL=stack
LOG_LEVEL=debug

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=fedacash_invoice_manager
DB_USERNAME=fedacash_app
DB_PASSWORD=replace_with_local_database_password

CACHE_STORE=file
FILESYSTEM_DISK=public
```

Laravel version may use `CACHE_DRIVER` instead of `CACHE_STORE`; follow the selected Laravel version's generated configuration and do not define conflicting variables.

## 3. Frontend configuration

The static frontend centralizes API configuration and HTTP requests in `public/app/js/api.js`.

For the recommended same-origin local setup:

```javascript
export const API_BASE_URL = '/api/v1';
```

If a separate local origin is genuinely required, configure the API base URL explicitly and configure Laravel CORS for that exact origin. Frontend configuration must never contain database passwords, application keys or other server secrets.

## 4. Storage configuration

- Use Laravel's `public` filesystem disk.
- Store company logo and contact images under controlled subdirectories, e.g. `company/` and `contacts/`.
- Create the public symlink with `php artisan storage:link`.
- Do not commit uploaded files.
- The application must validate uploads before writing to storage.

## 5. Local setup commands

Setup sequence for local execution:

```bash
composer install
cp .env.example .env
php artisan key:generate
# Create the MySQL database (fedacash_invoice_manager) and least-privilege application user first.
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

- Serve the static frontend from the Laravel public directory at `http://127.0.0.1:8000/app/` (`/` redirects to `/app/`) and use `/api/v1` for API calls.
- The compiled Tailwind CSS bundle (`public/app/assets/css/app.css`) is committed to the repository, so Node.js/npm is not required merely to run the application. To rebuild CSS after styling changes, run `npm install && npm run build:css`.
- To manually rotate cached contact and invoice listings, run `php artisan app:cache-clear`.

## 6. Git and secret handling

`.gitignore` must exclude at minimum:

```gitignore
.env
.env.*
!.env.example
/vendor/
/node_modules/
/public/storage
/storage/app/public/*
!/storage/app/public/.gitignore
/storage/framework/cache/*
/storage/framework/sessions/*
/storage/framework/views/*
/storage/logs/*
```

Review the final ignore rules against Laravel's generated `.gitignore` so required framework files are not accidentally ignored.

## 7. Environment safety

- Local assessment: `APP_DEBUG=true` is acceptable only on the developer's machine.
- Any shared or production environment: `APP_DEBUG=false`, strong unique credentials and HTTPS.
- Never expose `.env` through the web server.
- Do not record environment values or secrets in the optional screen recording.
