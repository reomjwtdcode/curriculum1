# Project instructions

- Follow the user-supplied rules in `MD/guidelines/00-INDEX.md` and its relevant guides. Start with `MD/00_Project_Guidelines.md` for project-specific applicability and conflict resolutions. These are standing instructions for future work.
- Update affected documentation in the same session. Use `MD/` for numbered module/workflow documents and maintain the existing `docs/` reference documents when their behavior changes.

- Use Laravel 10 and the TALL stack (Tailwind CSS, Alpine.js, Livewire, Laravel).
- For all future design work in this project, follow the user's CLSU color reference documented in `docs/design-reference.md`.
- Use the shared brand color tokens in `resources/css/app.css` so the palette stays consistent across screens and components.
- Livewire supplies Alpine.js; avoid loading another copy.
- Read `docs/curriculum-module.md` for the module scope, data-source assumptions, comparison rules, and pending CAIS mappings.
- Preserve the user's complete college/department/program inventory in `database/imports/clsu-programs.json`. Do not invent program ownership, effective years, or legacy IDs.
- Keep fictional comparison data clearly labelled. The module has one catalog; do not reintroduce Demonstration/CAIS source selection or silently use fixtures as a database fallback.
- The single catalog currently contains the imported PDF checklist in `database/imports/bsit-program-of-study.json` and a separate fictional revision definition. Preserve baseline source values, elective slots/options, and blank-versus-dash cells. Test V1/V2 and the testing year label are not official CAIS metadata; read `docs/bsit-checklist-reference.md` before changing this dataset.

- CAIS uses `tbl_subjects` (not `tbl_subjects_old`). The applied additive integration migration links it to `tbl_curriculum`, with `curriculum_versions` for effective years/revisions and `effective_curricula` for explicit active selection per program. Preserve subject IDs and historical rows; scheduling references must not be reassigned when creating a revision.

- The project lead's permission to use `tbl_subjects` for this module was relayed on October 11, 2026; the module subject-table target is settled. The actual host CAIS checklist query and scheduling joins remain unconfirmed. The local schema copy has no curriculum or subject rows. `CaisCatalogReader` is a prepared integration reader, not a separate viewing mode; complete publication and program/major/source-value mappings and verify host compatibility before connecting it to the single catalog. The missing host query does not block schema/publication design around `tbl_subjects`.

- PDF imports are documented in `MD/02_Curriculum_PDF_Import.md`. Every new upload starts a distinct curriculum at version 1. Users select a manifest program and review extracted Program of Study rows before saving. Retain the complete source PDF and raw extraction in private module storage; do not infer CAIS IDs or write scheduling subjects. Exact duplicate PDFs for the same program must not create duplicate curricula.
