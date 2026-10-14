# Project Guidelines

Standing application of the user's AI guidelines to the CLSU curriculum module.

## Files Used (Source of Truth)

- Latest supplied standard: `MD/guidelines/CAIS_Technical_Standard.md`; application and verification: `MD/10_CAIS_Standard_Refactor.md`.
- Instructions: `AGENTS.md`, `MD/guidelines/00-INDEX.md`, and the 15 supplied guides alongside it.
- Dependency constraints: `composer.json`, `composer.lock`, `package.json`, and `package-lock.json`.
- Module scope and integration: `docs/curriculum-module.md`.
- Brand tokens: `docs/design-reference.md`, `resources/css/app.css`.
- Source preservation: `docs/bsit-checklist-reference.md`.

## Conditions (If / Then)

### Applying the supplied guides

- If earlier guides conflict with the October 14 CAIS Technical Standard:
  - Then use PSR-12 PHP formatting (`pint.json`), replacing the older same-line declaration braces.
  - Then keep all application JavaScript, including startup, in `public/js/`; Vite builds CSS only. This supersedes the former `resources/js/app.js` exception.
  - Then use page factory methods, typed DTOs between HTTP and services, and API Resources for JSON responses. Keep business validation and storage in services.
  - Then retain PascalCase PSR-4 class filenames, one class per file, existing camelCase method names and established public URLs. The standard's phrase "method file names" is ambiguous; do not break Laravel autoloading or rename legacy storage identifiers based on it. Migrations retain snake_case names.
  - Then treat Bootstrap for RIC/RA and Tailwind for students/faculty as a pending host-session integration requirement. Current screens remain Tailwind until authoritative role fields/values and entry permissions are supplied. Do not infer a role from URL/query/form input.
- If starting a task:
  - Then read the relevant module documents and applicable guides before editing.
  - Then apply the review, validation, error-handling, and documentation standards to the affected workflow.
- If a guide's example assumes Laravel 12, Livewire, Alpine, or another frontend framework:
  - Then apply its validation, security, and review principles using Laravel 10, Blade, Tailwind, and native JavaScript. The user's October 12 instruction supersedes the former TALL requirement: no Livewire, Alpine.js, or jQuery; use `fetch()` with `async`/`await` and promises for AJAX. See `MD/08_Native_JavaScript_Refactor.md`. No Laravel upgrade is authorized.
- If general naming or schema conventions conflict with existing CAIS identifiers:
  - Then preserve the integration identifiers and signed legacy key types. Introduce schema changes only through a justified migration.
- If normalization would alter imported titles, prerequisites, spelling, whitespace, blank cells, or dash cells:
  - Then preserve the source value. Validate shape and type without silently rewriting academic content.
- If security examples conflict:
  - Then follow the canonical validation/output section of guide 06: validate and reject invalid input, bind queries, and escape output. Do not use SQL keyword blacklists or silently strip stored text.
- If a generic checklist suggests authentication, approvals, notifications, or deployment:
  - Then apply it only to the authorized module scope. PDF checklist import/review and manual V1 checklist entry are authorized; see `MD/02_Curriculum_PDF_Import.md` and `MD/06_Manual_Curriculum_Entry.md`. CAIS authentication/authorization integration, official revision editing, and approval remain future work. The local catalog contains labelled test data and saved private PDF/manual records.
- If a referenced guide is unavailable:
  - Then record the gap rather than invent its contents. Files 18 and 19 are referenced but were not included in the supplied folder; this does not block the current read-only refactor.
- If new module documentation is required:
  - Then use numbered `MD/##_Short_Name.md` documents as specified in guide 15. Keep existing reference paths valid and cross-reference them rather than duplicating all content.
- If an error guide suggests destructive recovery commands:
  - Then diagnose the actual failure and preserve existing data. Do not run `migrate:fresh`, drop tables, or clear unrelated application caches as routine cleanup.

## Sequences (Typical Flow)

1. Read the affected module documentation and relevant guides.
2. Verify current code, installed package APIs, and the actual problem.
3. Implement the smallest complete fix or refactor, preserving established module behavior.
4. Exercise affected success, invalid-input, missing-data, and failure paths.
5. Update documentation and report observed verification and remaining integration limits.

The supplied guides are copied into `MD/guidelines/` for workspace portability. Generic historical examples in those files are not evidence that those incidents happened in this project.
