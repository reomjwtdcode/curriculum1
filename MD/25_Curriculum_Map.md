# Curriculum map

A user-defined course-to-outcome map, saved, reviewed and approved with the curriculum version.

## Files Used (Source of Truth)

- Contract and validation
  - `app/Data/Curriculum/ChecklistSubmission.php` (`curriculumMap`), the Entry/Import/Draft/Revision Requests
  - `app/Services/Curriculum/Validation/CurriculumMap.php`, `Validation/ProgramOutcomes.php`
- Storage and lifecycle (`app/Services/Curriculum/`)
  - `Draft/WorkingDraftStore.php`, `Draft/ProposalStore.php`, `Import/EntryService.php`, `Import/ImportStore.php`, `Revision/RevisionService.php`, `Approval/ApprovalService.php`
- Entry
  - `public/js/entry/curriculum-map.js`, `entry-page.js`, `program-outcomes.js`
  - `resources/views/curriculum/shared/entry/partials/curriculum-map.blade.php`
  - Live preview: `Import/EntryPreview.php`, `Shared/EntryPreviewController.php`, `entry/preview/map.blade.php`, `public/js/entry/live-preview.js` (see `MD/24_Program_Outcomes.md`, "Live preview")
- Display and export
  - `app/Factories/Curriculum/CatalogPageFactory.php`, `app/Services/Curriculum/Export/ProgramOfStudyPdf.php`
  - `resources/views/curriculum/shared/catalog/partials/curriculum-map-table.blade.php`, `catalog/curricula.blade.php`, `catalog/program-of-study-pdf.blade.php`
- Styling and tests
  - `resources/css/app.css`, `tests/Feature/CurriculumMapTest.php`, `CurriculumPublicationTest.php`, `tests/js/curriculum-map.test.js`

## Key Concepts

- **Source (Nov 10, 2026):** section 3.4 (pages 7–8) of the supplied BSIT curriculum document. The map comes after the outcome-to-PEO tables and before Program of Study, in the editor and the saved view. Since Nov 24, 2026 the Program of Study PDF follows the CLSU template and does **not** print the map; where it prints is a later part of the work (`MD/23_Approved_PDF_Downloads.md`).
- **Everything is user-defined:**
  - the map's optional number and title;
  - headings (e.g. *A. General Education*) and subheadings (e.g. *A.1. GE Core Courses*), which are examples, not preset categories;
  - the **legend**. No I/E/D values or meanings are assumed; a combined symbol can be defined if needed.
- **Columns** come from the outcome section headings and outcome codes. **Rows** reference this curriculum's subjects and elective choices; their titles are shown, not retyped. Same-title subjects are never merged (course codes in the picker tell them apart).
- **Cells:** each holds one legend value or stays blank. Not every course or cell has to be filled.
- **Storage:** the request/draft field is `curriculumMap`; the snapshot field is `curriculum_map` (an empty array means no map). A map has `number`, `title`, ordered `legend`, ordered `groups` (UUID, optional label, title, nullable parent UUID for subheadings) and ordered `rows` (`subject_key`, nullable `group_id`, `cells` from outcome UUID to legend UUID).
- **Identities:** subjects use their local `row_key`; outcomes use their optional local UUID (`MD/24_Program_Outcomes.md`). Renaming a code, heading, symbol or course title keeps its mappings. These are local keys, never CAIS IDs. No tables, routes or migrations were added.

## Conditions (If / Then)

- If no map is included:
  - Then old records stay readable/downloadable and submission rules are unchanged.
- If a map is being drafted:
  - Then incomplete headings, legend descriptions and unassigned subjects can be saved. Blank cells are always valid.
- If a version with a map is submitted or approved:
  - Then it needs a map title, at least one fully described legend symbol, at least one named heading, at least one selected subject under a valid heading, and defined program outcomes.
- If a cell references an unknown outcome, legend or subject; a heading has an invalid parent; or identities repeat:
  - Then the save is rejected, whatever the browser sent. Legend symbols must differ ignoring case.
- If there are more than 30 legend symbols, 100 headings, 500 selected subject rows or 100 outcome columns:
  - Then the save is rejected. Symbols are up to 8 non-space characters; headings and meanings up to 255; map numbers use the dotted format up to 32 characters.
- If a heading is removed:
  - Then the editor asks for confirmation, removes it and its subheadings, and the affected subjects keep their cells but become unassigned.
- If a legend symbol is removed:
  - Then the editor asks for confirmation and clears every cell using it; other cells never shift to another symbol.
- If an outcome or subject is removed from the curriculum:
  - Then its map rows/cells are pruned and a status note says so. Other selections keep their identities.
- If a subject is removed only from the map:
  - Then the checklist keeps it. Removing the whole map affects only the editable version and asks for confirmation.
- If only the map changes:
  - Then it counts as a revision change. Adopting missing outcome references without a real change does not.

## Sequences (Typical Flow)

1. Define PEOs, outcome sections and coded statements, then enter or import the subjects.
2. Turn on **Include a curriculum map in this version** and enter its title and optional number.
3. The editor guides four steps: define legend symbols and meanings → create headings/subheadings → add subjects to a heading (one selected subject, or all subjects matching the search) → choose legend values in the grid.
4. Save incomplete progress, or review and submit.
5. OLOI reviews outcomes, map and checklist together. Approval creates the official snapshot; later revisions keep the earlier approved version.

## UI Notes

- Each step shows a next-step status message. Paired fields (number/title, symbol/meaning, label/title) share grid rows so wrapped labels and errors don't misalign; narrow screens stack them.
- Adding subjects announces the title or count and destination, clears the filter and selection, returns focus to the filter, and keeps the destination. Add buttons explain why they are disabled. Saving the draft is a separate action.
- The editable grid pages 20 subjects at a time, with sticky outcome headers and subject titles. The saved view shows the full map.
- Table header: *Subjects* plus the grouped outcome-section titles. Outcome codes repeat on each main heading row; subheading rows show only their label. The same layout is used in the editor and saved view. (The PDF printed it too, with repeated headers on continued pages, until Nov 24, 2026; the print styles stay in `curriculum-map-table.blade.php` (`printMap`) for when the map prints again.)
- Maps are never extracted automatically, and instructional levels are never guessed from course names.
- **Live preview (Nov 18, 2026):** beside the editor, a pinned pane shows the map as the curriculum page will (heading, table, legend), redrawn about 0.3 s after each change. It is hidden while *Include a curriculum map* is off. `POST /curricula/preview/map` (`curricula.preview.map`) runs the unsaved state through `CurriculumMap::validate()` (draft rules) and `forDisplay()`, then `curriculum-map-table.blade.php` with `preview => true`, and saves nothing. Preview mode draws the headings even before outcome columns exist and shows hints: *Legend symbols you define in step 1 appear here.*, *Headings you create in step 2 appear here.*, *Subjects you add in step 3 appear under this heading.* (not under a main heading that has subheadings), *Outcome columns come from Program components above.* A map row whose subject was just removed from the checklist pauses the preview with the server's message until the editor prunes it. Status texts and layout: `MD/24_Program_Outcomes.md`, "Live preview".
