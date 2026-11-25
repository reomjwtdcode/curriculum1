# Security and Validation

Block and validate; don't sanitize and save. Server-side checks are authoritative; client checks are only for quick feedback.

## Validation: what and where

- Validate every request on the server, whatever the client already checked. If a service can be called from elsewhere (jobs, commands, other services), it re-checks what it depends on.
- For each field, check whichever apply: **presence**, **type**, **format** (email, URL, date, pattern), **range/length**, **allowed values** (a fixed set, not "any string"), **uniqueness**, **referential integrity** (the referenced ID exists *and* is accessible to this user), **business rules**, and **cross-field consistency** (date ranges, dependent selections).
- For fields whose contract forbids HTML, reject invalid input with a field error; don't strip tags and save altered content. Normalize only where the field contract allows it; never trim passwords or tokens.
- Don't use SQL/script keyword blacklists as an injection defense: they miss attacks and reject legitimate course content.
- Prefer Form Requests for substantial or reused HTTP validation. **Form requests validate input; they do not decide record access** (that happens once, in the service).

## Validation errors

- JSON endpoints use the module envelope (`06-api-and-database.md`) with `errors` keyed by field; Blade forms use redirects and error bags.
- Messages are specific and actionable ("End date must be after start date."), never a bare "Invalid input", and never leak internals (stack traces, table/column names, queries).
- Return **all** errors at once, not one at a time.
- Show errors inline next to their field — never only in a toast or a top summary. Re-validate on submit. A disabled submit button must still show why.
- Loading, error and empty are three different states, each with its own treatment.

| Input state | Required field | Optional field |
|---|---|---|
| Missing | "X is required." | Not provided; proceed |
| `null` / empty | "X is required." | Accept only if nullable; normalize `''` per the field contract |
| Wrong type | "X must be a number." | Same |
| Out of range / too long | "X must be between A and B." | Same |
| Unknown or inaccessible ID | "Selected X does not exist." | Same, if a value was given |
| Fails a cross-field rule | Name both fields | Same |

## Output escaping

- Escape for the output context: Blade `{{ }}` for HTML text, `@js()` for PHP values in JavaScript, `textContent` for DOM text. HTML escaping alone doesn't make a URL or JS expression safe.
- `{!! !!}` only for trusted HTML that went through a maintained server-side sanitizer with an explicit allowlist (check existing packages before adding one). Rich-text editor output is sanitized before storing or rendering.
- Never pass untrusted strings to `innerHTML`, `eval`, or built event-handler code. Validate URL schemes and redirect destinations.

## Queries and access control

- Bind query values (Eloquent/Query Builder; raw SQL only with bindings). Raw expressions aren't automatically safe; never concatenate user input into SQL. Allowlist dynamic column names and sort directions.
- Search terms used in `LIKE`: escape `\`, `%` and `_` so user input can't add wildcards, and cap the length (100 characters). Use one shared helper for this, created on first use. Don't strip or change the stored value; this only applies to the search term.
- Route groups: every group declares its sign-in and role guard in the group's own middleware (`Route::middleware([...])->prefix(...)->name(...)->group(...)`). Never leave a group without them. Login, password reset and save/upload routes get a named `throttle:` limiter.
- **Two layers, each checked once:**
  - Routes keep one coarse role/permission guard (`can:...` middleware). Never expose admin routes without it.
  - Record checks (this program, owner, status) run once in the service through `AccessScope` (via `CurriculumPolicy` / the named Gates). Hidden buttons and route roles alone are not enough.
- Recheck authorization on every request, including every `fetch()` endpoint; a check when the page loads is not enough. Treat hidden inputs and IDs as user-controlled.
- Validate accepted attributes and choose what may be persisted. `$fillable` on every model (never `$guarded = []`) is extra protection, not authorization.
- Passwords via Laravel hashing. Regenerate the session after login; invalidate it and the CSRF token on logout. (The module has its own login, switch `CURRICULUM_OWN_LOGIN`, MD/32; when it is off, the host CAIS owns login.)

## CSRF and requests

- `@csrf` on every state-changing Blade form; the framework's CSRF handling for `fetch()`. Cookie-authenticated requests always need CSRF protection.
- Never change data through a GET request.

## Uploads, secrets and external input

- Validate the server-detected MIME type, size and extension. Generate storage names; never use a supplied filename as a path. Store sensitive uploads privately, authorize downloads, and never execute uploaded content.
- Never expose secrets, credentials, tokens, session cookies, `.env` values or personal data in logs, responses, command output or commits. Never commit `.env`. Mask sensitive fields in audit records.
- HTTPS in production. Restrict redirects and server-side URL fetching to approved destinations.
- Avoid shell execution with user input; use APIs and structured arguments.

## Abuse protection

- Rate limit login, password reset, email-sending, public submissions and expensive actions (uploads, extraction) with named limiters keyed by user (IP as fallback) and action.
- Rate limits, disabled buttons and confirmation flags don't guarantee idempotency; use database constraints and idempotent saves (`06-api-and-database.md`).
- Introduce a Content Security Policy only after compatibility testing (report-only first).

## Review evidence

Test denied access, tampered record IDs, invalid payloads, and upload/rendering boundaries. Record what you observed; don't label a helper secure without reviewing it.
