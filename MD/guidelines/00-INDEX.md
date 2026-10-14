# AI Agent Guides — Index

The latest user-supplied [CAIS Technical Standard](CAIS_Technical_Standard.md) takes precedence where these older guides conflict. See `../00_Project_Guidelines.md` and `../10_CAIS_Standard_Refactor.md` for application to this Laravel 10 project.

This index lists the existing rules in the 00–18 range. Rules 16 and 17
are absent; security guidance lives in 06 and dependency compatibility
guidance appears below. Rule 18 covers agent workflow and verification.

| # | File | Covers |
|---|---|---|
| 01 | `01-agent-persona.md` | Who the agent is, how it should behave and push back |
| 02 | `02-project-principles-and-coding-standards.md` | KISS/YAGNI/DRY/SOLID, when to create methods/classes/services/interfaces/helpers, Livewire rules, error handling, Rule of Three |
| 03 | `03-code-review-checklist.md` | The checklist every piece of code is reviewed against before shipping |
| 04 | `04-naming-conventions.md` | Naming rules for variables, DB, Laravel classes, routes, frontend files |
| 05 | `05-frontend-ui-guidelines.md` | UI/UX stack, layout, forms, accessibility, and app-specific UI behaviors |
| 06 | `06-security-guide.md` | Output escaping, SQL injection, file uploads, auth, sensitive data, CSRF |
| 07 | `07-api-standards.md` | JSON response shape, HTTP codes/methods, route naming, validation rules |
| 08 | `08-system-planning-and-flow.md` | Foundational principles, planning checklist, core feature set, standard flows (login/CRUD/notifications/API), audit logging |
| 09 | `09-database-guide.md` | Schema, transactions, soft deletes, constraints, when to extract queries |
| 10 | `10-debugging-guide.md` | Step-by-step debugging process and tool reference |
| 11 | `11-common-errors-log.md` | Running log of specific errors hit and their fixes (add new entries here) |
| 12 | `12-deployment-checklist.md` | Pre-launch checklist |
| 13 | `13-condition-completeness.md` | Exhaustive conditions, conflicts, error possibilities, missing/null/empty data handling |
| 14 | `14-Input validation.md` | What to validate, where, error response shape, frontend display rules, null/missing/wrong-type handling |
| 15 | `15-md-update.md` | — update documentation per module |
| 18 | `18-agent-workflow-and-verification.md` | Workspace scope, proportional verification, and completion evidence |

## Where to Find the Reuse & Feedback Rules

- Model queries and relationships: `09-database-guide.md`.
- Indentation and extraction principles: `02-project-principles-and-coding-standards.md`.
- Shared UI components, page partials, toasts, and alerts: `05-frontend-ui-guidelines.md`.
- Diagnostic logs versus audit records: `08-system-planning-and-flow.md`.
- Review checks: `03-code-review-checklist.md`.

# Dependency and API Compatibility

- Use APIs supported by the project's installed versions. Avoid introducing deprecated APIs; do not upgrade dependencies just to use the newest syntax.
- Read `composer.json` / `package.json` for constraints, lockfiles for resolved versions, and installed package metadata when the environment may differ.
- At this review, the manifests target PHP ^8.2, Laravel ^12.0, Livewire ^4.0, Tailwind ^4.3.3, and Vite ^6.0.11. These are constraints, not exact installed versions; recheck before changes.
- Verify uncertain signatures and deprecations against installed source or official documentation for the matching major version.
- For a requested upgrade, review migration notes and compatibility first, update the relevant lockfile, and run affected tests/builds. Avoid unrelated package churn.
- Do not copy a newer framework's setup commands or middleware conventions into this project without checking compatibility.
