# Product Requirements Document (PRD)
## Mini Invoice & Contacts Manager — FedaCash Full Stack Development Intern Assessment

**Document status:** Assessment baseline  
**Product scope:** Self-contained web application  
**Deployment choice:** Option C — local execution, documented in the README  
**Source of truth:** FedaCash Scenario Test: Full Stack Development Intern

## 1. Product summary

Build a small web application for managing business contacts and invoices. Users can create and maintain contacts, create invoices linked to those contacts, upload a company logo and optional contact profile images, preview and print invoices, and view a small dashboard. The application must demonstrate a separate HTML/CSS/JavaScript frontend consuming a Laravel REST API backed by MySQL.

## 2. Problem statement

A small business needs a simple place to keep contact details and manage invoices associated with those contacts. The assessment uses this practical workflow to evaluate frontend, backend, database, file handling, caching, API design, Git usage and documentation skills.

## 3. Intended user

The scenario does not define multiple user roles. The baseline product therefore targets one business operator using the application locally for the assessment. Do not invent customer, staff, accountant or administrator role hierarchies.

## 4. Product goals and success criteria

The submission is successful when:

1. A user can create, view, edit and delete contacts.
2. A user can create, view, edit and delete invoices associated with an existing contact.
3. Server-side validation rejects invalid contact and invoice data, and the frontend displays useful validation feedback.
4. A user can upload a company logo and optional contact profile images; accepted images are validated and displayed in the relevant views.
5. An invoice preview displays the company logo, contact details, invoice details and status, and supports browser printing.
6. At least one list or dashboard summary is cached for 60 seconds, and relevant mutations invalidate the affected cache.
7. The responsive frontend uses HTML, CSS and JavaScript and consumes backend endpoints with `fetch()` or Axios without full-page reloads where practical.
8. Laravel controllers, models, migrations, RESTful routes and JSON responses are used for the backend.
9. MySQL migrations and seeders create the schema and 3–5 sample contacts plus 3–5 sample invoices.
10. The README is no more than two pages and includes setup, deployment choice, endpoint documentation, caching, mobile API consumption and one challenge/solution.
11. The GitHub repository contains at least five meaningful commits and excludes secrets and generated dependencies.

## 5. Core functional requirements

### 5.1 Contacts

Each contact has: `id`, `name`, `email`, `phone`, `company`, `created_at`, `updated_at`, and an optional profile image reference.

- Create a contact using name, email, phone and company fields.
- List contacts from the backend.
- Edit an existing contact.
- Delete a contact after a confirmation prompt.
- Validate required fields and email format on the server.
- Display validation errors and operation feedback in the UI.
- Display an uploaded profile image in the contacts table when present.

### 5.2 Invoices

Each invoice has: `id`, `contact_id`, `amount`, `due_date`, `description`, `status`, `created_at`, `updated_at`.

- Create an invoice using a contact dropdown populated from saved contacts.
- List invoices with linked contact name, amount, due date and status.
- Edit invoice details, including status.
- Delete an invoice after confirmation.
- Enforce a real foreign-key relationship to contacts.
- Support only the scenario statuses: `draft`, `sent`, `paid`.
- Provide a preview link for each invoice.

### 5.3 Company logo and contact image uploads

- Allow a company logo upload and use it in invoice previews.
- Allow an optional profile image per contact.
- Store uploads using Laravel's public storage disk (`storage/app/public` or equivalent) and expose them through the public storage symlink.
- Enforce the scenario's file-type allow-list (JPG, PNG, SVG) and a maximum size of 2 MB.
- Do not trust the client-supplied filename or MIME type.
- Validate and sanitize SVG uploads server-side using PHP `DOMDocument` (with external entity/network loading disabled) to reject scripts, event handlers, dangerous embedded elements and unsafe URL references; see `Security.md`.

### 5.4 Invoice preview

The preview must show:
- Company logo, if configured.
- Contact name, email and company.
- Invoice amount, due date, description and status.
- A browser Print action.
- A PDF download action is optional and is not a release blocker.

### 5.5 Cache management

- Cache at least one list or dashboard summary for 60 seconds.
- Provide a visible Clear Cache action or a documented Artisan command.
- Invalidate the relevant cache after create, update or delete operations.
- Document what is cached, why, and how invalidation works.

### 5.6 Dashboard and optional enhancements

A compact dashboard with total contacts, total invoices and total paid is a valued stretch goal. If implemented, cache the summary for 60 seconds. Search and pagination are optional. The diagnostic score form is optional and lower priority than all mandatory requirements.

## 6. User stories

- As a business operator, I can add a contact so that I can associate invoices with that person or company.
- As a business operator, I can update or remove a contact when details change.
- As a business operator, I can create an invoice for a saved contact.
- As a business operator, I can change an invoice status as it progresses from draft to sent or paid.
- As a business operator, I can preview and print an invoice with the company identity and recipient details.
- As a business operator, I can upload a contact image to identify a contact visually.
- As a business operator, I can see summary information and clear cached data when needed.

## 7. Out of scope

Unless all mandatory requirements are complete, do not add:
- Payment processing, payment links, banking, savings, loans or fintech account functionality.
- Multi-tenant workspaces, invitations or complex role management.
- Customer self-service portals or email delivery of invoices.
- Recurring invoices, tax engines, discounts, currencies or accounting integrations.
- Native mobile applications.
- Production deployment or paid infrastructure.
- PDF generation as a mandatory feature.
- The optional diagnostic score page.

## 8. Constraints and assumptions

- The assessment explicitly requires Laravel on the backend and HTML/CSS/JavaScript on the frontend.
- Tailwind CSS or Bootstrap is acceptable; use Tailwind CSS consistently.
- Use `fetch()` for API calls.
- Use MySQL or PostgreSQL; the selected database is MySQL.
- Use local deployment (Option C) unless the developer explicitly changes this decision.
- The scenario does not require authentication. For the local assessment baseline, no invented account-registration system is required. Do not expose this unauthenticated build publicly; if public deployment becomes necessary, add authentication and authorization as a separately approved scope change.
- The assessment does not define invoice numbering, currency, timezone, contact deletion behavior or company settings persistence. These decisions must be recorded in the technical/schema documents and implemented consistently.

## 9. Priority order

**P0 — mandatory:** contacts CRUD, invoices CRUD and relationship, server validation, uploads, invoice preview and print, cache and invalidation, responsive frontend, Laravel JSON API, MySQL migrations/seeders, README and five meaningful commits.

**P1 — valued/optional:** dashboard summary, search, pagination, PDF download.

**P2 — optional:** diagnostic score form.

Do not begin P1/P2 work while P0 acceptance criteria remain incomplete.
