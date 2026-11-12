# Curriculum map

User-defined course-to-outcome mapping, saved and approved with the curriculum version.

## Scope and source

The November 10 direction follows section 3.4 on pages 7-8 of the supplied BSIT curriculum document. The map appears after the outcome-to-PEO relationship tables and before Program of Study in the saved catalog and combined PDF. Entry forms provide the map in the same position, with subject choices becoming available as courses are entered or extracted below.

Users enter the map's optional section number and heading, top-level headings such as A. General Education, and subheadings such as A.1. GE Core Courses. These examples are guidance, not preset categories. Headings and subheadings can be moved or removed. A top-level heading may contain subjects directly, as Common Courses does in the reference.

Outcome section headings and outcome codes generate the column groups and individual columns. Subject rows reference the current curriculum's subjects and elective choices; their descriptive titles are displayed rather than retyped. Matching titles do not automatically merge different subject occurrences. Course codes in the picker help distinguish them.

The legend is entirely user-defined: no I/E/D values or meanings are assumed. Each cell accepts one defined legend selection or remains blank. A combined symbol can be defined explicitly if needed. The user may map selected subjects; this first version does not require every checklist course or every cell to be populated.

## Files Used (Source of Truth)

- Contract and validation: `app/Data/Curriculum/ChecklistSubmission.php`, the Entry/Import/Draft/Revision Requests, `app/Services/Curriculum/Validation/CurriculumMap.php`, `Validation/ProgramOutcomes.php`.
- Storage/lifecycle: `Draft/WorkingDraftStore.php`, `Draft/ProposalStore.php`, `Import/EntryService.php`, `Import/ImportStore.php`, `Revision/RevisionService.php`, `Approval/ApprovalService.php` in `app/Services/Curriculum/`.
- Entry: `public/js/entry/curriculum-map.js`, `entry-page.js`, `program-outcomes.js`, and `resources/views/curriculum/shared/entry/partials/curriculum-map.blade.php`.
- Read/export: `app/Factories/Curriculum/CatalogPageFactory.php`, `Export/ChecklistPdf.php`, `resources/views/curriculum/shared/catalog/partials/curriculum-map-table.blade.php`, `catalog/curricula.blade.php`, `catalog/pdf.blade.php`.
- Styling/tests: `resources/css/app.css`, `tests/Feature/CurriculumMapTest.php`, `CurriculumPublicationTest.php`, `tests/js/curriculum-map.test.js`.

## Storage and identities

The request/draft field is `curriculumMap`; saved snapshots use `curriculum_map`. An empty array means no map. A map contains `number`, `title`, ordered `legend`, ordered `groups` and ordered `rows`. A group has a UUID, optional label, title and nullable parent UUID. Subheadings reference a top-level parent. Each map row contains `subject_key`, nullable `group_id` and a `cells` dictionary from outcome UUID to legend UUID.

Subjects retain their existing local `row_key`; outcome rows now optionally carry local UUIDs, and the editor prepares missing references only in the editable copy. Older approved snapshots are not rewritten, and adopting references without a content change does not alone create a revision. Renaming an outcome code, section heading, legend code or course title retains its mappings. The references are local snapshot keys, never CAIS identifiers.

Manual/PDF entry, working drafts, proposals, approval and publication use the same snapshot pipeline and shared JSON Resource. Map-only edits count as revision changes. Earlier approved versions, original PDFs, source extraction, subjects and scheduling references remain intact. No tables, migrations, dependencies, routes, program ownership mappings or permission boundaries were added.

## Conditions (If / Then)

- If no map is included:
  - Then old records remain readable/downloadable and the existing submission rules are unchanged.
- If a map is being drafted:
  - Then incomplete headings, legend descriptions and unassigned subjects can be saved. Blank cells are valid at every stage.
- If a version with a map is submitted or approved:
  - Then it needs a map title, at least one fully described legend symbol, at least one named heading, at least one selected subject assigned to a valid heading, and defined program outcomes.
- If a cell references an unknown outcome, legend or subject, a heading references an invalid parent, or identities repeat:
  - Then Laravel rejects the save independently of browser controls. Legend symbols are distinct ignoring letter case.
- If a heading is removed:
  - Then the editor confirms removal of it and its subheadings. Affected subjects retain their cells and become unassigned until placed elsewhere.
- If a legend symbol is removed:
  - Then the editor confirms clearing every cell that uses it; remaining choices do not shift to a different symbol.
- If an outcome or subject is removed from the curriculum:
  - Then its draft map rows/selections are pruned and a status note reports the change. Unrelated selections retain their identities.
- If a subject is removed only from the map:
  - Then the checklist keeps it. Removing the map affects only the editable version and requires confirmation.
- If there are more than 30 legend definitions, 100 headings, 500 selected subject occurrences, or 100 outcome columns:
  - Then the map save is rejected. Symbols use up to 8 non-whitespace characters; headings/legend meanings use up to 255 characters. Map section numbers use the existing dotted-number format, up to 32 characters.

## Sequences (Typical Flow)

1. Define PEOs, outcome sections and coded outcome statements, then enter/import the subjects.
2. Enable Include a curriculum map in this version and enter its heading/optional number.
3. Define the legend symbols and meanings, then create headings/subheadings.
4. Choose a heading and add a selected subject or all subjects matching the search. Arrange subjects through the disclosure when needed.
5. Select the legend values in the course-to-outcome grid. Save incomplete progress or review the completed curriculum and submit it.
6. OLOI reviews the outcomes, map and checklist together. Approval creates the official snapshot; Admin/Chair revisions retain the earlier approved version under existing permissions.

## Presentation

The initial table header contains only Subjects and grouped outcome-section titles. Outcome codes appear on main heading rows, without a separate code row above the first heading. This applies to the editor, saved catalog and PDF, including continuation table headers.

November 11 usability refinement: the editor presents four explicit steps (legend, headings, subjects, mapping) and a next-step status message. Number/title, symbol/meaning and heading-label/title pairs share CSS grid rows for their labels, controls and validation messages, so wrapped labels/errors cannot offset adjacent inputs. Legend removal actions occupy the control row; narrow screens stack the fields/actions. The subject destination appears before the optional filter, disabled add actions explain their prerequisites, and adding one subject requires an actual selected subject. The bulk label states how many matching subjects it will add. Empty-map messages distinguish missing outcomes from missing mapped subjects.

Successful single/bulk subject additions announce the subject title or count and destination inline. They clear the filter and selected subject, return focus to the filter, and retain the destination for the next addition. This confirms the local edit; saving the draft remains a separate action. Outcome codes repeat on each main heading row in the editor, saved view and PDF; subheading rows contain only their label across the table.

The editor uses shared CLSU controls and locally scrolling tables with sticky outcome headers and subject titles. It pages the editable grid at 20 subjects to limit control density; definitions and assignments remain available in the same editor. The saved view displays the full map. Labels identify each subject/section/outcome cell, and legend meanings accompany the native selection options.

The PDF inserts a separate map section before Program of Study. It repeats grouped column headers across pages and prints the selected user-defined legend. Short codes use groups of up to 24 outcome columns; longer outcome/legend codes use groups of up to 12. Extra column groups repeat the relevant subject rows without truncation. This first version does not automatically extract curriculum maps or guess instructional levels from course names.

## Verification

The follow-up initial-code-row removal passed all 57 JavaScript tests and 8 map-specific PHP tests (74 assertions), plus Blade compilation, JavaScript syntax, whitespace and source-detector checks. The isolated PDF rendering confirms a single grouped header followed directly by the main heading with its codes. Current desktop/mobile browser captures remain unavailable, so browser review remains `recapture`.

November 11 editor refinement: all 57 JavaScript tests passed, including single/bulk addition feedback, reset behavior, destination prerequisites and heading-code placement. All 8 map-specific PHP tests passed (68 assertions), including main-heading/subheading markup in both display modes; the production CSS build and Blade compilation passed. An isolated illustrative PDF table was rendered and visually checked: codes align with their outcome columns on main headings only. The scratch PDF, image and script were removed afterwards. The finish review remains `recapture`: current desktop/mobile browser captures could not be obtained because the browser host was unavailable. The editor changes therefore still need rendered browser review.

Initial map implementation: the full PHP suite passed 171 tests (3,455 assertions), with 2 external-fixture tests skipped. All 56 JavaScript tests, the production CSS build, Pint, Blade compilation, changed-module syntax and whitespace checks passed. The detector reported no findings on the new web partials/module. Coverage also includes PDF-review map persistence without rewriting raw extraction, and adoption of missing outcome references without creating a spurious revision.

The example PDF at `output/pdf/curriculum-map-preview.pdf` is ignored by Git and clearly labels its selections as examples. Its 64-subject, 22-outcome map was rendered and visually checked on pages 5-6: grouped headers repeat, categories/subcategories align, registered symbols stay in their cells, and Program of Study follows on page 7. The preview was prepared from in-memory copies; it does not populate the live catalog. Temporary source/review images and the review script were removed. The finish reviewer returned `recapture` for missing desktop/mobile web captures; the documenter confirmed that the feature inherits existing controls/tokens. The affected five-section shortcut documentation was updated without repairing unrelated metadata drift.

Behavior checks cover custom symbols, incomplete drafts, draft resume, same-title subjects, repeated codes in different outcome groups, invalid/foreign references, duplicate/cyclic definitions, renamed content, blank cells, map-only revisions, approval revalidation, immutable approved history, combined export order and wide-map continuation. Browser interaction review is outstanding: the browser host was unavailable and Windows Computer Use stopped because it could not verify the current browser URL. Source checks and rendered PDF review are separate evidence; no live records are populated for demonstration.
