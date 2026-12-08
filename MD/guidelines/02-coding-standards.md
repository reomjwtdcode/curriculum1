# Coding Standards

Design principles, when to add structure, error handling, formatting and naming. The CAIS standard's PSR-12 and SOLID rules apply first.

## Design principles

- **KISS:** implement the simplest solution that correctly solves today's problem. Prefer straightforward code over clever or abstract code. Add layers (services, repositories, interfaces, factories, strategies) only when they solve a real, existing problem. Readability beats cleverness.
- **YAGNI:** build for current requirements only. No extension points, interfaces or configuration because they "might be useful later". Add an abstraction only after a second legitimate use case exists.
- **DRY:** remove duplicated business logic — repeated validation, calculations, transformations and queries go into reusable methods or services. Do **not** extract code just because two snippets look alike; extract when they represent the same knowledge or rule.
- **Rule of Three:** write it, notice the repeat, refactor on the third. A heuristic for new abstractions — not a reason to duplicate an existing component or shared domain rule. Model relationships belong on models from their first use.
- **SOLID:** apply where it improves maintainability. Don't force every class behind an interface; favor composition over inheritance; Single Responsibility beats unnecessary abstraction.

## When to create structure

**A new method** when: a method exceeds ~50 lines; a block has one responsibility, repeats, can be named clearly, reads better extracted, or can be tested on its own. **Not** when it only wraps one line, forces jumping through many tiny methods to follow one workflow, or makes the code harder to follow.

**A new class** when it has its own responsibility, several components need the behavior, business logic outgrows one component, or it is a real domain concept. Avoid classes that only forward calls: `Controller → Service (optional) → Model`, not `Controller → Manager → Service → Repository → Helper → Model`.

**A service** when logic is shared, represents business rules, involves external systems, spans multiple models in a transaction, or should be unit tested alone. Not for simple CRUD.

**An interface** only when several implementations exist today, are actively expected, or dependency inversion has immediate value. Not "just because SOLID" (`UserService`, not `UserServiceInterface` → `UserService`).

**Helpers** only for pure utilities (formatting, parsing, dates, strings): no side effects, no database writes, no business logic.

## Directory layout

Group code first by module, then by the role that uses it. Use the same grouping in every layer:

| Layer | Location | Example |
|---|---|---|
| Controllers | `app/Http/Controllers/Curriculum/{Role}/` | `Chair/EntryController.php` |
| Form Requests / Resources | `app/Http/{Requests,Resources}/Curriculum/` (role subfolder once a role has several) | `EntryRequest.php` |
| Views | `resources/views/curriculum/{role}/{feature}/` | `chair/entry/import.blade.php` |
| Services | `app/Services/Curriculum/{Domain}/` (by domain, not role) | `Import/ImportStore.php` |
| DTOs / page factories | `app/Data/Curriculum/`, `app/Factories/Curriculum/` | `CurriculumRecord.php` |
| CAIS host models / module models | `app/Models/Cais/`, `app/Models/Curriculum/` | `Cais/Subject.php` |

- Role folders (controllers / views): `SuperAdmin` / `super-admin`, `OadAdmin` / `oad-admin`, `Oloi` / `oloi` (both OLOI roles), `Chair` / `chair`, and `Shared` / `shared` for anything two or more of those roles use. Don't add a role folder for a role that has nothing of its own yet (the OAD Admin has controllers but no page, so it has no views folder; the OLOI Viewer has neither).
- A file goes in the folder of the role whose job it is. The Super Admin can also do the OAD Admin's and the OLOI Approver's work (`MD/31_Roles_and_Permissions.md`); that alone doesn't make a file `Shared`.
- Namespace and folder names must match exactly, including letter case (`Curriculum\Chair`, not `curriculum\chair`). Windows doesn't notice a mismatch, but the Linux server's autoloader does.
- Keep nesting shallow: module → role → class. Don't add deeper controller folders.

## Blade and JavaScript

- **Blade** only displays data, loops, renders conditionals and triggers actions. It never queries the database, mutates data, or does calculations that belong in PHP. Reusable queries and relationships belong on models (`06-api-and-database.md`).
- **JavaScript** (native ES modules in `public/js/`): `const` by default, `let` only when reassigned, never `var`. Arrow functions for callbacks, named functions for anything reused or complex. Avoid deep callback nesting; use `async`/`await`.
- When several components must finish before a parent step proceeds, use an explicit register/run pattern (`Promise.all()`), not ad-hoc event chains.
- Watch for self-triggered loops: an auto-save that listens for the event it fires will echo forever. Break it with a guard flag or a one-directional pattern.
- Debounce or defer rapid saves (typing, drag, autosave) instead of one request per keystroke.

## Error handling

- Never swallow exceptions; never leave an empty `catch`. Every catch handles, logs, or rethrows with context.
- Report an unexpected failure **once**, at the responsible boundary; don't log and rethrow for the framework to report again. Expected validation failures need no error log. Logging rules: `06-api-and-database.md`; user feedback: `05-frontend-ui.md`.

## Performance

Optimize only after finding a real bottleneck. Prefer, in order: better queries, eager loading, caching, batch operations.

## Formatting

- `.editorconfig`: UTF-8, LF, spaces, final newline. 4 spaces for PHP, Blade/HTML, JS, CSS; 2 for YAML. Format only the sections you touch.
- **PHP (PSR-12):** class and method opening braces on their own line; control structures (`if`, `foreach`, `while`) keep the brace on the same line. One blank line between methods; none after an opening or before a closing brace.
- Long fluent chains (over ~80 characters): one call per line. Long argument lists: one per line with a trailing comma.
- Use guard clauses / early returns to reduce nesting. Avoid ternaries beyond one simple condition.
- **Blade:** indent nested directives one level and align `@end…` with the opening directive. Elements with more than 2–3 attributes: one attribute per line.
- **Migrations:** one column per line; group primary key → foreign keys → data columns → timestamps.
- Line length: soft limit 120 characters; never require horizontal scrolling.
- Comments explain **why**, not what. Remove commented-out code (git keeps history).
- Every public method on a controller, service, model or DTO has a one-line docblock that says what it does, or what it guarantees, in plain words. Don't just repeat the method name. Add `@param`/`@return` only when native types can't express it (array shapes, collections of a class).

## Naming

| Item | Convention | Example |
|---|---|---|
| PHP/JS variables and functions | camelCase; verbs for methods | `$programName`, `saveDraft()` |
| Booleans | `is`/`has`/`can` prefix | `isActive`, `canEdit` |
| Constants | UPPER_SNAKE_CASE | `MAX_FILE_SIZE` |
| Tables / columns | plural snake_case / snake_case | `curriculum_proposals`, `created_at` |
| CAIS host tables / keys | `tbl_` + existing CAIS name; keep the host's key names | `tbl_subjects`, `tbl_curriculum` |
| Foreign keys / booleans in DB | `{singular}_id` / `is_` prefix | `course_id`, `is_active` |
| Pivot tables | alphabetical singular | `program_user` |
| Models / controllers / services / requests | PascalCase + suffix | `CurriculumProposal`, `CatalogController`, `ImportStore`, `EntryRequest` |
| Migrations | snake_case, descriptive | `add_status_to_users_table` |
| Web routes / route names | kebab-case / dot.notation | `/curricula/approval-status`, `curricula.approval-status` |
| Blade views and new partials | kebab-case, page partials in a nearby `partials/` | `partials/edit-modal.blade.php` |
| Shared Blade components | `resources/views/components/`, grouped | `<x-curriculum.status />` |
| JS files, CSS classes, CSS tokens | kebab-case (tokens prefixed by purpose) | `checklist.js`, `card-header`, `--color-primary` |
| JSON data and Markdown files | kebab-case (numbered MD docs: `##_Short_Name.md`) | `clsu-programs.json` |
| Uploaded files | generated (uuid/hash), never the original name | `import-<sha256>.pdf` |

- Avoid vague names: `process()`, `handle()`, `data()`, `execute()`, `helper()`, `utils()`, and `$data`/`$result`/`$temp` without context.
- No single-letter names except loop counters; no unclear abbreviations (`$usrNm` → `$userName`); no spaces in file names.
