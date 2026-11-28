# Row-Level Security (RLS) & Data Access Policies
## Mini Invoice & Contacts Manager

## 1. Important database clarification

The selected database is **MySQL**. The assessment asks for MySQL or PostgreSQL and does not require database-native Row-Level Security. PostgreSQL-style RLS policies must not be copied into MySQL migrations as if MySQL supported the same feature.

For this assessment, enforce access rules in Laravel through validated requests, controller/service boundaries and Laravel Policies/Gates where useful. The local baseline has one operator and no user or tenant model, as authentication and multi-tenancy are not specified by the scenario.

## 2. Baseline access model

| Resource | Local operator | Unauthenticated remote/public caller |
|---|---|---|
| Contacts | Full CRUD | No public deployment permitted |
| Invoices | Full CRUD | No public deployment permitted |
| Company logo setting | Read/update/delete | No public deployment permitted |
| Contact profile images | Upload/replace/delete | No public deployment permitted |
| Dashboard summary | Read | No public deployment permitted |
| Cache clear | Local Artisan command or local-only action | Denied |

This is a local assessment access model, not a production multi-user authorization design.

## 3. Application-level policies

Implement and test the following invariants:

- Invoice reads include the associated contact through a controlled Eloquent relationship.
- An invoice may reference only an existing contact.
- A contact with one or more invoices cannot be deleted if doing so would orphan financial records. Prefer `RESTRICT`/`NO ACTION` at the database layer and return a clear conflict response.
- A request cannot change protected database fields such as IDs, timestamps or internal file paths.
- File upload/delete operations are restricted to the intended resource and controlled storage path.
- Cache clearing is not an unrestricted public operation.

## 4. Future authenticated or multi-tenant extension

If the application later gains accounts or multiple businesses, do not assume the current global data model is safe for shared hosting. Before release:

1. Add users and a business/workspace ownership model.
2. Add a non-null tenant/business key to contacts, invoices and settings as appropriate.
3. Ensure an invoice's contact belongs to the same tenant as the invoice.
4. Derive the tenant from the authenticated server-side identity, never from a trusted client-supplied tenant ID.
5. Add Laravel Policies/Gates for every read/create/update/delete operation.
6. Scope all list, detail, update and delete queries by the authorized tenant.
7. Add tests proving one tenant cannot read or mutate another tenant's records.
8. Reassess database-native row-level security only if the database platform and deployment architecture support it.

## 5. Review checklist

- [ ] No unsupported SQL `CREATE POLICY` statements are added to MySQL migrations.
- [ ] Access checks live server-side, not only in JavaScript.
- [ ] Invoice/contact relationship constraints are enforced in both application validation and database schema.
- [ ] Contact deletion cannot orphan invoices.
- [ ] Cache-clear operation is not publicly exposed.
- [ ] Any future tenant implementation is treated as a schema and authorization change, with isolation tests.
