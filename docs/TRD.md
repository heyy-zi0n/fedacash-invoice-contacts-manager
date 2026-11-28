# Technical Requirements Document (TRD)
## Mini Invoice & Contacts Manager

**Status:** Assessment technical baseline  
**Architecture:** Laravel REST API + separate static frontend  
**Deployment:** Option C — local

## 1. Technology decisions

| Layer | Selected technology | Rule |
|---|---|---|
| Backend | PHP + Laravel | Laravel controllers, Eloquent models, migrations and API routes |
| Frontend | HTML5, CSS3, Vanilla JavaScript | No Blade-rendered application UI and no frontend framework |
| CSS | Tailwind CSS | Use one styling system consistently |
| API client | Browser Fetch API | JSON requests/responses; `FormData` for uploads |
| Database | MySQL | Foreign keys, constraints and indexes |
| Cache | Laravel Cache | 60-second cache for a list or summary |
| File storage | Laravel public disk | Files under `storage/app/public`, served through `public/storage` symlink |
| Version control | Git + GitHub | At least five meaningful commits |
| Tests | Laravel/PHP automated tests plus browser/manual acceptance checks | Test core CRUD, validation, relationships, uploads and cache invalidation |

Do not introduce React, Vue, Inertia, Livewire or Blade as the application frontend. Blade may not be used to render the product screens. Laravel serves the API; the static frontend is a distinct HTML/CSS/JS client.

## 2. Application architecture

Use a single repository with clearly separated frontend and backend responsibilities.

Suggested structure (adapt to Laravel's conventions without moving framework-critical files):

```text
project-root/
├── app/
│   ├── Http/Controllers/Api/
│   ├── Http/Requests/
│   ├── Models/
│   ├── Policies/
│   └── Services/
├── bootstrap/
├── config/
├── database/
│   ├── migrations/
│   └── seeders/
├── public/
│   ├── app/
│   │   ├── index.html
│   │   ├── contacts.html
│   │   ├── invoices.html
│   │   ├── invoice-preview.html
│   │   ├── assets/
│   │   └── js/
│   └── storage/                 # created by storage:link
├── resources/                   # not used for Blade UI
├── routes/
│   └── api.php
├── storage/app/public/
├── tests/
├── .env.example
├── .gitignore
└── README.md
```

The static client is served from `/app/`. API endpoints are under `/api/v1/`. Use same-origin requests in the local setup where possible to avoid unnecessary CORS configuration. If frontend and API are hosted on separate origins, configure an explicit allow-list; never use wildcard origins with credentials.

## 3. Frontend requirements

- Semantic HTML5, responsive CSS/Tailwind and vanilla JavaScript.
- Use `fetch()` for all backend data operations.
- Keep API base URL in one frontend configuration module; do not scatter endpoint strings throughout UI scripts.
- Use `FormData` for image uploads; do not manually set the multipart `Content-Type` header because the browser must set its boundary.
- Render user-provided strings as text, not untrusted HTML. Avoid `innerHTML` for contact/invoice values.
- Implement client-side checks for required fields and positive invoice amount, but treat server validation as authoritative.
- Provide loading, empty, success and error states.
- Do not store secrets in frontend code. Any browser-visible configuration must be non-secret.

## 4. Backend requirements

- Use Laravel API routes and JSON responses.
- Use controllers for HTTP orchestration, Form Request classes or equivalent Laravel validation, Eloquent models and migrations.
- Use a service layer only where it materially centralizes logic (e.g. upload replacement, cache invalidation); avoid needless abstraction.
- Implement RESTful contacts and invoices endpoints: `index`, `store`, `show`, `update`, `destroy`.
- Add upload/settings endpoints for company logo and contact profile images.
- Use explicit response status codes: 200/201 for success, 204 where appropriate for delete, 404 for missing resources, 422 for validation, and 500 only for unexpected server failures.
- Return consistent JSON envelopes and do not expose stack traces or internal exception details in production configuration.

## 5. Data and relationship rules

- `contacts` has many `invoices`.
- `invoices` belongs to one contact.
- `invoices.contact_id` is a non-null foreign key.
- Prefer `RESTRICT`/`NO ACTION` when deleting a contact with invoices, and return a clear conflict response; do not silently orphan or cascade-delete financial records.
- Invoice amount must be numeric and greater than zero; store as fixed-precision decimal (`DECIMAL(12,2)`), not floating point. The database stores amounts currency-agnostically while the frontend formats amounts in **USD** (`$1,850.00`).
- Invoice identifiers are numeric (`BIGINT UNSIGNED`) in the database and all API routes/payloads, and formatted as zero-padded display codes (`INV-0001`) in the frontend UI and printable preview.
- Status is restricted to `draft`, `sent`, `paid`.
- Store upload paths, not binary image data, in database records.
- Company logo is a singleton setting for this assessment.

## 6. API contract

Base path: `/api/v1`.

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/health` | Service health check (`status`, `service`, `version`) |
| GET | `/contacts` | List contacts (supports optional `search`, `page`, `per_page` up to 100; cached 60s) |
| POST | `/contacts` | Create contact (accepts optional `profile_image` file in `multipart/form-data`) |
| GET | `/contacts/{id}` | Show contact with `invoices_count` |
| PUT/PATCH | `/contacts/{id}` | Update contact (`PUT` full update, `PATCH` partial update; accepts optional `profile_image`) |
| DELETE | `/contacts/{id}` | Delete contact (returns `409 Conflict` if linked invoices exist) |
| POST | `/contacts/{id}/profile-image` | Upload/replace contact profile image (`multipart/form-data`, field `profile_image`) |
| DELETE | `/contacts/{id}/profile-image` | Remove contact profile image |
| GET | `/invoices` | List invoices with eager-loaded contact (supports `status`, `contact_id`, `search`, `page`, `per_page` up to 100; cached 60s) |
| POST | `/invoices` | Create invoice |
| GET | `/invoices/{id}` | Show invoice with eager-loaded contact |
| PUT/PATCH | `/invoices/{id}` | Update invoice (`PUT` full update, `PATCH` partial update) |
| DELETE | `/invoices/{id}` | Delete invoice |
| GET | `/settings/company` | Read singleton company settings (`company_logo_url`, `updated_at`) |
| POST | `/settings/company/logo` | Upload/replace company logo (`multipart/form-data`, field `logo`) |
| DELETE | `/settings/company/logo` | Remove company logo |

Dashboard summary metrics are aggregated client-side from the cached `/api/v1/contacts` and `/api/v1/invoices` endpoints across all pages, and manual cache clearing is provided via the local Artisan command `php artisan app:cache-clear` rather than exposing an unauthenticated HTTP cache-clear endpoint.

## 7. Caching

- Cache paginated/searched/filtered contact and invoice listings for 60 seconds using Laravel Cache (`Cache::remember()`).
- Use a unified generation-aware cache key strategy in both `ContactCacheService` (`contacts:list:v1:{generation}:query:{hash}` controlled by a lock-protected ULID token at `contacts:list:v1:generation`) and `InvoiceCacheService` (`invoices:list:v1:{generation}:query:{hash}` controlled by a lock-protected ULID token at `invoices:list:v1:generation`).
- Invalidate affected keys via generation-token rotation after successful create/update/delete and upload changes that affect displayed data (including cross-entity invalidation when contact updates/avatars affect invoice listings or when invoice creation/deletion/reassignment affects `invoices_count` on contacts).
- Ensure errors do not invalidate or populate cache with partial data.
- Provide a safe local-only clear mechanism via the Artisan command `php artisan app:cache-clear`.
- README must explain the cached data, TTL, rationale and invalidation.

## 8. File handling

- Store files on Laravel's `public` disk and run `php artisan storage:link`.
- Enforce maximum 2 MB and the scenario's JPG, PNG, SVG allow-list.
- Verify content using Laravel validation and server-side file inspection; never trust extension alone.
- Generate server-side filenames; do not use the original filename as a storage path.
- Prevent path traversal and restrict upload destinations.
- Delete superseded files only after the database update succeeds; clean up newly uploaded files if persistence fails.
- Validate and sanitize SVG uploads using native PHP `DOMDocument` with external entity/network access disabled, rejecting scripts, event handlers, `<foreignObject>`/embedded active elements and unsafe URL references. Do not publish raw untrusted SVG.
- Return public URLs/paths in JSON only after successful storage.

## 9. Error handling, logging and observability

- Use Laravel validation errors in a predictable 422 JSON structure.
- Log unexpected exceptions and upload failures without logging secrets or unnecessary personal data.
- Keep `APP_DEBUG=false` for any non-local environment.
- Use meaningful, user-safe messages in the UI.
- Do not suppress errors silently.

## 10. Quality, performance and accessibility

- Add database indexes for invoice `contact_id`, `status`, `due_date`, and commonly queried contact fields where justified.
- Eager-load contacts when listing invoices to avoid N+1 queries.
- Use pagination if list sizes warrant it; pagination is optional in the assessment.
- Ensure forms have labels, keyboard-accessible controls, visible focus, sufficient contrast and useful error associations.
- Test at mobile and desktop widths.
- Keep dependencies minimal and avoid duplicate libraries.

## 11. Git and delivery

- Commit in meaningful increments; minimum five commits.
- `.gitignore` must exclude `.env`, `vendor/`, `node_modules/`, logs, caches and uploaded runtime files.
- Commit `.env.example`, migrations, seeders and source assets.
- README must be at most two pages and cover all assessment-specified topics.
