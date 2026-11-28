# Authentication & Access Control
## Mini Invoice & Contacts Manager

## 1. Assessment requirement

The FedaCash scenario test does **not** specify signup, login, email verification, password reset, user accounts or role-based access. Authentication is therefore not a mandatory feature and must not displace required CRUD, upload, preview, cache or API work.

## 2. Baseline decision

For the selected local-only assessment deployment (Option C):

- The application is a single-operator local demo.
- No account registration or login flow is required.
- Do not create placeholder users, password fields or a role hierarchy merely to make the project appear more complete.
- The app must not be exposed to the public internet in this unauthenticated configuration.
- The local cache-clear action must be restricted to local/development use; an Artisan command is preferred.

## 3. If deployment scope changes

If the application is to be publicly accessible, authentication becomes a required security change before deployment. Obtain approval for that scope change and implement a Laravel-supported authentication mechanism with:

- Server-side identity verification on every protected request.
- Secure session or token handling; never trust a user ID supplied by the browser.
- CSRF protection for cookie/session-authenticated state-changing requests.
- Login throttling and secure password hashing if password authentication is selected.
- Logout/session invalidation and session expiry.
- Authorization checks on every resource operation.
- Tests for unauthenticated and unauthorized requests.

Do not invent a specific auth provider or token package before the deployment and client requirements are confirmed.

## 4. Authorization baseline

Even in local mode, keep authorization boundaries explicit in controller/service design. The assessment's single-operator model grants the local operator access to the app's contacts, invoices and company settings. There are no per-user ownership columns because the scenario defines no users or tenant model.

If users or tenants are introduced later, add ownership/tenant keys, policies and corresponding migration/tests as a deliberate schema change. Never treat a client-supplied owner or tenant ID as proof of permission.

## 5. Acceptance checks

- No fake or unused authentication feature is added.
- Local setup instructions clearly state that the app is for local assessment use.
- No public deployment occurs with the unauthenticated baseline.
- If authentication is later introduced, protected routes and resource authorization are covered by automated tests.
