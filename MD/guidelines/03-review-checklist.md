# Review Checklist

Apply to every piece of code written or reviewed, as if it ships to production. Never assume code is correct by default.

**Outcome bar:** the result is easier to read, less repetitive, less nested, and consistent with the codebase — without over-engineering. More items covered is not automatically better: prioritize fixes that reduce real risk or confusion over added process.

## 1. Correctness and conditions

- All conditions, validations and business rules are complete; no conflicting logic or unreachable code.
- Every decision has a deliberate outcome. Guard clauses and intentional fall-through are fine; don't add empty `else` branches to satisfy a checklist.
- Handle unexpected values explicitly; never hide an invalid state behind a success fallback. A `match`/`switch` either covers every case or has a deliberate default (log + safe fallback). An exhaustive enum match may omit the default so a new case fails visibly.
- Every value a status/enum can hold has defined behavior **everywhere** it is used. When adding a status, search for every place the old set was handled.
- With more than one flag, check the full truth table, not just the combinations you tested.
- Loops: zero, one and many items. Recursion: a guaranteed base case.
- Mutually exclusive states are enforced in the data layer (constraint or validation), not just assumed by the UI. When two rules can both apply, define which wins.
- When a rule changes, search for stale code still assuming the old rule.
- Time-based rules: what happens exactly at the boundary, and if server and client clocks disagree?
- Race conditions: overlapping `fetch()` requests, queued jobs, double clicks. Deletes/updates on records that may already be gone fail gracefully (a guarded lookup, not `findOrFail()`, when "already gone" is expected).
- Reactive frontend state (auto-save, listeners) has no self-triggered loops.

**Ask:** "If I fed this the one input I haven't thought of yet, what happens?"

## 2. Every way it can fail

For each action, decide the outcome of each applicable failure — not just the one you hit in testing:
network failure; timeout (slow is not dead); permission denied; not found; validation failure; conflict (changed by someone else since it was loaded); server error; rate limit; partial batch failure (say which items failed); external service failure.

Let framework handlers deal with expected validation/authorization failures. Log unexpected failures once, with safe context.

## 3. Missing, null and empty data

| State | Handling |
|---|---|
| `null` (never filled in) | "Not provided" — don't crash; don't treat it as `0`/`false`/`''` |
| Empty string `''` | Decide explicitly whether it means missing or a real empty value |
| `0` / `false` | A real value — never treat falsy-but-present as missing |
| Empty list `[]` | Distinguish zero results, missing records, and not-yet-loaded relationships |
| Related record missing | Guard before reading nested properties; decide what the UI shows |
| Wrong type | Reject with a clear validation error; don't silently coerce |
| Payload missing expected keys | Fail loudly and specifically, not with a generic 500 |

Never assume a value is present, non-null, correctly typed and non-empty unless it was just validated. Re-check at each boundary (controller, service, before rendering).

## 4. Security

- Authorization checked (Policies/Gates through `AccessScope`), not just authentication.
- `$fillable` set on every model; input validated; query values bound; output escaped for its context.
- No sensitive data in logs, error messages or responses. Details: `04-security-and-validation.md`.

## 5. Error handling

- try/catch where failure is plausible (external calls, file I/O, third-party APIs). Failures are handled, logged, or rethrown with context — never swallowed.
- Unexpected exceptions reported once. Logs and audit records follow `06-api-and-database.md`.

## 6. Database and queries

- No N+1 queries; reusable queries live on models as scopes; relationships defined on owning models.
- Queries indexed for their access pattern; destructive queries scoped precisely. Details: `06-api-and-database.md`.

## 7. Clean code

- DRY: no duplicated logic, queries or Blade blocks. Deep nesting replaced by guard clauses.
- Large methods/controllers split into single-responsibility units.
- Existing UI components reused; substantial page-specific sections in `partials/` (`05-frontend-ui.md`).
- Reusable logic extracted only where duplication exists or is clearly imminent.

## 8. UX safety and performance

- Destructive actions (delete, remove, detach, unassign) are confirmed. Watch for adjacent destructive and safe buttons.
- Every action gives appropriate feedback (`05-frontend-ui.md`); toasts are not needed for navigation or filtering.
- No unnecessary re-renders or AJAX round-trips, no unbounded DOM growth, no layout shift or blocking animations.

## 9. Readability

- Descriptive, consistent names; indentation per `02-coding-standards.md`; comments explain why.

## Pre-ship

- [ ] Every branch has a defined outcome.
- [ ] Conditions that must not both be true are enforced, not assumed.
- [ ] Every failure mode in §2 was considered; any "won't happen because X" is written down.
- [ ] Every input was checked against the table in §3.
- [ ] The "one input I haven't thought of" question was asked and answered.
- [ ] Tests run (`php artisan test`) and docs updated (`01-agent-workflow.md`).
