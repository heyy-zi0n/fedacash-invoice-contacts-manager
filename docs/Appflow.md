# Application Flow
## Mini Invoice & Contacts Manager

This flow reflects the FedaCash scenario test. The baseline has no signup/login because authentication is not specified and the chosen deployment is local-only.

## 1. Navigation structure

Primary navigation:
- Dashboard (optional but recommended)
- Contacts
- Invoices
- Company Settings (logo upload)
- Cache management (local assessment use)

The invoice preview is reached from an invoice row, not treated as a separate primary CRUD module.

## 2. Entry flow

```text
Open /app/
   |
   v
Dashboard (or Contacts page if dashboard is not implemented)
   |--------------------|--------------------|
   v                    v                    v
Contacts             Invoices          Company Settings
```

## 3. Contacts journey

```text
Contacts page
  -> Load contacts from GET /api/v1/contacts
  -> [No contacts] show empty state + Add Contact action
  -> [Has contacts] show table with profile image, name, email, phone, company
  -> Add Contact
       -> Enter name, email, phone, company; optionally choose profile image
       -> Client-side checks
       -> POST /api/v1/contacts (multipart/form-data when image included)
       -> Success: show confirmation, close/reset form, refresh list
       -> Validation/API failure: keep form values and show field/general errors
  -> Edit Contact
       -> Load contact details
       -> Modify fields and optional image
       -> PUT/PATCH /api/v1/contacts/{id}
       -> Success: refresh list
       -> Failure: show errors and preserve input
  -> Delete Contact
       -> Confirmation prompt
       -> DELETE /api/v1/contacts/{id}
       -> Success: refresh list
       -> If linked invoices prevent deletion: show conflict explanation
```

## 4. Invoice journey

```text
Invoices page
  -> Load GET /api/v1/invoices (include contact name)
  -> [No invoices] show empty state + Create Invoice action
  -> [Has invoices] show contact, amount, due date, status and actions
  -> Create Invoice
       -> Load contacts for dropdown
       -> If no contacts: explain that a contact must be created first
       -> Enter contact, amount, due date, description, status
       -> Client-side checks (including amount > 0)
       -> POST /api/v1/invoices
       -> Success: show confirmation and refresh list
       -> Failure: show field/API errors
  -> Edit Invoice
       -> Load invoice
       -> Modify allowed fields/status
       -> PUT/PATCH /api/v1/invoices/{id}
       -> Success: refresh list
       -> Failure: show errors
  -> Delete Invoice
       -> Confirmation prompt
       -> DELETE /api/v1/invoices/{id}
       -> Success: refresh list
       -> Failure: show error
  -> Preview
       -> GET /api/v1/invoices/{id}
       -> Render printable invoice
       -> Print action invokes browser print
       -> Optional PDF download if implemented
```

## 5. Company logo flow

```text
Company Settings
  -> GET /api/v1/settings/company
  -> Show current logo or empty state
  -> Select JPG/PNG/SVG file (max 2 MB)
  -> Client-side file feedback
  -> POST /api/v1/settings/company/logo using FormData
  -> Server validates and stores file
  -> Success: display new logo and update invoice preview
  -> Failure: retain prior logo and show error
  -> Remove logo (if supported)
       -> DELETE /api/v1/settings/company/logo
       -> Success: show default/no-logo state
```

SVG must be validated and sanitized by the backend using native PHP `DOMDocument` (rejecting scripts, event handlers, dangerous elements and unsafe URL references). Client-side extension checks are not a security control.

## 6. Contact image flow

- Image selection is optional during contact creation/editing.
- Upload with multipart `FormData`.
- On success, refresh the contact row and display the returned image URL.
- On removal, show a placeholder avatar.
- On validation failure, display the server error and preserve the rest of the form.

## 7. Cache flow

- On a cacheable list/summary request, the API checks the relevant cache key.
- Cache hit: return cached result.
- Cache miss: query database, cache result for 60 seconds, return result.
- After successful create/update/delete, invalidate affected keys.
- Cache-clear action is available only for local assessment use; preferably use a documented Artisan command.
- Failed mutations do not invalidate as if they had succeeded.

## 8. Error, loading and empty states

| Situation | UI response |
|---|---|
| Initial request | Show loading indicator/skeleton |
| Empty contacts/invoices | Explain what is missing and provide a create action |
| 422 validation | Show field-level errors and retain entered values |
| 404 record | Show not-found message and return to list |
| 409 delete conflict | Explain that linked invoices prevent contact deletion |
| Network/server error | Show a retryable, user-safe message |
| Successful mutation | Show confirmation and refresh affected view |
| Upload in progress | Show progress/disabled submit state |
| Upload rejected | Explain allowed file types and 2 MB maximum |

## 9. Navigation and recovery

- Every detail/edit/preview screen provides a clear route back to its parent list.
- After successful create/update/delete, return to or refresh the relevant list.
- Browser back navigation should not leave the user on a broken or uninitialized screen.
- Do not add authentication recovery flows unless authentication is approved as a scope change.
