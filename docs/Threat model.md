# Threat Model
## Mini Invoice & Contacts Manager

**Scope:** Local assessment application with a Laravel JSON API, static HTML/CSS/JavaScript frontend, MySQL database and public-disk image uploads.

## 1. Assets to protect

- Contact names, email addresses, phone numbers and company details.
- Invoice descriptions, amounts, due dates and statuses.
- Company logo and contact profile images.
- Database credentials, Laravel application key and environment configuration.
- Data integrity of invoice/contact relationships.
- Application availability and correctness.

## 2. Trust boundaries

1. **Browser to API:** all browser input is untrusted, including form fields, IDs, query parameters and uploaded files.
2. **Laravel application to MySQL:** database credentials and query construction must remain server-side.
3. **Laravel application to filesystem:** upload names, content and paths are untrusted.
4. **Public file serving:** files in the public storage symlink may be directly accessible; only safe, validated content may be placed there.
5. **GitHub repository:** all committed files are treated as public; secrets and runtime uploads must be excluded.

## 3. Threats and mitigations

| Threat | Impact | Mitigation |
|---|---|---|
| SQL injection | Unauthorized data access or modification | Laravel Eloquent/query binding; no SQL string concatenation; validation |
| Stored/reflected XSS | Script execution in the browser; data exposure or actions | Render user content as text; escape output; avoid unsafe `innerHTML`; restrictive CSP |
| Malicious file upload | Stored script/content, server compromise or unsafe preview | 2 MB limit, JPG/PNG/SVG allow-list, content validation, generated names, native DOMDocument SVG validation/sanitization |
| Path traversal | Overwrite/read files outside upload directory | Server-generated paths; never concatenate user path input; controlled storage disk |
| Invalid foreign key | Orphan or inconsistent invoice data | Validate contact existence and enforce database foreign key |
| Destructive contact deletion | Loss of invoice relationship/history | Restrict deletion when invoices exist; clear conflict response |
| Mass assignment | Attacker modifies protected fields | Validate payload and explicitly allow assignable fields |
| Secret disclosure | Database/application compromise | `.env` ignored, placeholders in `.env.example`, no secrets in frontend or Git |
| Debug information leakage | Disclosure of paths, SQL or configuration | Disable debug outside local; generic API errors; server-side logs |
| Cache staleness | Incorrect contact/invoice/dashboard display | 60-second TTL and explicit invalidation after mutations |
| Unrestricted cache clear | Availability/performance degradation | Prefer local Artisan command; restrict any HTTP action to local assessment use |
| Public access to unauthenticated API | Contact/invoice data exposure or tampering | Keep baseline local-only; do not publicly deploy without approved authentication and authorization |
| Cross-origin abuse | Unauthorized browser-origin requests | Same-origin local setup; explicit CORS allow-list if origins differ |

## 4. Abuse cases to test

- Submit SQL-like strings in contact and invoice fields; confirm they are stored/rendered as plain data and do not alter query behavior.
- Submit HTML/script payloads in names and descriptions; confirm no script executes.
- Upload a renamed executable or non-image file; confirm rejection.
- Upload an image larger than 2 MB; confirm rejection.
- Upload SVG containing script/event handlers/external references; confirm rejection while clean SVG is accepted.
- Attempt to create an invoice with a nonexistent contact ID; confirm 422.
- Attempt to delete a contact linked to invoices; confirm deletion is blocked.
- Attempt to update IDs, timestamps or internal file paths through mass assignment; confirm ignored/rejected.
- Inspect Git history and repository for `.env`, credentials and uploaded files.
- Confirm API error responses do not disclose stack traces.

## 5. Residual risks and limitations

- The assessment baseline has no authentication because the scenario does not require it. It is suitable only for local evaluation, not an internet-facing deployment.
- MySQL does not use PostgreSQL-style RLS policies in this design; authorization is enforced in Laravel. A future multi-user/tenant deployment requires a new threat review and isolation tests.
- Publicly served uploads remain accessible to anyone who knows their URL. Do not upload sensitive documents; the scenario only calls for logo and profile images.
- PDF generation is optional and is not part of the baseline security boundary.

## 6. Security acceptance gate

Do not call the application complete until required validation, upload, relationship, XSS-safe rendering and secret-handling checks pass. Security checks are part of each implementation phase, not a final cosmetic pass.
