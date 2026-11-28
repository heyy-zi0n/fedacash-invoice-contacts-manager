# FedaCash Mini Invoice & Contacts Manager

A self-contained business contacts and invoice management web application built for the FedaCash Full Stack Development Intern Assessment.

## 1. Architecture & Implementation Decisions

- **Stack:** PHP 8.3+ / Laravel 13 REST API (`/api/v1`), MySQL 8, static HTML5 + Tailwind CSS v4 + Vanilla ES6 JavaScript (`public/app/`).
- **Deployment Choice (Option C — Local):** Served same-origin via Laravel's local server (`php artisan serve`). Navigating to `/` redirects to `/app/`.
- **Design & Data Decisions:**
  - **Currency:** `invoices.amount` is stored as a currency-agnostic `DECIMAL(12,2)` (`0.01` to `9999999999.99`) and formatted as **USD** (`$1,850.00`) in the frontend UI.
  - **Invoice IDs:** Numeric `id` in MySQL and all `/api/v1/invoices/{id}` routes/payloads; formatted as `INV-0001` for UI and print display.
  - **Referential Integrity:** `invoices.contact_id` enforces `ON DELETE RESTRICT`. Deleting a contact that has linked invoices returns `409 Conflict`.
  - **Dashboard Metrics:** The dashboard computes summary metrics (total contacts, total invoices, draft/sent/paid counts, and total paid across all pages) directly from the cached `/api/v1/contacts` and `/api/v1/invoices` endpoints.

## 2. Prerequisites & Local Setup (Option C)

**Prerequisites:** PHP 8.3+ (`pdo_mysql`, `dom`, `libxml`, `fileinfo`, `gd`, `mbstring`), Composer, and MySQL 8+. *(Node.js/npm is optional — the compiled Tailwind stylesheet `public/app/assets/css/app.css` is committed to the repository.)*

```bash
composer install
cp .env.example .env          # PowerShell: Copy-Item .env.example .env
# Edit .env with your local MySQL credentials (DB_DATABASE=fedacash_invoice_manager)
php artisan key:generate
php artisan migrate --seed    # Creates tables & seeds 1 company setting, 4 contacts, 5 invoices
php artisan storage:link      # Symlinks public/storage -> storage/app/public
php artisan serve             # Starts local server at http://127.0.0.1:8000
```

- **Frontend UI:** `http://127.0.0.1:8000/app/` | **API Base:** `http://127.0.0.1:8000/api/v1`
- **Optional CSS Rebuild:** `npm install && npm run build:css`
- **Clear Cached Listings:** `php artisan app:cache-clear`
- **Run Automated Tests:** Create an empty `fedacash_invoice_manager_test` MySQL database (configured in `phpunit.xml`), then run `php artisan test`.

## 3. REST API Reference (`/api/v1`)

All requests should include `Accept: application/json`. Validation errors return `422 Unprocessable Entity`; missing records return `404 Not Found`.

| Method | Endpoint | Purpose & Parameters / Body Fields | Status |
|---|---|---|---|
| `GET` | `/api/v1/health` | Service health check (`status`, `service`, `version`). | `200` |
| `GET` | `/api/v1/contacts` | Paginated contacts (cached 60s). Query: `search` (max 180), `page` (≥1), `per_page` (1–100, default 10). | `200` |
| `POST` | `/api/v1/contacts` | Create contact. Fields: `name` (req, max 150), `email` (req, `email:rfc`, max 255), `phone` (req, max 40, digits/spaces/`+ - ( ) .`), `company` (req, max 180), `profile_image` (opt file). | `201` |
| `GET` | `/api/v1/contacts/{id}` | Retrieve contact details with `invoices_count`. | `200` |
| `PUT\|PATCH` | `/api/v1/contacts/{id}` | Update contact (`PUT` requires all 4 text fields; `PATCH` allows partial fields; optional `profile_image`). | `200` |
| `DELETE` | `/api/v1/contacts/{id}` | Delete contact and remove stored profile image (blocked with `409` if invoices exist). | `200` / `409` |
| `POST` | `/api/v1/contacts/{id}/profile-image` | Upload or replace contact profile image (`multipart/form-data`, field: `profile_image`, max 2 MB). | `200` |
| `DELETE` | `/api/v1/contacts/{id}/profile-image` | Remove contact profile image from storage and database. | `200` |
| `GET` | `/api/v1/invoices` | Paginated invoices with eager-loaded `contact` (cached 60s). Query: `status` (`draft\|sent\|paid`), `contact_id`, `search` (description or contact name/email/company), `page`, `per_page` (1–100). | `200` |
| `POST` | `/api/v1/invoices` | Create invoice. Fields: `contact_id` (req, `exists:contacts,id`), `amount` (req, `gt:0`, `decimal:0,2`), `due_date` (req, `Y-m-d`), `description` (req, max 5000), `status` (req, `draft\|sent\|paid`). | `201` |
| `GET` | `/api/v1/invoices/{id}` | Retrieve invoice with eager-loaded `contact` for printable preview. | `200` |
| `PUT\|PATCH` | `/api/v1/invoices/{id}` | Update invoice (`PUT` requires all fields; `PATCH` allows partial updates including status changes). | `200` |
| `DELETE` | `/api/v1/invoices/{id}` | Delete invoice record. | `200` |
| `GET` | `/api/v1/settings/company` | Retrieve singleton company settings (`company_logo_url`, `updated_at`). | `200` |
| `POST` | `/api/v1/settings/company/logo` | Upload or replace company logo (`multipart/form-data`, field: `logo`, JPG/JPEG/PNG/SVG, max 2 MB). | `200` |
| `DELETE` | `/api/v1/settings/company/logo` | Remove company logo from storage and reset `company_logo_url` to `null`. | `200` |

### Representative Request & Response Examples

**Create Contact (`POST /api/v1/contacts`) — `201 Created`:**
```json
// Request: {"name":"Amina Mensah","email":"amina@koforidua.test","phone":"+233 24 555 0142","company":"Koforidua Agro Ltd"}
{
  "data": {
    "id": 1, "name": "Amina Mensah", "email": "amina@koforidua.test", "phone": "+233 24 555 0142",
    "company": "Koforidua Agro Ltd", "profile_image_url": null, "invoices_count": 0,
    "created_at": "2026-11-28T12:00:00.000000Z", "updated_at": "2026-11-28T12:00:00.000000Z"
  },
  "message": "Contact created successfully."
}
```

**Create Invoice (`POST /api/v1/invoices`) & Paginated List Envelope (`GET /api/v1/invoices` / `GET /api/v1/contacts`):**
```json
// POST /api/v1/invoices Request: {"contact_id":1,"amount":1850.00,"due_date":"2026-12-10","description":"Q4 Setup","status":"paid"}
// GET /api/v1/invoices?status=paid&per_page=10 Response (200 OK):
{
  "data": [{
    "id": 1, "contact_id": 1, "amount": "1850.00", "due_date": "2026-12-10", "description": "Q4 Setup", "status": "paid",
    "contact": { "id": 1, "name": "Amina Mensah", "email": "amina@koforidua.test", "phone": "+233 24 555 0142", "company": "Koforidua Agro Ltd", "profile_image_url": "/storage/contacts/01j...svg" },
    "created_at": "2026-11-28T12:05:00.000000Z", "updated_at": "2026-11-28T12:05:00.000000Z"
  }],
  "meta": { "current_page": 1, "from": 1, "last_page": 1, "per_page": 10, "to": 1, "total": 1 },
  "links": { "first": "/api/v1/invoices?page=1&per_page=10&status=paid", "last": "/api/v1/invoices?page=1&per_page=10&status=paid", "prev": null, "next": null },
  "message": "Invoices retrieved successfully."
}
```

**Upload Company Logo (`POST /api/v1/settings/company/logo`, `multipart/form-data` with `logo=@logo.svg`) — `200 OK`:**
```json
{ "data": { "company_logo_url": "/storage/company/01j...svg", "updated_at": "2026-11-28T12:10:00.000000Z" }, "message": "Company logo uploaded successfully." }
```

**Error Envelopes (`422 Unprocessable Entity` & `409 Conflict` on Contact Delete with Linked Invoices):**
```json
// 422 Validation Error
{ "message": "The amount field must be greater than 0.", "errors": { "amount": ["The amount field must be greater than 0."] } }
// 409 Conflict (DELETE /api/v1/contacts/{id})
{ "message": "Cannot delete this contact because one or more invoices are linked to it." }
```

## 4. Image Uploads & Security

- **Formats & Size:** Accepts `jpg`, `jpeg`, `png`, and `svg` up to **2 MB** (`max:2048`). Stored on Laravel's `public` disk under `storage/app/public/company/` and `storage/app/public/contacts/` with server-generated ULID filenames and exposed via `public/storage` (`php artisan storage:link`).
- **Content Verification & SVG Sanitization:** Raster uploads are verified with `getimagesize()`. SVG uploads are parsed and re-serialized server-side by `SvgSanitizerService` using native PHP `DOMDocument` (`LIBXML_NONET`, external entities disabled) against a strict element/attribute allow-list that rejects `<script>`, `<foreignObject>`, `<style>`, `on*` event handlers, DTD/ENTITY/CDATA nodes, and non-local URLs.

## 5. Caching Strategy & Invalidation (60-Second TTL)

- **What is Cached & Why:** `ContactController::index` and `InvoiceController::index` cache paginated, searched, and filtered results for **60 seconds** using `Cache::remember()` (`ContactCacheService` and `InvoiceCacheService`) to reduce repetitive MySQL reads on list views and dashboard loads.
- **How Invalidation Works:** Each cache service maintains a lock-protected ULID generation token (`contacts:list:v1:generation` and `invoices:list:v1:generation`) and scopes query keys as `{prefix}:{generation}:query:{sha256_hash}`.
  - Contact `store`/`destroy` rotate the contacts generation token; contact `update` and profile-image `store`/`destroy` rotate **both** contact and invoice tokens (because invoice payloads embed contact details).
  - Invoice `store`/`destroy` (and `update` when `contact_id` changes) rotate **both** invoice and contact tokens (because contact payloads include `invoices_count`).
  - Manual cache rotation without flushing framework keys: `php artisan app:cache-clear`.

## 6. Mobile Application Integration (Kotlin / Swift / React Native / Flutter)

- **Base URL & Headers:** Point the mobile HTTP client to `<ORIGIN>/api/v1` (on Android emulators, use `http://10.0.2.2:8000/api/v1` to reach the host machine's `127.0.0.1:8000`). Send `Accept: application/json` on all requests and `Content-Type: application/json` for JSON bodies. The local assessment baseline is unauthenticated; for a public mobile deployment, add token authentication (e.g., Laravel Sanctum `Authorization: Bearer <token>`).
- **Multipart File Uploads:** Send `multipart/form-data` using `MultipartBody` (OkHttp/Retrofit), `URLSession` data body, or `FormData` (React Native/Dio). Do **not** hardcode the `Content-Type` header manually so the HTTP client appends the generated multipart `boundary`. Use `POST /api/v1/settings/company/logo` (`logo`), `POST /api/v1/contacts/{id}/profile-image` (`profile_image`), or `POST /api/v1/contacts/{id}` with `_method=PATCH` when combining field updates with a file upload (since PHP only populates `$_FILES` on `POST` requests).
- **Image URL Resolution:** The API returns host-independent root-relative paths (`/storage/company/<ulid>.png`). Mobile clients resolve full URLs by prepending the configured API origin (`https://api.example.com` + `profile_image_url`).

## 7. Engineering Challenge & Solution

- **Challenge:** Invalidating cached contact and invoice listings across arbitrary `page`, `per_page`, `search`, `status`, and `contact_id` combinations on Laravel's default `file` cache driver (which does not support cache tags) without calling `Cache::flush()`, while also preventing race conditions during concurrent image replacements.
- **Solution:** Implemented lock-protected ULID generation tokens (`Cache::lock(...)->block(...)`) in `ContactCacheService` and `InvoiceCacheService`. Readers resolve the active generation token *before* executing the Eloquent closure and store the result under that exact token, while mutations rotate the token atomically in `O(1)`. For image replacements, `PublicImageStorageService::storeAndReplace()` validates and writes the new file first, locks the target database row (`lockForUpdate()`) inside `DB::transaction()` to swap the path and capture the superseded path, deletes the new file if the transaction rolls back, and deletes the old file only after commit.
