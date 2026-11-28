# Backend Schema
## Mini Invoice & Contacts Manager

**Database:** MySQL  
**Data access:** Laravel Eloquent  
**Scope:** Only entities needed for the assessment baseline and its explicitly valued dashboard.

## 1. Entity relationship overview

```text
contacts (1) -------------------- (many) invoices

company_settings
  - one application-level row for company identity/logo
```

A contact may have zero or many invoices. Each invoice must belong to exactly one contact. Company logo configuration is global in the single-operator assessment baseline.

## 2. `contacts` table

| Column | Suggested MySQL type | Rules |
|---|---|---|
| `id` | BIGINT UNSIGNED | Primary key, auto-increment |
| `name` | VARCHAR(150) | NOT NULL |
| `email` | VARCHAR(255) | NOT NULL |
| `phone` | VARCHAR(40) | NOT NULL |
| `company` | VARCHAR(180) | NOT NULL |
| `profile_image_path` | VARCHAR(255) | NULL; server-generated relative storage path |
| `created_at` | TIMESTAMP | Laravel timestamp |
| `updated_at` | TIMESTAMP | Laravel timestamp |

Indexes:
- Primary key on `id`.
- Index on `name` for optional name search.
- Index on `email` only if useful for lookup; do not impose uniqueness unless product requirements are explicitly changed.

## 3. `invoices` table

| Column | Suggested MySQL type | Rules |
|---|---|---|
| `id` | BIGINT UNSIGNED | Primary key, auto-increment |
| `contact_id` | BIGINT UNSIGNED | NOT NULL, foreign key to contacts.id |
| `amount` | DECIMAL(12,2) | NOT NULL; must be greater than zero |
| `due_date` | DATE | NOT NULL |
| `description` | TEXT | NOT NULL |
| `status` | VARCHAR(20) or ENUM | NOT NULL; only `draft`, `sent`, `paid` |
| `created_at` | TIMESTAMP | Laravel timestamp |
| `updated_at` | TIMESTAMP | Laravel timestamp |

Constraints and indexes:
- Foreign key `contact_id` references `contacts.id`.
- Use `ON DELETE RESTRICT` (or equivalent) to prevent deleting a contact with invoices.
- Index `contact_id`, `status` and `due_date`.
- Use decimal arithmetic (`DECIMAL(12,2)`) for monetary values; do not use FLOAT/DOUBLE. Amounts are stored without a currency column in MySQL and formatted in **USD** (`$1,850.00`) in the frontend UI.
- Invoice `id` remains a numeric `BIGINT UNSIGNED` in the database and REST API payloads/URLs, and is formatted as `INV-0001` for human-readable display in the UI.
- Validate status at the application layer and, if appropriate for the chosen migration style, with a database constraint.

## 4. `company_settings` table

A simple singleton table stores the company logo path for the assessment. Do not create a multi-company settings model unless scope changes.

| Column | Suggested MySQL type | Rules |
|---|---|---|
| `id` | BIGINT UNSIGNED | Primary key |
| `company_logo_path` | VARCHAR(255) | NULL |
| `created_at` | TIMESTAMP | Laravel timestamp |
| `updated_at` | TIMESTAMP | Laravel timestamp |

Application invariant: maintain one settings row (for example, seeded row with ID 1). The logo file itself lives on Laravel's public disk; only its relative path is stored in MySQL.

## 5. Relationships

Laravel model relationships:

- `Contact::invoices()` — `hasMany(Invoice::class)`.
- `Invoice::contact()` — `belongsTo(Contact::class)`.
- `CompanySetting` — standalone singleton-style model/record.

Invoice list queries should eager-load the contact relationship to avoid N+1 queries.

## 6. Deletion behavior

- Deleting an invoice removes only that invoice.
- Deleting a contact with linked invoices is blocked by the database foreign key and application check; return a clear conflict response (HTTP 409).
- Deleting a contact without invoices may remove its profile image after the database operation succeeds.
- Replacing/removing an image must clean up the old file safely after the new state is persisted.
- Do not cascade-delete invoices when a contact is deleted.

## 7. Seed data

Seed 3–5 sample contacts and 3–5 sample invoices as required by the assessment. The implemented seeders (`DatabaseSeeder`) idempotently seed:
- **1 company settings singleton row** (`CompanySettingSeeder`, `id = 1`).
- **4 sample contacts** (`ContactSeeder`).
- **5 sample invoices** (`InvoiceSeeder`) distributed across `draft`, `sent`, and `paid` statuses and linked to the seeded contacts.

## 8. Migration order

1. Create `contacts`.
2. Create `invoices` with the contact foreign key.
3. Create `company_settings`.
4. Add optional indexes/constraints not already defined in the initial migrations.

Use reversible Laravel migrations. Avoid editing an already-applied migration to change schema in a way that breaks existing local databases; create a follow-up migration instead.

## 9. Cache keys and dependencies

Implemented keys (via `ContactCacheService` and `InvoiceCacheService`):
- `contacts:list:v1:generation` (lock key: `contacts:list:v1:lock`) & `contacts:list:v1:{generation}:query:{sha256_hash}` (unified lock-protected ULID generation-scoped keys for both default and parameterized `search`, `page`, and `per_page` contact listing queries).
- `invoices:list:v1:generation` (lock key: `invoices:list:v1:lock`) & `invoices:list:v1:{generation}:query:{sha256_hash}` (unified lock-protected ULID generation-scoped keys for both default and parameterized `status`, `contact_id`, `search`, `page`, and `per_page` invoice listing queries).

Invalidate (by rotating the ULID generation token under an exclusive cache lock):
- Contacts list cache after contact create/update/delete, profile-image upload/removal, or invoice create/delete/contact-reassignment (which changes `invoices_count`).
- Invoices list cache after invoice create/update/delete, contact update, or contact profile-image upload/removal (which changes the eager-loaded contact summary embedded in invoice resources).
- Manual invalidation of both contact and invoice caches via `php artisan app:cache-clear`.

Cache TTL: 60 seconds.

## 10. API response shape

Use a consistent JSON format. Example success:

```json
{
  "data": {
    "id": 12,
    "name": "Ada Example",
    "email": "ada@example.test"
  },
  "message": "Contact created successfully."
}
```

Example validation failure (HTTP 422):

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "email": ["The email field must be a valid email address."]
  }
}
```

Exact response fields may include relationship and image URL data as needed, but do not expose internal absolute filesystem paths.

## 11. Explicitly excluded schema

No users, roles, permissions tables, tenants, payments, line items, tax tables, recurring invoice tables or diagnostic assessment tables are required by the scenario. Add them only after an approved scope change.
