# Program components and outcomes

Program Educational Objectives, outcome statements and their relationship tables are saved, revised, reviewed and approved with the curriculum checklist.

## Scope and decisions

Alignment follow-up: PEO and outcome-section number/heading pairs share label, input and error grid rows, keeping inputs level when labels wrap. All section-number controls use the same desktop width; mobile fields stack at full width. This restores alignment only, without reintroducing extra subheadings or prefilled examples.

New component inputs start empty: example numbers and the PEO heading are placeholders only, never submitted defaults. Explicitly saved field values still populate resumed drafts. This supersedes the earlier prefilled PEO heading; the existing requirement to enter a heading before submission remains.

November 11 correction: the extra multiline subheading feature and its layout changes were rolled back. Number the two main headings through `programObjectives.number` (PEOs) and `programObjectives.outcome_number` (Program Outcomes), for example 3.1 and 3.2. Existing outcome sections retain their own number/title (for example 3.2.1); PEO items retain numeric list order and outcome statements retain their entered codes. The optional main outcome number uses the same 32-character document-number validation and cannot duplicate the PEO or an outcome-section number. It persists through drafts/revisions and appears in catalog/PDF headings. Older records stay unnumbered; missing versus blank alone is not a revision change.

Verification: 15 program-outcome PHP tests (125 assertions), 22 publication PHP tests (252 assertions), and 7 JavaScript tests passed. CSS build and Blade compilation passed; targeted Pint formatting applied. Rendered visual verification remains pending.

The PDF presentation follows the supplied BSIT document: numbered PEO narrative, indented justified outcome statements under italic section headings, separate compact checkmark matrices, then Program of Study on a new page. PEO narrative numbering reflects objective order; screen labels and relationship columns retain PEO 1/2/etc. Component text reflows for printing without rewriting saved strings. Entered section headings/numbers remain authoritative. See `MD/23_Approved_Checklist_Downloads.md` for the print rules and visual verification.

The latest November 10, 2026 direction starts with the Program Components section. Users define Program Educational Objectives (PEOs), then create their own outcome sections and statements, then complete the relationship tables, before preparing the checklist. PEOs and outcome sections are ordered lists. Actual PEO count determines the number of checkbox columns. Five PEOs and three outcome sections are source examples, not fixed rules. Optional introductions preserve the document's wording without assuming a particular post-graduation interval.

Users choose each section's heading and may enter its document number, such as `3.2.1` or `3.2.2`. New forms start with no preset sections. Add outcome section, Move up, Move down and Remove section control the section list; outcomes are added inside each section. Section numbers remain as entered when sections move, rather than being silently renumbered.

The Program Educational Objectives heading also has an optional section number (`programObjectives.number`), such as `3.1`. Entry, draft resume and revisions retain the entered number; the catalog and PDF prepend it to the PEO heading. It uses the same document-number format/32-character limit as outcome section numbers, and cannot duplicate an outcome section number (ignoring a trailing period). Individual PEO labels and checkbox identities are unchanged. Older snapshots without the field display the unnumbered heading; an omitted versus blank number alone does not create a revision, while changing the number is an edit.

Users also enter the PEO section heading in `programObjectives.title`, beside its optional number, matching the outcome-section fields. It starts as Program Educational Objectives and accepts up to 255 characters. A cleared heading can be saved in an incomplete draft, but must be filled before submission; older snapshots without this field keep the original heading. Custom headings persist through drafts/revisions and appear in both the catalog and PDF, with literal markup escaped. Heading-only edits count as changes; adding the unchanged default heading to an older snapshot alone does not. PEO item labels and relationship keys remain unchanged.

This supersedes the earlier fixed three-group/standardized-ITE-heading direction. Earlier saved `all_programs`, `ite_disciplines` and `program_specific` groups remain readable. When an earlier draft/revision opens, its recorded groups become editable section definitions without changing stored approved snapshots or inventing missing sections.

Each outcome has a code, one outcome `statement`, and checked `peo_ids`. The relationship table automatically displays that statement as read-only text; the user only checks its PEO relationships there. Statement edits update the matching table row immediately without changing its checks. The catalog and combined PDF reuse the same statement. This supersedes the earlier separate table-description input. Existing `description` values remain in saved data for compatibility and supply table wording only for older rows without a recorded `statement`; they cannot override an explicitly blank statement. Sections belong to a curriculum version, not to a shared editable program-wide template. Source statements, headings and PEOs are entered by the user, not inferred. The curriculum map is now implemented separately with user-defined legend values; CMO comparison components and resource requirements remain future work.

Outcome rows may now carry a local UUID for curriculum-map references. The editor prepares these references in editable copies; older approved snapshots are not rewritten. Changing a code or moving its section does not move mappings onto another outcome. The map follows the outcome relationship tables and precedes the checklist in the saved view/PDF; see `MD/25_Curriculum_Map.md`.

## Files Used (Source of Truth)

- Validation and data: `app/Services/Curriculum/Validation/ProgramOutcomes.php`, `app/Data/Curriculum/ChecklistSubmission.php`, and the existing Entry, Import, Draft and Revision Requests.
- Storage: `app/Services/Curriculum/Import/ImportStore.php`, `Import/EntryService.php`, `Draft/WorkingDraftStore.php`, `Revision/RevisionService.php`.
- Submission and approval: `app/Services/Curriculum/Draft/ProposalStore.php`, `Approval/ApprovalService.php`.
- Page preparation: `app/Factories/Curriculum/PageFactory.php`, `CatalogPageFactory.php`.
- Entry: `resources/views/curriculum/shared/entry/partials/program-outcomes.blade.php`, the manual/PDF entry views, `public/js/entry/program-outcomes.js`, `public/js/entry/entry-page.js`. `public/js/shared/uuid.js` supplies the existing UUID generation logic shared with checklist prerequisites.
- Display/export: `resources/views/curriculum/shared/catalog/partials/program-outcomes.blade.php`, `catalog/curricula.blade.php`, `catalog/pdf.blade.php`, `app/Services/Curriculum/Export/ChecklistPdf.php`.
- Tests: `tests/Feature/ProgramOutcomesTest.php`, `CurriculumPublicationTest.php`, `CurriculumImportTest.php`, `CurriculumDownloadTest.php`, `CurriculumAccessTest.php`, `tests/js/program-outcomes.test.js`.

## Storage and version preservation

Working drafts retain `programObjectives` and `programOutcomes` in their existing JSON payload. Manual/import records, proposals and official publications retain `program_objectives` and `program_outcomes` in the existing source snapshot. Component definitions contain `introduction`, `outcome_introduction`, ordered PEO `items` and ordered outcome `sections`. Each section has a stable local `id`, optional `number` and `title`; its outcomes are keyed by that ID. PEO labels are derived from list order; checked relationships use the PEO UUID. Moving or renaming a section never reassigns its outcomes, and removing a PEO never shifts checks to another objective. These IDs are local snapshot keys, not CAIS IDs. There are no new tables, migrations, dependencies, routes or host CAIS mappings.

The existing typed checklist submission carries outcomes between the request and service. The existing shared JSON Resource, route Gates, record access, ownership, duplicate-save locks and optimistic revision checks remain authoritative. Outcomes do not alter checklist unit calculations or scheduling subjects.

## Conditions (If / Then)

### Drafts and validation

- If a draft has missing PEOs/groups, blank statements or unchecked relationships:
  - Then it can be saved and resumed. Saving a reviewed checklist does not bypass the outcome-completeness requirement at submission.
- If a curriculum is submitted, or a submitted record is approved:
  - Then at least one PEO with a description and at least one named outcome section are required. Each defined section needs at least one outcome, and every outcome needs a code, statement and at least one checked PEO. A duplicate table description is not required. The user explicitly required a checked relationship for every outcome.
  - Then invalid outcomes return field errors without changing approval status or creating an official version.
- If a code repeats within a section, ignoring letter case:
  - Then the save is rejected. The same code may appear in another section.
- If a code is provided:
  - Then it is a string of at most 16 characters, begins with a letter or digit and uses only letters, digits, periods, underscores or hyphens.
- If there are more than 100 PEOs/sections, a section contains more than 100 outcomes, a section heading exceeds 255 characters, an introduction/statement/description exceeds 4,000 characters, or malformed fields/unknown row attributes are supplied:
  - Then Laravel rejects the payload independently of browser controls.
- If the selected program changes:
  - Then entered section headings and outcomes remain available, and review confirmation is cleared. User-entered titles are not automatically replaced by an ITE or program-specific heading.
- If an optional section number is supplied:
  - Then it uses digits separated by periods, up to 32 characters, with an optional trailing period. Duplicate nonblank numbers are rejected, treating a trailing period as equivalent.
- If a section ID repeats, or outcomes reference a removed/undefined section:
  - Then Laravel rejects the save, including unfinished drafts.
- If a section is renamed or moved:
  - Then its outcomes and PEO links stay under the same stable section ID. The list and relationship tables use the new heading/order.
- If a section is removed:
  - Then the editor confirms removal of that section, its outcomes and their checked relationships from the draft. Other sections remain intact.
- If a PEO, statement or relationship is edited, added or removed:
  - Then review confirmation is cleared. Removing a populated row requires confirmation.
- If a PEO is removed in the editor:
  - Then its checks are removed from the draft, and other checks retain their original objective identity. The remaining PEO labels reflect the new list order.
- If a supplied PEO identity repeats, or a relationship references a nonexistent/removed PEO or repeats the same PEO:
  - Then Laravel rejects the save, including unfinished drafts. The browser cannot invent relationships to another curriculum's definitions.

### Roles and revisions

- If a Chair prepares an assigned program's draft:
  - Then outcomes use the same edit/save/submit permissions as its checklist.
- If Admin edits an approved curriculum:
  - Then its outcomes and checklist are copied into the existing proposal workflow. Admin can resume its own editable proposal.
- If only a section heading, number/order, PEO, introduction, statement or checkbox changes:
  - Then the change counts as an edit, including when responding to returned remarks.
- If a proposal is submitted:
  - Then editing is locked. OLOI views the saved outcomes and checklist and approves or returns them together.
- If OLOI approves a proposal:
  - Then the official version contains both parts. Previous approved snapshots and historical subject IDs remain intact.

### Existing records and PDF imports

- If an existing approved version has no PEOs, statements or outcomes:
  - Then its original snapshot is retained and remains viewable/downloadable under existing permissions. The screen states that no outcomes were recorded.
  - Then any newly submitted revision must complete the PEO list, its defined sections and their relationships. Existing table descriptions are retained; missing statements and PEOs are not inferred from them. Adapting legacy section metadata without a semantic edit does not create a revision by itself.
- If a PDF is extracted:
  - Then the current extractor still reads the Program of Study only. The user enters program components in the review form; no automatic PEO/outcome extraction is claimed.
  - Then the original PDF and raw extraction remain unchanged and separate from entered outcomes.
- If an approved curriculum PDF is downloaded:
  - Then the existing Dompdf export includes PEOs, grouped outcome statements, relationship tables with checkmarks, and the checklist, in that order. Matrices with more than six PEOs continue in labelled column groups; their actual PEO count is not truncated. Missing content is not fabricated in older exports.
  - Then Blade escapes outcome text; literal markup is never executed.

## Sequences (Typical Flow)

1. A Chair chooses the college/program, defines PEOs, creates/names the outcome sections and adds their statements, then checks the applicable PEOs in the automatically populated relationship tables before building or reviewing the checklist.
2. The Chair can save incomplete work and resume from Drafts.
3. The Chair reviews the saved content and completes the PEOs, each defined section and each outcome's checked relationships before submitting the curriculum to OLOI.
4. OLOI reviews both parts and approves or returns the same proposal.
5. Admin can start a revision from an approved curriculum, edit the copied content and submit it through the same review flow.

The layout extends the existing CLSU entry and catalog surfaces using shared tokens, controls and section navigation. JavaScript remains a browser ES module in `public/js/`; Vite still builds CSS only. See `docs/curriculum-module.md`, `docs/design-reference.md` and `MD/23_Approved_Checklist_Downloads.md`.

## Verification

Editable PEO heading follow-up: 57 affected PHP tests passed (1,923 assertions), with 2 external-fixture tests skipped; all 50 JavaScript tests passed. Pint, Blade compilation, module syntax and whitespace checks passed; the changed web sources had no detector findings. Coverage includes custom heading draft/resume, blank draft versus submission validation, malformed/overlong headings, heading-only revisions, unchanged default legacy compatibility, and escaped custom catalog/PDF headings. A synthetic PDF was rendered and visually checked; review files were removed. Browser visual review remains `recapture` because access is unavailable; the documenter found no design-system changes.

PEO heading-number follow-up: 56 affected PHP tests passed (1,909 assertions), with 2 external-fixture tests skipped; all 50 JavaScript tests passed. CSS build, Pint, Blade compilation, module syntax and whitespace checks passed. Coverage verifies draft persistence, legacy omission/blank compatibility, invalid/duplicate numbers, number-only revision edits, unchanged original snapshots, and numbered catalog/PDF headings. A synthetic one-page PDF was rendered and visually inspected with the numbered PEO heading and unchanged item/matrix labels; its temporary files were removed. Browser desktop/mobile review remains `recapture` because access is unavailable. The source detector found only existing monochrome PDF color advisories, intentionally retained under the user's print reference. No new design-system rules were needed.

After removing the duplicate table input on November 10: 53 affected PHP tests passed (1,862 assertions), with 2 external-fixture tests skipped; all 49 JavaScript tests passed. CSS build, Pint, Blade compilation, module syntax and whitespace checks passed. New coverage verifies submission and draft persistence without a second description, statements taking precedence over legacy duplicate text (including explicitly blank statements), statement-only revision edits, and the same statement appearing in the PDF list and both continued PEO column groups. A one-page synthetic PDF was rendered and visually inspected: statement wording matches the matrix, checkmarks align, and the checklist follows without overlap. Its temporary review files were removed without adding records to the live catalog. Desktop/mobile browser review remains `recapture` because browser access is unavailable. The documenter confirmed that no design-system changes are needed.

Verification on November 10 after user-defined sections: the full PHP run passed 157 tests with 2 external-fixture tests skipped (3,210 assertions); all 48 JavaScript tests passed. A final validation-label follow-up passed all 52 affected PHP tests (1,854 assertions), including messages that use readable field names instead of internal section IDs. The CSS build, Blade compilation, Pint, changed-module syntax checks and whitespace checks passed. Coverage includes empty new forms, custom section counts/headings/numbers, incomplete drafts, section moves/removal without reassigned outcomes or checks, rejected orphan/duplicate definitions, legacy snapshot compatibility, no spurious revision from legacy metadata adaptation, custom-section revision preservation, PEO validation, submission/approval and combined PDF output.

The current one-page synthetic PDF fixture with two custom numbered sections was rendered and visually inspected: the user-entered headings/numbers/order appear in both the statement lists and relationship tables, checkmarks align with their PEO column and the checklist follows cleanly. Earlier five-page/eight-PEO pagination verification remains covered by the continued-column PDF regression. No fixture was added to the live catalog. Browser review remains open: the browser host was unavailable and native Computer Use stopped because it could not verify the current browser URL. The finish reviewer returned `recapture` for missing desktop/mobile form captures. The source detector reported no findings on the component partials/module. No new design-system rules were needed; pre-existing design sidecar/surface-brief drift was left unchanged.

No production migration, live curriculum edit, commit or merge was performed. The feature remains on `feature/program-outcomes` for review.
