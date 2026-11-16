# AI Agent Guides — Index

Standing coding rules for this module. **Precedence when rules conflict:**
1. [CAIS Technical Standard](CAIS_Technical_Standard.md) (user-supplied; never edit it).
2. `../../CLAUDE.md` (project root): stack, commands, and how to work in this project.
3. The guides below.

| # | File | Covers |
|---|---|---|
| 01 | `01-agent-workflow.md` | How the agent behaves, plans a feature, and keeps documentation current |
| 02 | `02-coding-standards.md` | KISS/YAGNI/DRY/SOLID, when to create methods/classes/services, directory layout, Blade and JS rules, error handling, formatting, docblocks, naming |
| 03 | `03-review-checklist.md` | Pre-ship checklist, condition completeness, every way an action can fail, null/empty data |
| 04 | `04-security-and-validation.md` | Validation (what, where, how errors are shown), output escaping, access control, CSRF, uploads, secrets, rate limits |
| 05 | `05-frontend-ui.md` | Layout, forms, components and partials, user feedback, accessibility, visual design |
| 06 | `06-api-and-database.md` | JSON response shape, status codes, access flow, logs vs audit records, schema, queries, transactions |
| 07 | `07-debugging-errors-deployment.md` | Debugging steps, known errors and fixes (add new entries there), deployment checklist |

## Where to find common rules

- Record access checks (once, in the service, through `AccessScope`): `CLAUDE.md`, `04-security-and-validation.md`.
- Model queries and relationships: `06-api-and-database.md`.
- Shared UI components, partials, toasts and alerts: `05-frontend-ui.md`.
- Diagnostic logs versus audit records: `06-api-and-database.md`.
- Where new files go (role folders, services by domain, CAIS models): `02-coding-standards.md`.
- `tbl_` host tables and `CaisModel` rules: `06-api-and-database.md`.

## Dependency and API compatibility

- Use APIs supported by the project's installed versions. Avoid deprecated APIs; do not upgrade dependencies just to use newer syntax.
- Read `composer.json` / `package.json` for constraints, lockfiles for resolved versions, and installed package source when unsure.
- Verify uncertain signatures and deprecations against installed source or the docs for the matching major version.
- For a requested upgrade, review migration notes first, update the lockfile, and run affected tests and builds. Avoid unrelated package churn.
- Do not copy a newer framework's setup commands or middleware conventions without checking compatibility.
