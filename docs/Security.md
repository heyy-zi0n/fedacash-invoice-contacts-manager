# Security Requirements
## Mini Invoice & Contacts Manager

This document defines the minimum security controls for the FedaCash assessment implementation. The scenario explicitly requires backend validation and mentions input sanitization to prevent SQL injection and XSS as a stretch goal; the controls below apply safe defaults without expanding product scope.

## 1. Security principles

- Validate all input on the server; browser validation is usability support only.
- Use Laravel/Eloquent parameterized database access. Do not concatenate untrusted values into SQL.
- Escape output by default. In vanilla JavaScript, insert untrusted values with `textContent` or safe DOM APIs, not `innerHTML`.
- Keep secrets server-side and out of Git.
- Use least privilege for database credentials and filesystem permissions.
- Fail safely and return generic errors; log technical details server-side.

## 2. Input validation

### Contacts
- `name`: required, string, bounded length.
- `email`: required, valid email, bounded length; uniqueness is not required by the scenario and should not be imposed without a product decision.
- `phone`: required, string, bounded length; do not assume one country's phone format unless specified.
- `company`: required, string, bounded length.

### Invoices
- `contact_id`: required and must reference an existing contact.
- `amount`: required numeric decimal greater than zero, with a defined precision/scale.
- `due_date`: required valid date.
- `description`: required string, bounded length.
- `status`: required and restricted to `draft`, `sent`, `paid`.

Use Laravel validation/Form Requests and return HTTP 422 with field-level errors.

## 3. Database security

- Use Eloquent/query builder parameter binding.
- Define foreign keys and database constraints.
- Use least-privilege MySQL credentials; do not use the MySQL root account for the application.
- Do not expose database credentials to JavaScript.
- Prevent mass-assignment vulnerabilities with explicit `$fillable` or guarded assignment and validated payloads.
- Do not allow the client to set primary keys, timestamps, storage paths or future ownership fields arbitrarily.

## 4. XSS and browser security

- Treat contact names, company names, email, phone and invoice descriptions as untrusted.
- Render plain text safely; do not build HTML strings from user values.
- Validate and normalize URLs/paths returned for images.
- Use appropriate response headers where practical: `X-Content-Type-Options: nosniff`, a restrictive Content Security Policy compatible with the app, and frame restrictions.
- Avoid inline scripts where feasible; do not load unnecessary third-party scripts.
- Keep the app same-origin locally. If cross-origin API access is introduced, allow only the required frontend origin.

## 5. File-upload security

- Enforce JPG, PNG and SVG allow-list and 2 MB maximum as required by the scenario.
- Validate actual file content/MIME server-side; extension checks alone are insufficient.
- Generate random server-side filenames and store in controlled directories.
- Do not trust original filenames or client-provided content types.
- Do not allow uploaded files to execute as server-side code.
- For SVG, use native PHP `DOMDocument` with external entity/network access disabled to reject or strip scripts, `on*` event handlers, `<foreignObject>`/unsafe embedded elements and external or `javascript:`/`data:` URL references before storage.
- Use safe image response headers and `nosniff`.
- Clean up replaced/deleted files without allowing user-controlled paths.

## 6. HTTP/API security

- Restrict state-changing routes to the intended local assessment environment in the unauthenticated baseline.
- Do not expose a public cache-clear endpoint without authorization.
- Use CSRF protection if cookie/session authentication is added.
- Apply request size limits and Laravel validation.
- Use appropriate HTTP methods and status codes.
- Do not return stack traces, SQL errors, filesystem paths or environment values.
- Configure CORS narrowly if the frontend and API are separated by origin.

## 7. Environment and secrets

- `.env` is ignored by Git.
- `.env.example` contains placeholders only.
- `APP_DEBUG=false` outside local development.
- Use distinct local credentials; never commit real API keys/passwords.
- Rotate any credential accidentally committed or shared.
- Do not put secrets in frontend JavaScript, HTML, README examples or screen recordings.

## 8. Operational controls

- Keep Laravel dependencies updated within compatibility constraints.
- Run automated tests after changes.
- Keep uploaded runtime files and logs out of Git.
- Do not use public deployment for the no-auth local assessment build.
- Back up the local database before destructive schema/data operations if data needs preserving.

## 9. Minimum security tests

1. Invalid contact email returns 422.
2. Missing required contact/invoice fields return 422.
3. Zero/negative invoice amount is rejected.
4. Invalid invoice status is rejected.
5. Invoice creation with nonexistent `contact_id` is rejected.
6. A contact with invoices cannot be deleted in a way that leaves orphan invoices.
7. Disallowed file type and file larger than 2 MB are rejected.
8. Clean SVG is accepted while SVG containing scripts, event handlers, dangerous elements or unsafe references is rejected.
9. User-provided strings render as text and cannot inject markup/script.
10. API responses do not expose exception details or secrets.
