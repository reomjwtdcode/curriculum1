# Project instructions

- Use Laravel 10 and the TALL stack (Tailwind CSS, Alpine.js, Livewire, Laravel).
- For all future design work in this project, follow the user's CLSU color reference documented in `docs/design-reference.md`.
- Use the shared brand color tokens in `resources/css/app.css` so the palette stays consistent across screens and components.
- Livewire supplies Alpine.js; avoid loading another copy.
- Read `docs/curriculum-module.md` for the module scope, data-source assumptions, comparison rules, and pending CAIS mappings.
- Preserve the user's complete college/department/program inventory in `database/imports/clsu-programs.json`. Do not invent program ownership, effective years, or legacy IDs.
- Keep demonstration curriculum content clearly labelled. Database browsing must not silently fall back to sample content.
- The `bsit-test` source contains the imported PDF checklist in `database/imports/bsit-program-of-study.json` and a separate fictional revision definition. Preserve baseline source values, elective slots/options, and blank-versus-dash cells. Test V1/V2 and the testing year label are not official CAIS metadata; read `docs/bsit-checklist-reference.md` before changing this dataset.

- CAIS uses `tbl_subjects` (not `tbl_subjects_old`). The applied additive integration migration links it to `tbl_curriculum`, with `curriculum_versions` for effective years/revisions and `effective_curricula` for explicit active selection per program. Preserve subject IDs and historical rows; scheduling references must not be reassigned when creating a revision.
