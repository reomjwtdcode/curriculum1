# API and Database

JSON responses, request flow, logging, and database rules.

## JSON responses

Use the shared `ModuleResponse` resource. Keep the established contract; don't wrap HTML redirects, streams or bodyless 204 responses.

```json
{ "success": true, "message": "Draft proposal saved.", "data": { }, "errors": null }
{ "success": false, "message": "Check the highlighted fields.", "data": null, "errors": { "rows.0.code": ["…"] } }
```

| Code | Use |
|---|---|
| 200 / 201 / 204 | OK / created / nothing to return |
| 400 | Malformed request |
| 401 / 403 | Not signed in / signed in but not allowed |
| 404 | Missing record or route |
| 409 | Conflict with the current state (e.g. the record was deleted or changed) |
| 422 | Validation errors |
| 429 | Rate limited |
| 500 | Unexpected server error (generic message only) |

- Validate on the server; never expose raw database errors or unnecessary internal IDs.
- Paginate list endpoints — never return unbounded lists.
- Run heavy work (e.g. large exports or emails) in queues when it would block the response.
- Uploads: enforce the size limit server-side, then store under a generated name (`04-security-and-validation.md`).
- HTTP methods: GET reads; POST creates or performs an action; PUT/PATCH updates; DELETE removes. Never change data through GET.

## Request and access flow

```
Request
  └── signed in?                  no  → login (/login with CURRICULUM_OWN_LOGIN on, MD/32; else host CAIS)
  └── route guard (can:...)?      no  → 403
  └── Form Request validates input  → 422 on errors
  └── Controller (thin) calls the Service
      └── Service checks record access once (AccessScope / CurriculumPolicy) → 403
      └── Service runs business logic; DB transaction if several writes
  └── ModuleResponse (JSON) or redirect with a flash message
```

## Logs and audit records

- Don't log every response, click, successful read, or ordinary validation failure. Choose logging independently of what the user sees.
- **Diagnostic logs** explain operational problems. Report unexpected exceptions and failed dependencies once, at the exception handler or the responsible catch. Levels: `error` failed operation, `warning` recoverable or suspicious, `info` meaningful milestone, `debug` targeted diagnostics.
- **Audit records** track accountable events: sign-in, failed authentication, and meaningful create/update/delete, approval and permission changes. Record actor, action, target, time, outcome and safe context. No success record for a rolled-back change; distinguish failed attempts from completed actions. (In this module, approval history is stored with the curriculum record.)
- Expected missing records and ordinary authorization denials usually need no error log; aggregate repetitive security events.
- Include safe context (operation, record ID). Never log full requests, secrets, tokens or personal data.
- A diagnostic log and an audit record may both be right; they answer different questions. Avoid reporting the same exception in several layers.

## Schema

- Changes only through migrations — never manual database edits. Never run `migrate:fresh` or migrations on a real database without asking.
- Every relationship has a foreign key. No unguarded cascade deletes on data with historical or audit value; prefer soft deletes / a `removed_at`-style marker, and `restrict`/`set null` on authorship keys.
- Unique constraints wherever a duplicate is a data error, including composite ones. A nullable column in a unique index allows "duplicates" (`NULL != NULL`).
- Don't store the same fact in two places that can drift; if you must, keep one source of truth and document it (as Step 7 did for status/version/series/program).
- Normalize; flag deliberate denormalization with a comment explaining why.
- Include `created_at`/`updated_at`. Show users a reference or counter, not raw sequential IDs, where avoidable.

### CAIS host tables and models

- Tables owned by the host CAIS keep their `tbl_` names and column names. Never rename them to Laravel conventions. Tables owned by this module use plural snake_case (`curriculum_versions`).
- Each host-table model lives in `app/Models/Cais/`, extends `CaisModel`, and declares `$table`, `$primaryKey` (even when it is `id`), `$fillable` and `$timestamps`.
- Relationships declare a return type (`BelongsTo`, `HasMany`) and pass the foreign/owner key explicitly whenever it isn't the Laravel default (`belongsTo(Program::class, 'course_id', 'course_id')`).

## Queries

- Keep one-off queries near their caller. A reused query or filter becomes a named scope or method on the owning model; callers compose it.
- Define relationships on the owning models and reuse them for querying and eager loading. Relationship methods return relationship objects, not collections.
- Scopes stay composable: don't call `get()`/`first()`/`paginate()` inside them unless the method's name says it retrieves.
- Models own model-specific data rules; services coordinate workflows, transactions and external systems.
- Pass context explicitly; don't couple reusable queries to the HTTP request. A scope is not authorization.
- No N+1: eager load. No unbounded list queries.
- Uniqueness is enforced by constraints; `firstOrCreate()`/`updateOrCreate()` don't replace them under concurrency — handle the conflict deliberately.

## Transactions

Wrap multi-step writes in a transaction on the right connection, and lock rows you read-then-write:

```php
DB::connection(config('curriculum.connection'))->transaction(function () use ($id) {
    $row = CurriculumProposal::whereKey($id)->lockForUpdate()->firstOrFail();
    // ... change and save
});
```

Raw query-builder updates skip model events; don't use them on models whose events keep data consistent (e.g. the curriculum record models).

## Before merging a migration or query change

- [ ] Foreign keys defined; column types match on both sides.
- [ ] Historical data is never hard-deleted; unique constraints cover every duplicate that is a data error.
- [ ] No unbounded or N+1 queries; destructive queries scoped precisely.
- [ ] Migration has a working `down()`; data migrations check their input before changing anything.
