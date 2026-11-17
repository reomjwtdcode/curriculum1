# Program components and outcomes

Program Educational Objectives (PEOs), outcome statements, and their relationship tables are saved, revised, reviewed and approved together with the curriculum checklist.

## Files Used (Source of Truth)

- Validation and data
  - `app/Services/Curriculum/Validation/ProgramOutcomes.php`
  - `app/Data/Curriculum/ChecklistSubmission.php` and the Entry, Import, Draft and Revision Requests
- Storage
  - `app/Services/Curriculum/Import/ImportStore.php`, `Import/EntryService.php`, `Draft/WorkingDraftStore.php`, `Revision/RevisionService.php`
- Submission and approval
  - `app/Services/Curriculum/Draft/ProposalStore.php`, `Approval/ApprovalService.php`
- Page preparation
  - `app/Factories/Curriculum/PageFactory.php`, `CatalogPageFactory.php`
- Entry
  - `resources/views/curriculum/shared/entry/partials/program-outcomes.blade.php`, the manual/PDF entry views
  - `public/js/entry/program-outcomes.js`, `public/js/entry/entry-page.js`, `public/js/shared/uuid.js`
- Display and export
  - `resources/views/curriculum/shared/catalog/partials/program-outcomes.blade.php`, `catalog/curricula.blade.php`, `catalog/program-of-study-pdf.blade.php`
  - `app/Services/Curriculum/Export/ProgramOfStudyPdf.php` (print rules: `MD/23_Approved_PDF_Downloads.md`)
- Tests
  - `tests/Feature/ProgramOutcomesTest.php`, `CurriculumPublicationTest.php`, `CurriculumImportTest.php`, `CurriculumDownloadTest.php`, `CurriculumAccessTest.php`, `tests/js/program-outcomes.test.js`

## Key Concepts

- **Order on the entry form (Nov 10, 2026):** PEOs → outcome sections and statements → relationship tables → curriculum map (`MD/25_Curriculum_Map.md`) → checklist.
- **Everything is user-entered.** New forms start empty; example numbers and headings are placeholders only, never saved defaults. Five PEOs and three sections in the source document are examples, not rules. Nothing is inferred from a PDF.
- **PEO heading:** `programObjectives.title` (up to 255 characters) with an optional number `programObjectives.number` (e.g. `3.1`). Older records without a title show *Program Educational Objectives*.
- **Program Outcomes heading number:** `programObjectives.outcome_number` (e.g. `3.2`). Outcome sections keep their own number and title (e.g. `3.2.1`).
- **Outcome sections:** an ordered list the user creates (Add, Move up, Move down, Remove). Each has a stable local `id`, an optional `number` and a `title`. Numbers are kept as entered when sections move.
- **Each outcome:** a `code`, one `statement`, the checked `peo_ids`, and an optional local UUID used by the curriculum map. The relationship table shows the statement read-only; the user only checks PEOs there.
- **Storage:** drafts keep `programObjectives` / `programOutcomes` in their JSON payload; saved records keep `program_objectives` / `program_outcomes` in the snapshot. PEO labels come from list order; checks use the PEO's UUID, so removing or moving items never shifts checks. These IDs are local, not CAIS IDs. No tables, routes or migrations were added.
- **Older records:** the earlier fixed groups (`all_programs`, `ite_disciplines`, `program_specific`) stay readable and become editable sections when a draft/revision opens. An old `description` is used for table wording only when a row has no `statement`, and never overrides an explicitly blank statement. Approved snapshots are never rewritten.

## Conditions (If / Then)

### Drafts and validation

- If a draft has missing PEOs/sections, blank statements or unchecked relationships:
  - Then it can be saved and resumed.
- If a curriculum is submitted, or a submitted record is approved:
  - Then it needs a PEO heading, at least one PEO with a description, at least one named outcome section, at least one outcome per section, and every outcome needs a code, a statement and at least one checked PEO (the user explicitly required a check for every outcome).
  - Then invalid outcomes return field errors without changing the approval status or creating an official version.
- If a code repeats within a section (ignoring case):
  - Then the save is rejected. The same code may appear in another section.
- If a code is given:
  - Then it is at most 16 characters, starts with a letter or digit, and uses only letters, digits, periods, underscores or hyphens.
- If a section number, PEO number or outcome heading number is given:
  - Then it is digits separated by periods, up to 32 characters, with an optional trailing period. Duplicates among them are rejected (a trailing period counts as the same number).
- If there are more than 100 PEOs or sections, more than 100 outcomes in a section, a heading over 255 characters, or an introduction/statement over 4,000 characters, or malformed/unknown fields:
  - Then Laravel rejects the payload, whatever the browser sent.
- If a section ID repeats, an outcome points to a missing section, a PEO identity repeats, or a check points to a missing or repeated PEO:
  - Then the save is rejected, including unfinished drafts.
- If the selected program changes:
  - Then entered headings and outcomes stay; review confirmation is cleared. Headings are never replaced automatically.

### Editing

- If a section is renamed or moved:
  - Then its outcomes and checks stay under the same section ID.
- If a section is removed:
  - Then the editor asks for confirmation and removes that section, its outcomes and their checks. Other sections are untouched.
- If a PEO is removed:
  - Then its checks are removed; other checks keep their original PEO. Remaining labels follow the new order.
- If a PEO, statement, heading, number, order or check changes:
  - Then review confirmation is cleared, and it counts as an edit for revisions and returned proposals. Removing a filled row asks for confirmation.
- If an older record is only adapted (legacy groups turned into sections, a default heading added) without a real change:
  - Then that alone does not create a revision.

### Roles and approval

- If a Chair prepares a draft for an assigned program:
  - Then outcomes use the same edit, save and submit permissions as the checklist.
- If a user with revision permission edits an approved curriculum:
  - Then its outcomes and checklist are copied into a proposal (Admin cannot edit content; `MD/26_Admin_Curriculum_Management.md`).
- If a proposal is submitted:
  - Then editing is locked. OLOI reviews outcomes, map and checklist together and approves or returns them together.
- If OLOI approves:
  - Then the official version contains all parts. Earlier approved snapshots and historical subject IDs stay intact.

### Existing records and PDF imports

- If an approved version has no PEOs or outcomes:
  - Then it stays viewable/downloadable and the screen says no outcomes were recorded. A new revision of it must complete them before submission; missing statements and PEOs are not inferred.
- If a PDF is extracted:
  - Then only the Program of Study is read. The user enters program components in the review form. The original PDF and raw extraction stay unchanged.
- If an approved curriculum is downloaded:
  - Then the PDF includes PEOs, outcome statements, relationship tables and the checklist in that order, with all text escaped.

## Sequences (Typical Flow)

1. A Chair picks the college and program, enters PEOs, creates and names outcome sections, adds statements, then checks PEOs in the automatically filled relationship tables.
2. The Chair saves incomplete work and resumes it from Drafts.
3. The Chair completes every section and relationship and submits to OLOI.
4. OLOI reviews and approves or returns the whole proposal.
5. A user with revision permission can later start a revision of the approved curriculum; it goes through the same review.
