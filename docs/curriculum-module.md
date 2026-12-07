# Curriculum module

## December 7 checklist table in the subject editor

The user's request (Dec 7, 2026): while editing a checklist, each semester should look like the read-only checklist,
with an Edit button column. Manual entry, Import and Edit draft now show each semester's subjects as the read-only
checklist table (Catalog code, Descriptive title, Lecture units, Laboratory units, Total units, Prerequisites) plus an
Edit column. **Edit** opens the pop-up subject editor in every mode; before, only Edit draft used the pop-up, and
Manual entry and Import opened the subject in place. **+ Add subject** and **+ Add elective slot** open the pop-up for
the new subject: Cancel removes it, and after Apply the cursor returns to **+ Add subject** for the next one.
Semesters take one full row each, because the table needs about 1024px; on narrow screens it scrolls sideways and the
Edit column stays at the right edge. A blank code or title shows "No code" / "No title", and blank units and
prerequisites show "—". Prerequisites show the text the saved checklist will show: the chosen codes, then "; " and
any typed text. A subject that is not finished shows "Unfinished" under its title. A refused save, or the browser's
check of a code or units, opens the pop-up on the earliest subject with a problem (unless an earlier step also has an
error; that step is shown instead). The error list's **Locate course** buttons open the pop-up too, and so does the
browser's own check of any other subject field (such as Import's PDF page). Showing a field's error no longer
un-hides its whole step (`revealDisclosure` in `public/js/shared/disclosures.js` leaves `[data-step]` to the stepper),
so a refused save with errors on two steps no longer shows both steps at once. The semester
header now reads "10 subjects · 2 unfinished"; the "·" used to show as "?". Only the browser side changed: saving,
validation and stored data are unchanged. Implementation: `public/js/entry/editor-sections.js` (`subjectTable`,
`subjectCells`), `public/js/entry/entry-page.js`, `public/js/entry/prerequisites.js` (`prerequisiteText`) and
`resources/css/app.css`. Design: `docs/superpowers/specs/2026-12-07-checklist-table-editor-design.md`.

## December 7 unusual source codes can be corrected

The user's request (Dec 7, 2026): the Civil Engineering slot `CENGR 44 _4` (the PDF prints it over two lines, and the
import joins them with a space) could not be fixed, because a saved or imported code that does not split into a prefix
and a catalog number was always kept as printed. Such a code can now be replaced by a valid code. In the subject
editor both boxes start empty and the note shows the printed code: left empty, the code stays as printed; typed, the
prefix and catalog number replace it. Another unusual code is still refused with "This source code has an unusual
format. Keep it as printed, or replace it with an alphabetic prefix and a catalog number." The replacement is checked
like a new subject (catalog number rules, placeholders only for elective slots). An unusual code has no readable
prefix to lock, so this holds in a proposal based on an approved curriculum too; once the corrected version is
approved, its prefix is locked like any other. `CourseIdentity::validate()` and `courseCodeError()` /
`combineCourseCode()` in `public/js/entry/course-code.js` share the rule. No saved code changed. On Dec 7 the saved
records held 9 such codes, e.g. `CENGR 44 _4`, `EN 5CI 1100` and `SOCSC 1 2115`. The import still joins
`CENGR 44` and `_4` with a space.

Later the same day the user found the prefix box refused a whole code typed into it (letters and spaces only), and
asked that it accept one, underscores included. The prefix box now takes a whole code, typed or pasted: once its
value is a prefix and a number (`CENGR 44_4`, `ITELEC ____`, `ENSCI 1100`), the number moves to the catalog number
box and the cursor follows, so typing carries on there (typed key by key, it splits at the first digit or underscore).
The number box rule still applies: underscores only for elective slots. `splitTypedPrefix()` in
`public/js/entry/course-code.js` does the split. A value that is neither letters nor a whole code is refused with
"Type the prefix here and the catalog number in the next box, or type the whole code, e.g. CENGR 44_4."

The user then asked to remove the hint under an elective slot's number box ("Use the printed number or placeholder,
e.g. 4____ or 44_1. Each slot remains a separate entry.") and to make the two boxes symmetrical. The hint is gone; the
slot rule still shows as an error when the number is wrong. The number box is labelled "Catalog number" for every
subject (no longer "Catalog number / placeholder", which wrapped to two lines), the two boxes are bottom-aligned
(`items-end`), and the example inside the box is short enough to fit: `e.g. 44_1` for a slot, `e.g. 1100` otherwise
(`catalogNumberField()` in `course-code.js`).

## December 7 effective year: type both years

The user's request (Dec 7, 2026): the Effective year dropdown had no way to add a school year outside its list
(2024-2025 up to two years ahead), so an older curriculum, such as one from 2018-2019, could not be entered. The user
chose typing (over a calendar-style year grid), no lower or upper limit, and two boxes where both years are typed
(a first version filled in the second year by itself; the user found that unintuitive). Both entry forms now show
`[ first year ] – [ second year ]`. The boxes keep digits only, four each; pasting text with two years, such as
`SY 2018-2019`, fills both. A hidden `effectiveYear` field carries the saved value (`2018-2019`), so saves send the
same field as before. The server accepts blank or two four-digit years where the second is later than the first
(`2024-2026` is fine; `2024-2024` and `2027-2026` are refused with "The second year must be later than the first,
e.g. 2024 and 2025."). One box blank or a short year is refused with "Enter both years as four digits, e.g. 2024
and 2025."; it is never saved as blank. The order message also shows while typing, once both years are complete.
Files: `Validation/EffectiveYear`, `entry/partials/effective-year.blade.php`, `public/js/entry/effective-year.js`.
Design: `docs/superpowers/specs/2026-12-07-effective-year-typed-design.md`.

## December 7 slot codes with digits after the underscores

The user's request (Dec 7, 2026): Civil Engineering prints its PCS elective slots as `CENGR 44_1` to `CENGR 44_4`, so
these codes must be allowed. An elective slot's number is now digits, one run of underscores, then digits, up to
12 characters in all (`4____`, `____`, `44_1`). Letters after the underscores (`44_A`), a second run of underscores
(`4_5_6`) and a spaced letter suffix are still refused. These codes are still for elective slots only, and the PDF
import already marks a code with an underscore as an elective slot. `CourseIdentity::split()` and `splitCourseCode()`
in `public/js/entry/course-code.js` share the rule. `catalogNumberCanBeTyped()` is the check that runs on each
keystroke in the number box. Imported `CENGR 44_1` rows are now split into prefix and number and can be edited,
where before they were kept as an unusual format. No saved code changed: none had digits after the underscores.

## December 6 curriculum per major

The developer's choice (Dec 6, 2026, "pick by major, with a default for undecided students"): CAIS picks the newest
usable curriculum per program **and major**. `curriculum_versions.major_id` (migration
`2026_12_06_000001_add_major_to_curriculum_versions.php`, filled from each publication's major) records the major, and
`Publisher` writes it for new curricula. For programs whose students choose a major later (Biology, BS Math), the
Super Admin's **Students without a major** page saves, per program, the major whose curriculum undecided students
follow (`curriculum_undecided_majors`). The rule lives in `App\Services\Curriculum\Catalog\EffectiveCurricula` and,
as SQL for CAIS, in `docs/curriculum-erd.md` ("Picking a student's curriculum"). BSIT is one curriculum with its
majors inside and keeps working as before. The CAIS reader marks the newest usable curriculum of each major Active.
This closes the "Still open" note in the next section.

## December 6 usable after OLOI and CHED approval

The user's rule (Dec 6, 2026): a curriculum can be used once it is approved by OLOI and by CHED. When OLOI records
**Approved by OLOI and CHED** (or **Approved by CHED** from Waiting for CHED), `ApprovalService` sets the curriculum's
`curriculum_versions.status` to `1` in the same transaction, for proposals and for older publications alike. Earlier
approved versions keep their status, so students already on them can stay; CAIS's current curriculum is still the
newest usable one per program (per program and major since the later Dec 6 change above). Waiting for CHED stays `0`; Reset to Draft and Delete set `0`, as before. The BOR
Resolution No. is not a condition. This supersedes the older notes below that approval does not activate and that
activation needs complete BOR/CHED requirements. Still open at the time: CAIS picked per program, not per major, so programs whose
majors share one course ID (BSBA, BSEd, BTLEd, Biology, Mathematics) could have only one current curriculum (closed by
"December 6 curriculum per major" above).
Rules: [Approval stages](../MD/28_Approval_Stages.md).

## November 30 prefix lock only after approval

An alphabetic prefix is locked only once its subject is in an approved version. Before that (the PDF review and drafts that were never approved, including their later edits) the Chair can correct a prefix misread from a PDF, such as `ENTREF` to `ENTREP`. In a proposal based on an approved curriculum, the subjects from the approved version keep their prefix; subjects added in the proposal stay editable. `RevisionService::prefixLockedIndexes()` lists the locked rows; the editor (`data-locked-prefixes`) and the save (`CourseIdentity::validate`, `lockedIndexes`) use the same list. Codes with an unusual format are still kept as printed (changed December 7: they can now be replaced by a valid code, see "December 7 unusual source codes can be corrected"). The catalog number box no longer shows a standing hint: its rule appears only as an error when the number is wrong (elective slots kept their placeholder hint until December 7, when the user had it removed).

## November 25 module login

The module has its own email-and-password login, switched by `CURRICULUM_OWN_LOGIN` (off unless set; when off, the host CAIS session decides who is signed in, as before). With it on, guests go to `/login` (5 tries per minute per email and address), everyone has Change password and Sign out in the top bar, and the Super Admin can **Add user** (with a temporary password the person must replace at first sign-in), **Reset password** and **Deactivate / Reactivate** accounts on Manage access. Accounts are never deleted. Sign-ins and account changes are recorded in `storage/logs/auth-*.log`. The migration `2026_11_25_000002_add_login_fields_to_users` adds `users.must_change_password` and `users.deactivated_at`; `php artisan curriculum:set-password <email>` gives the first user a password. Rules: `MD/32_Login_and_Accounts.md`. Design: `docs/superpowers/specs/2026-11-25-module-login-design.md`.

## November 25 role split

The module now has five roles: **Super Admin** (new: Manage access, version numbers, deletion, and everything the OAD Admin and OLOI Approver can do), **OAD Admin** (was `ADMIN`: OAD details, review management, downloads), **OLOI Approver** (was `OLOI`: the review and CHED decisions, and now every PDF download), **OLOI Viewer** (new: views everything, downloads and decides nothing) and **Department Chair** (unchanged). Downloads need the new `curricula.download` permission. The migration `2026_11_25_000001_rename_curriculum_roles` renames the stored roles so existing accounts follow; `php artisan curriculum:make-super-admin <email>` makes the first Super Admin. Where this conflicts with older sections below (who manages access, who downloads, OLOI not downloading), this section wins. Rules: `MD/31_Roles_and_Permissions.md`. Design: `docs/superpowers/specs/2026-11-25-role-split-design.md`.

## November 24 Program of Study for CHED and Final Version

Two Program of Study outputs replace the single "Program of Study for CHED Notation" PDF, both following the user's CLSU templates exactly (Libre Franklin, the OVPAA heading, BOR Res. No., Effective AY, one table per semester with a NOTE row, Elective Courses, form code and Page X of Y in the footer). **For Submission to CHED** is the Contents Noted checklist: downloadable only while a curriculum is Waiting for CHED, by OLOI, Admin and the program's Chair, with the Chair's semester comments in the NOTE rows. The **Final Version** is the existing download for approved curricula; it adds "Contents Duly Noted by the Commission on Higher Education (CHED) on MM-DD-YYYY," and leaves the NOTE rows blank. The program components and curriculum map are no longer printed (a later part of the work); this supersedes the PDF parts of the November 10 sections below. Admin enters the BOR Resolution No. from Waiting for CHED on (the details box is now "Details for the Program of Study and OAD Checklist"), and OLOI enters the date CHED noted the contents when recording CHED's approval; Admin can correct it. Needs the CAIS migration `2026_11_24_000002_let_oad_details_belong_to_proposals` before the code runs on a database. Rules: `MD/23_Approved_PDF_Downloads.md`. Design: `docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md`.

## November 19 entry stepper

Manual entry, Edit draft and Import now show one step at a time instead of five stacked sections, because a colleague found the single page too crowded. The steps are 1 Curriculum details (Import: Program and document), 2 Program components, 3 Subjects (Import: Review subjects), 4 Curriculum map, 5 Review and submit. Subjects now come before the map, because the map is built from the subjects. The step bar at the top and **Back / Next** at the bottom move between steps. Steps 2–5 unlock once a college and program are chosen, or on Import once the PDF has been read. After that, any step can be opened in any order. While Next is locked, a note beside it says what is missing (the college/program choice, or "Extract the Program of Study to continue"). Pressing Enter in a field does not submit the curriculum from an earlier step. The step bar (from 40rem) and the Save unfinished draft / Back / Next bar (every size) stay pinned while scrolling. In the Subjects step, semesters sit two to a row on wide screens in every mode, and the inline subject editor sizes its fields to its semester card (superseded on December 7, 2026: semesters take one full row each, as a checklist table, and subjects open in the pop-up editor; see above). **Save unfinished draft** is under every step; on Import it waits until the PDF has been read. A rejected save opens the earliest step that has an error and focuses the field. After an unfinished save reloads the page, the page reopens on the same step. A resumed draft reopens its last step once its program has loaded. A fresh page always starts at step 1, and a submitted curriculum's page starts at step 1 again. On Import, step 1 locks once the PDF has been read. Before, editing any step-1 field, even the Curriculum name, silently cleared the extracted subjects. Now **Change program or document** asks first, because it clears the extracted subjects, every correction to them, and the subjects placed in the curriculum map (program components and the map's legend and headings stay). Then it unlocks step 1 for a new extraction (`public/js/entry/import-source.js`). Only the browser side changed: saving, validation and stored data are unchanged. Implementation: `public/js/entry/stepper.js`, `public/js/entry/entry-page.js`, and the partials `stepper-nav` and `stepper-footer` in `resources/views/curriculum/shared/entry/partials/`. Design: `docs/superpowers/specs/2026-11-19-entry-stepper-design.md`.

## November 16 Admin management

Admin can now delete individual remarks and reset an approval/review status to Draft from the curriculum detail. Reset clears approval date and activation, while retaining version numbers, content and remarks. Remark deletion removes the selected text from its source record, including inherited history, and retains decision metadata and an action audit. Confirmations, permission checks and stale-review tokens protect both actions. Previously approved versions reset to Draft remain visible and retain their version-number reservation. See [Admin management](../MD/26_Admin_Curriculum_Management.md).

Version reset now ignores deleted versions when checking duplicate numbers. Archived records remain unchanged, and subsequent approval numbering follows the remaining live version numbers. This fixes resetting a remaining V3 to V1 after deleting its earlier versions.

Deleting curricula preserves the current catalog filters, sorting and page instead of returning to the unfiltered list. Both deletion forms carry the rendered state; the server builds an internal catalog destination from allowlisted filters and clears record-specific selections.

Admin now sees all catalog statuses and defaults to All versions. It cannot edit curriculum contents or create revisions. Curriculum details provide Set version / Reset to V1 for numbered records and Delete curriculum for selected versions or a whole series, including open proposals. Deletion archives records and retains subjects, source PDFs and scheduling references. Version changes preserve approval and activation, reject duplicate numbers among non-deleted records within the same series and stale requests, and record the actor/time. Open proposals must be resolved before their series is renumbered; proposals themselves receive official versions on approval. The local role seeder has been applied. This supersedes older Admin revision descriptions below; see [Admin management](../MD/26_Admin_Curriculum_Management.md).

## November 11 main program-component numbering

Number/heading pairs now share grid rows to align inputs despite wrapped labels or validation errors. The main Program Outcomes number matches the other number-field widths on desktop; mobile fields stack at full width. Placeholder-only defaults are unchanged.

New component fields use placeholder examples instead of prefilled values, including the PEO heading. Resuming a draft retains explicitly saved values; placeholder text is never saved as user input.

The optional extra outcome subheading and associated layout changes were rolled back. Main PEO and Program Outcomes headings now each support an optional document number (e.g. 3.1 and 3.2), while existing numbered outcome sections remain beneath Program Outcomes. `programObjectives.outcome_number` persists through draft/revision saves and supplies the catalog/PDF main heading. Number validation and uniqueness match the existing PEO/section fields; legacy records remain unnumbered.

## November 11 map editor usability

The map's initial header now contains only Subjects and grouped outcome-section titles. Individual outcome codes appear on the main heading rows, with no duplicate code row immediately above the first heading, consistently in entry, catalog and PDF.

Adding subjects now confirms the local edit inline, clears the filter and subject selection, and retains the destination heading for continued entry. User-confirmed outcome-code repetition applies to main heading rows only in the editor, saved catalog and PDF; subheading rows show their title only. These are display/interaction changes with no map payload changes.

The map form now has aligned shared field rows and four clear setup steps, with contextual next-action and empty-state messages. Subject selection starts with the destination heading; adding a single subject remains disabled until a subject is selected. Bulk-add labels state the matching count. Wrapped labels or validation messages no longer determine neighboring input positions. This is a frontend refinement; the map's snapshot contract, validation rules, draft/approval lifecycle and PDF data are unchanged. See `MD/25_Curriculum_Map.md` and `docs/design-reference.md`.

## November 10 curriculum map

The curriculum map from reference section 3.4 (pages 7-8) is now available in manual/PDF entry, working drafts, revisions, review and the combined export. Users define the optional map number/title, heading/subheading hierarchy and legend symbols/meanings. No I/E/D defaults are imposed. Existing outcome sections/codes generate grouped columns; selected curriculum subjects and elective choices supply descriptive-title rows. Cells select one defined legend value or stay blank. Unknown references and unregistered symbols are rejected server-side.

Map data belongs to the curriculum snapshot (`curriculum_map`) and travels through the typed submission (`curriculumMap`). Stable local outcome/subject/legend references preserve mappings through renames; duplicate titles and repeated outcome codes in different sections are not merged. Earlier approved snapshots and scheduling subject IDs are unchanged. Map-only changes create revisions, and submission/approval revalidates the definitions. The saved view and PDF place the map between outcome relationships and Program of Study. The editor shows 20 subject rows per grid page; wide PDF maps continue column groups rather than dropping columns. See `MD/25_Curriculum_Map.md` for limits, draft rules and verification. Earlier descriptions of I/E/D mapping as future work are superseded by this user-defined implementation.

## November 10 reference-based PDF presentation

The generated PDF now follows the supplied BSIT document style for the components and checklist: numbered PEO paragraphs, indented justified outcomes, italic subsection headings, compact monochrome PEO matrices and a separate Program of Study section. Narrative, relationship tables and checklist begin in distinct print sections. Tables repeat headings across pages; more than six PEOs still continue in column groups. Entered headings/numbers and saved data remain authoritative. Component line breaks reflow for printing, while checklist blank/dash values and row order remain preserved. The earlier omission of footers/page numbers is retained. No additional source-document sections or dependencies were introduced. See `MD/23_Approved_PDF_Downloads.md` for reference pages, dimensions, scope and verification.

## November 10 replaced legacy drafts

Legacy unapproved publications can have V1 labels even though no official version was approved. Editing one creates a proposal whose first approval also becomes official V1. Previously both rows remained in the catalog and both matched the latest-version filter. `Catalog/Snapshots::active()` now excludes unapproved ancestors of approved revisions from active catalog and approval/status lists. The rule follows explicit `revision_of` links within the same program and, when recorded, the same series; matching names alone never establish replacement. Pending proposals and separate curricula remain visible, and earlier approved versions remain available under the existing history filters.

`Snapshots::all()` still supplies the retained source records for authorized remarks history. `SavedCurricula` builds catalog entries/subjects from active records while preserving permitted ancestor remarks. Direct lookup of a replaced draft returns 404 to prevent an old edit/approval URL from resubmitting it. No stored snapshot, source PDF, subject row, version mapping or scheduling reference is deleted or rewritten. The rule applies to already-approved records without a migration. See `MD/Codebase_Explained.md` for the snapshot/listing distinction.

Verification: the full PHP suite passed 159 tests (3,330 assertions), with 2 external-fixture tests skipped; Pint and whitespace checks passed. Regression coverage includes a legacy draft V1 replaced by approved V1, preserved original rows and scheduling references, rejected stale edit/approval URLs, continued ancestor remarks, retained approved history, and an unrelated same-name draft. Read-only inspection of the current database confirms that the BSIT series has one active approved V1 while its older draft remains stored. No live data was modified.

## November 10 semester action refinement

Semester add controls now share a wrapping action row with consistent spacing and responsive full-width stacking. Course-row Edit affordances use the shared secondary-control styling, with explicit focus on the existing native summary. Add subject, elective-slot creation, disclosure/dialog editing and save behavior retain their existing handlers. See `docs/design-reference.md` for presentation details.

Verification: all 49 existing JavaScript tests, the CSS production build, changed-module syntax checks and whitespace checks passed. The source detector reported no findings on the changed editor modules. Browser access returned "The browser access host is unavailable", so after-change desktop/mobile visual review remains open; the finish reviewer returned `recapture`. The supplied screenshot is before-change evidence only.

## November 10 catalogue number input

(Superseded on November 30, 2026: catalogue numbers now take 1 to 7 letters or digits; see below.) The latest user direction permits 1 through 4 digits for every numeric catalogue number, including one-digit elective codes and three-digit graduate codes. Laravel validation, browser validation, the native input pattern/minimum/maximum length and inline help use the same rule. Leading zeros and entered lengths are preserved; values are not padded to four digits. This supersedes the earlier four-digit default and PATHFIT/NSTP length exceptions. Five or more digits, decimals and signs are rejected for ordinary numeric catalogue numbers. Prefix/suffix identity locks, unusual historical source-code preservation and printed elective placeholders retain their existing behavior. No stored curriculum values are rewritten.

Verification: 48 affected PHP tests passed with 2 external-fixture tests skipped (1,711 assertions); all 49 JavaScript tests, the CSS build, Blade compilation, syntax checks, Pint and whitespace checks passed. Coverage includes 1/2/3/4-digit numbers across ordinary/NSTP/PATHFIT prefixes, leading zeros, five-digit rejection, existing prefix/suffix locks, elective placeholders, completed-section detection, and an HTTP save/approval retaining `GEELC 1`. Browser interaction verification remains open; the screenshot's previous exactly-four-digit error is replaced in both browser and server validation.

## November 10 program outcomes

The PEO section has a user-editable Section heading alongside its optional number, matching outcome sections. It defaults to Program Educational Objectives, accepts up to 255 characters, and is saved with the version for catalog/PDF rendering. Blank headings can be saved as drafts and must be completed before submission. Older snapshots retain the default heading; heading-only edits count as changes without altering objective IDs or PEO checkbox links.

The PEO section supports an optional document number, such as `3.1`, using the same number format as outcome sections. It is retained in drafts and revisions and displayed before Program Educational Objectives in the saved view and combined PDF. PEO 1/2/etc. labels and their checkbox links retain their existing identities. Missing historical numbers remain blank; number-only edits count as curriculum changes.

Curriculum entry starts with Program Components: define PEOs, create outcome sections with user-entered headings and optional numbers such as 3.2.1, add their statements, then check the relationship tables. New forms have no preset sections. Users can add, rename, move and remove sections; there is no required three-group or standardized ITE heading. This latest direction supersedes the earlier fixed-group requirement. Each entered statement automatically appears as read-only text in its relationship table and is reused in the catalog and PDF. Editing a statement retains its checked PEOs; a second table description is not required. Legacy description values remain stored and serve as display fallback only for rows without a statement field. Actual PEO count generates checkable columns; each outcome must link to at least one defined PEO before submission. PEOs, section definitions, outcomes and relationships use the same versioned source snapshot as the checklist, copied into revisions and approved together. Incomplete drafts are allowed; at least one named section with complete outcomes is required to submit. Admin edits through its existing approved-curriculum revision workflow; Chairs retain assigned-program preparation and OLOI retains review/approval.

Saved PEOs, outcome statements and relationship tables appear in the curriculum detail and before the checklist in the approved PDF export, using section headings/numbers/order from the saved version. Checkmarks identify recorded relationships; wide PDF matrices continue in labelled groups of up to six PEO columns. Stable local section IDs preserve row membership during section moves, while PEO UUIDs preserve checked relationships during PEO removal/renumbering. Earlier fixed-group snapshots remain readable and become editable section definitions when opened; stored approved snapshots are not rewritten. The optional user-defined curriculum map follows these relationships. PDF component extraction, CMO comparison components and resource requirements remain future work. See `MD/24_Program_Outcomes.md` and `MD/25_Curriculum_Map.md` for fields, validation, storage and verification.

## November 9 approved checklist downloads

The latest PDF adjustment moves the program/major name above the first table and removes footers, visible page numbers and closing metadata/explanation notes. Semester totals remain in their table rows.

PDF presentation follows the user's supplied checklist screenshots: compact monochrome grids, grouped unit headers, year/semester bands, cell-aligned totals and program/page footers, without yellow highlighting. The original values and approval/access rules are preserved.

Download links use the native `download` attribute so the shared navigation loader does not block the page while the browser handles the file. Saving or cancelling the download leaves the catalog interactive.

Admin and Department Chairs (for their assigned programs) can download an approved curriculum's Program of Study PDF and OAD Checklist PDF from its detail toolbar; OLOI views but does not download (changed Nov 17, 2026; previously every role could download). Both the button and authenticated download endpoint use the same approval-only Gate. Draft, submitted, returned, removed and proposal records cannot be downloaded; activation is not required. The export uses the saved catalog version, preserves checklist values and lists elective/specialization choices separately from totals. It does not expose the uploaded source PDF. See [download workflow and verification](../MD/23_Approved_PDF_Downloads.md), including the outstanding broader program-component/resource-requirement export scope.

## November 9 readability refactor

The main catalog, approval-list, draft-page and entry-save paths now use explicit preparation steps, named dependencies and clearer variables. Unfinished editor saves share request/error handling while preserving distinct manual/PDF/revision payloads and navigation outcomes. Root Blade script selection no longer uses nested ternaries. An unreachable editor branch was removed. No routes, authorization rules, source values, schema, workflow transitions or JSON contracts changed.

The root README now points to [the developer guide](../MD/Codebase_Explained.md) (the former `MD/22_Developer_Start_Here.md` was merged into it on Nov 17, 2026), which explains the required CAIS layers in plain language and identifies concrete integration files. The long codebase walkthrough remains available. Transaction-heavy publication/revision code and PDF extraction are not claimed to be fully simplified. Host mappings and integration acceptance remain outstanding.

Verification: 136 PHP tests passed with 2 skipped (2,974 assertions), and all 43 JavaScript tests passed. Pint, Blade compilation, JavaScript syntax checks and whitespace checks passed. The navigation test now checks DOM attributes instead of depending on HTML whitespace. No migrations or live-record changes were performed; browser interaction verification remains separate.

## November 9 host portal frontend alignment

The shared workspace and controls now follow the user-supplied actual CAIS portal screenshot. This updates the visual shell across catalog, entry, drafts, approvals/status, programs and access through their shared components. It does not connect host authentication or add student-dashboard functions. See docs/design-reference.md for scope (the former `MD/21_CAIS_Portal_Frontend.md` styling log was removed on Nov 17, 2026).

## November 2 role-based controller and view organization

Curriculum controllers are grouped under `Admin`, `Chair`, `Oloi` and `Shared`, with corresponding lowercase Blade view folders. Admin owns access management; Chair owns initial entry/import and approval tracking; OLOI owns the approval queue. Catalog, draft/revision workflows, program requests, removal and submission/review transitions remain shared. The manual editor is shared with Admin revision editing, and the two role-specific approval pages reuse a single shared listing. Local role preview remains shared and local-only.

Page factories, Blade includes, shell navigation/module selection and route controller references use the new paths. Existing URLs, route names, Gates, service checks, import route-group boundaries, storage, and browser module identifiers are preserved. Requests, services and models remain organized by responsibility rather than duplicated per role. See [the codebase guide](../MD/Codebase_Explained.md) for folder responsibilities.

Verification: 136 PHP tests passed, with 2 external-fixture tests skipped (2,974 assertions). Composer autoload generation, Blade compilation, controller/route formatting, route resolution and whitespace checks passed. This structural change does not constitute a new browser visual acceptance review.

## November 2 PHP naming cleanup

The follow-up model cleanup groups `ProgramAssignment`, `RequestedProgram` (named `ProgramRequest` before Nov 17, 2026), `ProgramMajor` and `WorkingDraft` under `app/Models/Curriculum/`. Explicit table mappings preserve the existing `curriculum_program_assignments`, `curriculum_program_requests`, `curriculum_program_majors` and `curriculum_working_drafts` tables. Relationships and imports use the new namespace, with `User` remaining the shared authentication model. No schema migration or data conversion is needed. CAIS integration models remain in `app/Models/Cais/`.

Model-move verification: the full PHP suite passed 136 tests with 2 external-fixture tests skipped (2,974 assertions). Composer autoload regeneration, model formatting checks and whitespace checks passed; no old model class references remain in application code or tests.

The module keeps Laravel's existing layer folders and the `Curriculum` namespace, with shorter responsibility-based class names inside it. Examples include `AccessRequest`, `ApprovalController`, `EntryService`, `AccessScope`, `PageFactory` and `ModuleResponse`; the catalog controller is `CatalogController`. All 35 renamed classes have corresponding import, route, view and test references updated. Models, database identifiers, stored data, public routes, permissions and response payloads are unchanged. See [the codebase guide](../MD/Codebase_Explained.md) for the updated navigation examples.

Verification: 136 PHP tests passed, 2 external-fixture tests skipped (2,974 assertions), and all 43 JavaScript tests passed. Optimized Composer autoload generation, Pint, Blade compilation and whitespace checks passed. The existing `/tests` ignore rule excludes some local test files from Git; their renamed-class references were updated locally as well. This naming-only change does not establish host integration or resolve the outstanding browser acceptance review.

## October 28 department-based Chair access

The user confirmed **both primary and supporting programs** for a Chair's selected department. The access form now uses College → Department and previews linked programs/majors. Laravel validates the department's college and derives permissions from the manifest, including base/no-major choices, without granting unrelated or unmapped programs through college membership. Saving replaces previous assignments; ADMIN/OLOI retain their existing scopes. A department without links grants no program access.

The additive `2026_10_28_000001_add_curriculum_department_to_users.php` migration was applied to the local `curriculum_access` SQLite database to remember the selected local department key. Existing accounts keep their old assignments until an administrator selects a department and saves; no department is guessed from previous college-wide access. This supersedes earlier college-wide Chair access descriptions. See [department access details](../MD/19_Department_Program_Relationships.md). Full PHP suite: 136 passed, 2 skipped, 2,973 assertions; access JavaScript regression passed. Browser visual verification remains outstanding.

November 24: department chairs no longer see the explorer's **Browse by college** list or its **College** and department filters, because their catalog holds only their own department's programs. They filter by **Program**. College and department values in the URL are ignored for them. Admin, OLOI, chairs with the extra view-approved permission, and chairs without a department keep both filters. See [department access details](../MD/19_Department_Program_Relationships.md).

## October 28 department/program relationships

The user-authorized relationship reference is now implemented in the existing program manifest: 44 links (33 primary, 11 supporting) across 33 base programs and 37 linked departments. All 46 original program entries and their majors/keys remain intact. Display aliases reconcile names; Global Studies and Sports and Physical Education are added. Engineering Science, inherited from the older inventory, was removed at the user's explicit request. Three older department entries remain without inferred links, including the Institute for Sports and Leisure Studies, whose historical equivalence is unconfirmed. The complete department inventory is therefore 40 entries.

Curriculum details show department roles, and the curriculum-list **Program department** filter matches either role. The subject catalog's **Subject department** filter still uses actual subject ownership. Permissions, saved source metadata and historical IDs are unchanged. Original program names remain accepted for PDF filenames and duplicate-program detection; local reference bootstrap retains original course-name matching. No supplied seeder was installed or run, and no database migration/write was required: this uses the module's existing reference file without inventing CAIS IDs. See [department/program relationships](../MD/19_Department_Program_Relationships.md) for the data contract and remaining host integration boundary. Earlier statements that the local department/program relationships are unconfirmed are superseded; CAIS ID mapping and subject ownership remain pending.

Verification: 136 PHP tests passed, 2 external-fixture tests skipped (2,961 assertions). PHP formatting, Blade compilation and production CSS build passed. Browser visual verification remains outstanding.

## October 28 Workspace color refinement

The user requested softer gradients and more visible CLSU yellow. Primary buttons now use a near-flat Green Cobra gradient, with a solid hover state; the first catalog summary uses a pale green tint and dark text. Pale yellow identifies current navigation and the selected tab, yellow marks entry-section numbers, and semester total badges use a yellow tint. Existing review/status colors retain their labels and meanings. Shared CSS variables derive these treatments from the existing CLSU tokens. Layout, motion, JavaScript and workflows are unchanged by this color refinement. Earlier descriptions of the stronger dark-to-bright action/summary gradient are superseded. Production CSS rebuilt successfully (10.12 KB gzip); calculated foreground/background contrast for the changed treatments is at least 5.40:1. The CSS detector reported no primary findings. These are source/build checks; the outstanding browser visual review is unchanged.


## October 28 shared workspace redesign

The user-selected dashboard direction now applies across the module through `resources/views/components/curriculum/workspace.blade.php`: a pale sage canvas, rounded white panels, restrained green gradients, a compact account bar and shared navigation. The catalog uses the component directly, while `resources/views/index.blade.php` wraps entry, drafts, review/status, program requests and access screens. Revision editors identify the drafts destination as current. Existing permission checks determine which links appear; navigation does not add authorization or change the server's permission boundaries. The local role-preview screen remains separate.

The rail remains visible at 1024px and above with a 248px column. Below that breakpoint, the shared mobile drawer preserves focus containment, Escape/backdrop dismissal, inert background content, scroll locking and focus restoration. The catalog keeps its college-filter disclosure as a separate navigation slot. Program/status/sort filters, secondary-filter expansion, the responsive record list, comparison behavior, entry section shortcuts, semester grouping and bottom-right totals remain available. Catalog summary panels describe records/programs already present in the user's authorized catalog scope.

This section supersedes older visual layout descriptions where they conflict. The new shape/type rules are 16px panels, 12px inputs/navigation items, pill actions, 44px shared targets, 30px workspace headings (26px on narrow screens), 18px record titles, 14px labels and 32px summary values. Shared CLSU colors remain authoritative; the existing logo is retained and no raster assets were generated. State transitions use the shared 180ms motion settings and respect reduced-motion; page content has no entrance animation. See `DESIGN.md`, `.impeccable/design.json` and `docs/design-reference.md` for the source-grounded system.

The restyle changes presentation and navigation reuse. It does not change source values/provenance, status meanings, authorization, draft/submission/approval transitions, program/major mappings or persistence. Vite builds `resources/css/app.css` only. `public/js/app.js` still lazily loads browser ES modules using Laravel's asset base and explicit `.js` extensions; it reuses `public/js/shared/sidebar.js` for wrapped pages, while the catalog keeps its explorer initialization lifecycle.

Verification: the full PHP suite after the shell changes passed 130 tests with 2 skipped and 2,881 assertions. The subsequent affected PHP run passed 34 tests with 615 assertions; `CurriculumScriptsTest` passed 2 tests with 64 assertions for navigation/script regression coverage. All 42 JavaScript tests passed; production CSS build, Blade compilation and Pint checks passed. These checks establish automated regression coverage, not browser acceptance.

Visual acceptance remains **open**. The local browser host was unavailable, and the native-browser attempt stopped because its current URL could not be verified. No 1440px desktop or 390px mobile captures were obtained. The finish review returned **recapture** for the missing `.impeccable/review/desktop.png` and `.impeccable/review/mobile.png`; it did not approve the visual implementation. The source detector reported no primary findings, with advisories for preexisting dialog color/radius differences and the new type scale. Legacy dialog differences remain exceptions, and this session did not complete a visual review or accessibility audit. Host integration, BOR/CHED requirements and activation remain separate outstanding work.

## October 28 Notion task assessment

The [Curriculum Management to-do list](https://app.notion.com/p/2e9d4d9fbcc74fd2ababf9aab79d6981) records a review of the current local working tree: 19 **Done**, 5 **Done but needs improvement**, 5 **Done but undefined**, 1 **On going**, and 6 **To do** tasks. Each task includes its code/document evidence and next step. Done describes implemented module behavior; it does not certify host CAIS integration. Done but undefined identifies an existing implementation whose host mapping or policy is still unconfirmed. The two Done-but statuses remain in Notion's In progress group. Priorities are recommendations; no owners or deadlines were inferred. This is a dated assessment, not automatic synchronization with the repository.

Verification for the assessment: the PHP suite passed 130 tests with 2 skipped and 2,881 assertions using `C:/Users/NitroV/.config/herd/bin/php84/php.exe artisan test --compact`; all 41 JavaScript tests passed with `npm test`. The default `php` command currently selects PHP 8.3.35, which fails the installed Composer dependencies' PHP >=8.4 platform check. Outstanding work includes BOR/CHED requirements and evidence recording, explicit activation, host reference/session/consumer contracts, remaining browser acceptance, and documentation recovery. `MD/00_Project_Guidelines.md`, the referenced numbered module guides, and guideline 18 were absent during this review; older workflow descriptions and inventory counts below require reconciliation with current code rather than being treated as current implementation status.

## October 27 shared interface refinement

The catalog now prioritizes program/status/sort, expands secondary filters when relevant, and shows curricula in a responsive list with distinct status and action areas. Manual and extracted-PDF editors offer direct section navigation without bypassing selection guards. OLOI remarks, current status and permitted next actions are grouped in a shared review workspace. Elective guidance can be expanded when needed. Existing filter bindings, comparison actions, confirmations and authorization are retained. The follow-up layout pass passed 21 feature tests (317 assertions), CSS build and Blade compilation; browser inspection confirmed the updated catalog. Full mobile/editor/review visual checks remain pending.

The visual layer uses semantic ink/muted tokens, clearer field borders, larger labels and consistent control states. Panels no longer add shadows to borders; the editor reduces nested year/subject framing while preserving semester grouping, collapse behavior and footer totals. Existing status colors and labels, role permissions, validation and submission transitions are unchanged. See `DESIGN.md` and `docs/design-reference.md`. CSS production build and Blade compilation passed; the updated catalog was visually checked in Chrome. Detailed editor/mobile interaction checks remain outstanding.

## October 26 entry selection prerequisite

The **Elective options** section also has its own **Add elective option** button below the group cards, available while individual groups are collapsed. It opens a new option through the existing editor and selection guards. **Add option to this group** remains inside each group for adding a choice with that group's specialization and elective group already filled in.

The manual checklist builder and review/save controls start disabled. Users choose a college, then a program belonging to that college. Since Dec 2, 2026, when every program the chair can create for is in one college (always so for a department chair), import and manual entry skip the College choice: `PageFactory` passes that college (`fixedCollege`) as a hidden field and the form starts at Program. Chairs whose programs span colleges still choose the college first. A reopened working draft keeps the fixed college even if its program is no longer listed (`restoredCollege` in `program-selection.js`). The builder stays locked during major loading and after a loading failure. If a program lists majors/tracks, users must explicitly choose one or select **No major / track**, preserving the confirmed optional-major policy. Programs without majors unlock after their program selection finishes loading. PDF extraction uses the same selection guard. Since Dec 2, 2026 a PDF import with **No major / track** also refuses a filename that names one of the program's majors (for example `…_major_in_BIOMATHEMATICS.pdf`), so a major's checklist is not saved without its major; the message asks the chair to choose that major or rename the file.

`public/js/entry/program-selection.js` supplies the lock reason. `entry-page.js` applies it to the builder fieldsets, save buttons and mutation handlers, with a visible explanation outside the disabled controls. Since Dec 2, 2026 each explanation names its own step's work, given by the page as `data-selection-lock`: "extracting the checklist" (Import step 1, and Import's locked Next), "building the checklist" (Manual entry), "entering program components" and "preparing the map". For example "Select a program before preparing the map.", or "Select a college and program before …" for chairs who choose a college. The page prints the same sentence the script shows, and no message names another page's step (the old "in Curriculum details" is gone). Changing the selection relocks manual entry without erasing rows; resuming a draft restores its college from the authorized program inventory before restoring the saved major. Revision editors use their fixed, server-authorized program and remain editable according to the existing approval rules. Laravel continues to validate program existence, major membership and actor scope independently; the college picker narrows the UI and is not trusted as an ownership mapping.

Verification: 22 affected PHP tests (452 assertions), 28 JavaScript tests, Blade compilation and PHP formatting passed. Regression checks cover the initial disabled builder, missing/incorrect selections, pending or failed major loading, explicit no-major selection, fixed revision programs, and server rejection of invalid program/major combinations. Browser verification remains pending.

## October 24 elective entry and checklist review

The user confirmed the OLOI proposal approval fix and PATHFIT entry work in the browser. The latest November 10 direction permits 1–4 digits across all prefixes; its browser recheck remains pending. BOR/CHED recording and activation are still separate future work requiring the agreed fields, documents and responsible roles.

The manual, PDF-review and revision editors now offer **Add elective slot** within semesters, **Add elective option**, plus **Add option to this group** inside each option group. The latter preserves the explicitly entered elective group and specialization. Options are marked **Not counted** in row summaries; semester slots remain counted. No automatic slot-to-option relationship or student choice policy is inferred. Separate major curricula retain their existing program identities.

Elective slots accept placeholder codes such as `ITELEC 4____` in separate prefix and number/placeholder fields. The placeholder part accepts up to 12 digits and underscores, and requires at least one underscore to use the exception (digits after the underscores, as in `CENGR 44_1`, since December 7). Ordinary numeric catalogue numbers now accept 1–4 digits for all prefixes. Placeholder codes cannot be changed to regular courses or elective options without a valid course number. Existing prefix/suffix locks remain enforced on the server. Repeated placeholder codes retain distinct row identities, titles and placements; they are not merged.

The editor's expandable **Review checks** identifies missing details, invalid units, lecture/laboratory totals that disagree with the entered total, and recognizable prerequisite codes absent from the checklist. Each observation names the course and year/semester (or elective group), includes a PDF page when available, and offers **Locate course** to reveal the affected row even with a search or collapsed sections. Checks refresh locally as courses change. Missing prerequisite references are advisory because external requirements may be intentional; this is not a parser for every free-text prerequisite format.

During a fresh PDF review, each imported row includes **Original extracted values** so corrections can be compared with the extraction. This browser snapshot is keyed to the row identity and survives reordering and edits during that review. It is not reconstructed for reopened proposals. The complete source PDF, raw extraction and original source observations continue to be retained by the existing private storage workflow. Neither the review checker nor placeholder handling rewrites the source.

Saved curriculum pages, including OLOI's review view, compute **Current checklist review checks** from the authorized curriculum's current rows through `ChecklistReview`. These are distinct from historical source observations. **Locate course** jumps to the exact row occurrence and highlights it, including when the same elective code occurs in different groups. No database migration or status transition is part of this change.

Verification: affected PHP checks passed for imports/manual saves, course identity, catalog rendering and CAIS standards, including a save-and-display test for repeated slots with separate specialization options and a test for the exact review-link target. Two external-PDF fixture tests were skipped. The 32 affected JavaScript tests passed across the focused runs, including placeholder limits, totals after edits/deletion, review observations and local anchor navigation on paginated URLs. Pint, Blade compilation and the production CSS build passed. Visual browser verification remains pending because no browser tab was connected to the automation tool. BOR/CHED implementation, broader performance profiling and the remaining backlog are not completed by this change.

## October 23 workflow verification and corrections (CUR-24)

The user confirmed the Chair draft/resume/submission/lock flow; OLOI return with remarks and confirmation; Chair corrections/resubmission with retained remarks; approval for existing records; Admin revision proposals without changing the approved snapshot; official version allocation on approval; filters/sorts, Chair comparison scope, self-comparison exclusion, cancellation, repeated-confirm protection, and readable course validation. Proposal approval failed for `TEST 1`, and PATHFIT's one-digit codes were incorrectly subject to the four-digit rule. These were remaining defects, so the entire CUR-24 workflow is not yet closed.

The submitted `TEST 1` proposal was inspected without changing it. Its source values matched the parent, but JSON object keys were in a different order. Publication source comparison now recursively normalizes associative key order while retaining strict value types and list order. Both approved proposals and legacy revisions use this comparison; source, program, series and latest-version guards remain in place. Existing submitted proposals can be retried without editing their stored source metadata.

The current November 10 rule permits 1–4 digits for all numeric catalogue numbers, replacing the earlier PATHFIT/NSTP exceptions and four-digit default. The original prefix and suffix remain immutable. Manual entry, PDF review, revision editing, JavaScript validation, dynamic number-field limits/help, and server validation share the rule. Historical codes are not rewritten.

The user explicitly confirmed activation requires BOTH OLOI approval AND complete BOR/CHED requirements. Approval alone continues to create an official approved version without activation. BOR/CHED upload/completeness and activation development remain CUR-11/CUR-12; the current status banner's statement that activation is separate is intentional. A separately listed draft proposal alongside the approved curriculum is expected; saving that proposal does not replace the approved snapshot.

Verification after those earlier fixes: 20 publication/course-identity tests passed (187 assertions), the additional source-value tampering regression passed (3 assertions), and all 3 focused JavaScript course-code tests passed. The approval lifecycle regression explicitly reorders persisted source keys before approval and checks that approval has no validation errors. Production/local submitted records were not approved by testing. The user confirmed PATHFIT entry worked in the browser. The latest 1–4 digit rule supersedes the earlier prefix-specific exceptions; see the current correction above. Proposal approval and the broadened numeric input still need browser rechecks.

## October 22 reference-code alignment

The supplied `CLSU-CAIS-main.zip` was inspected as a coding reference, not as the production CAIS schema or authentication contract. Its reusable conventions are Laravel feature controllers, Form Requests, API Resources, explicit Eloquent tables/keys/relationships, and reusable Blade components. The archive has no application DTO, service, or page-factory directories; those layers remain required by the separate written CAIS standard. Its Livewire/Alpine dependencies, mixed naming, prototype authentication fallbacks, and scheduling-backed `Subject` model are not adopted. This module retains Laravel 10, native public ES modules, Tailwind, Spatie permissions, and `tbl_subjects` for curriculum publication.

Controller responsibilities now follow the workflow: `CatalogController` opens the catalog; `EntryController` handles manual/PDF entry; `RevisionController` opens/saves proposals; `RemovalController` handles removal. Drafts, programs, access, and approval keep their existing dedicated controllers. Route URLs, names, constraints, throttles, Gate boundaries, and JSON envelopes are retained. Access updates, curriculum review, program review, and removal use dedicated Form Requests instead of controller validation arrays. Services retain record-level authorization and transaction rules.

`Data/Curriculum/CatalogPageQuery` is now a typed value carrier without database/container access or rendering. `Services/Curriculum/Validation/CatalogQueryValidator` validates URL criteria in parent-filter order and preserves individual fallback/error behavior. `Factories/Curriculum/CatalogPageFactory` loads the authorized catalog once, restricts comparison choices, and assembles the page. Invalid HTML query values show errors with safe defaults; invalid JSON requests still return 422. Filter option rules are refreshed when college/program changes rather than for every field and state serialization.

Working-draft ownership uses the model's reusable `ownedBy` scope. `WorkingDraftStore::findForEditing` resolves and authorizes resumed drafts. `RevisionService::editingRecord` resolves the authorized open proposal for an approved source. Successful manual entry retires the user's working draft in the entry service. These changes require no schema migration or data conversion. PHP imports and method spacing are standardized by the project's PSR-12 Pint configuration.

Verification: the existing full PHP suite passed after refactoring (121 passed, 2 external-PDF fixtures skipped, 2,806 assertions). A new parent-filter/typed-query regression test and the affected catalog/access/validation/standard tests passed (22 tests, 443 assertions). See `MD/Codebase_Explained.md` for the updated reading guide. Browser interaction and real host CAIS integration are not established by these automated checks.

Admin and OLOI use searchable reference and comparison dropdowns. Search matches program name, curriculum label, effective year and version locally without a server request for each keystroke. Committing a choice updates the comparison through the existing catalog flow; authorized-record filtering and self-comparison exclusion apply to the searchable choices as well.

Department Chair comparisons are explicitly restricted to assigned program entries. Both reference and comparison dropdowns, URL validation and comparison execution use the same permitted records. An additional broad viewing permission does not widen comparisons for a user retaining the Department Chair role. Revoked assignments remove those choices on the next request. Admin and OLOI comparisons continue to follow their viewing permissions.

Program checklist structure distinguishes separate major checklists from a shared checklist with specialization choices. New program requests record `checklist_structure` (`separate` or `shared`), reviewed with the program by OLOI. Separate majors retain individual catalog entry keys and curriculum series. Shared programs expose one base curriculum choice; their listed majors describe specialization choices within it. Existing requests default to separate, preserving existing entry keys. The confirmed BSIT inventory entry uses shared structure; Fashion Designing and Fashion Merchandising keep separate identities. No other inventory ownership or CAIS IDs are inferred.

Elective slots count toward semester totals. Elective options carry an elective group and an optional `specialization` name; the editor and checklist group choices by both. Specialization is retained in source snapshots, unfinished drafts, proposals and official publications, and included in comparisons. It does not create a new program or add units. Completed saves reject specialization labels on counted courses or slots. BSIT specialization names must be entered from the actual Program of Study, since none were supplied. The existing CAIS subject schema is unchanged. Migration `2026_10_22_000001_add_program_checklist_structure.php` has been applied locally to the module access database. Regular subjects hide the elective controls until an elective entry type is chosen; existing nonempty values remain accessible for correction.


Admin navigation labels the draft workspace **Revision drafts**, with page guidance explaining that these are proposed changes to approved curricula awaiting OLOI approval. The Program requests navigation link is shown to users with curriculum creation, approval or access-management permission (Department Chairs, OLOI and Admin). Admin needs it since Nov 23, 2026 to set a request's owning department (`MD/19_Department_Program_Relationships.md`).

## Reviewer overview and navigation (CUR-18, CUR-19, CUR-20)

Validation summaries identify the catalog code (or title when missing), year and semester. Each course error includes a Locate course button that clears the editor search, reveals its year/semester and opens the revision modal when appropriate. Internal row keys remain in the error contract for field binding but are replaced with readable field names in displayed messages.

Curriculum detail shows total units, counted checklist entries, and non-counted elective options before review actions. Courses and elective slots contribute to totals; elective options remain separate. The editor recalculates its overview as courses are edited, removed, or changed to elective options. Catalog totals are computed from the current authorized snapshot.

Subject catalog rows display the using program and version. View usage and history opens all accessible occurrences with links to their curricula. Comparison choices exclude the selected reference; changing the reference clears a conflicting comparison while retaining a different selection. Server rendering continues to suppress comparisons of a curriculum with itself.

## New program requests and optional majors

Program requests now support multiple optional majors/tracks. Use **Add major** for a separate row per major and **Remove** to discard a row; leaving every row blank saves a program without majors. Program and major names accept letters (including accented letters) and spaces only; browser validation and Laravel reject numbers and special characters on draft creation and editing. Majors remain optional. Laravel trims names, rejects duplicates regardless of capitalization or repeated whitespace, validates each name and its owned row identity, and accepts up to 50 majors. Adding or removing a filled row marks the program as unsaved and requires saving before submission.

Each major is stored in `curriculum_program_majors`, with a stable UUID, catalog entry key, parent-program FK, position, unique active normalized name, and its own confirmed CAIS major mapping. Removed draft majors are soft deleted. OLOI must map every proposed major to the matching `tbl_major` name under the selected program; incomplete, mismatched, cross-program, or extra mappings cannot approve the request. Approved curriculum entry offers each major separately and retains the optional no-major choice.

The additive migration `2026_10_21_000006_create_curriculum_program_majors.php` is applied locally on `curriculum_access`. Existing single-major requests are copied into the child table with their original `program-UUID-major` entry keys and mapping IDs, preserving existing curriculum selections. New majors use UUID-based entry keys that remain stable through edits and reordering. The old single-major columns are retained for migration history; runtime selection uses the child records.

Chairs use **Program requests → New program** to save a program draft within their assigned college. The college choices come from existing program assignments, not posted college values. Full program name is required; major/track is optional. Pending and approved requests reserve a normalized base name to prevent duplicates, and the supplied `database/imports/clsu-programs.json` inventory remains unchanged. Admin and OLOI cannot create program requests through their existing roles.

Program requests follow Draft → For Approval → Approved or For Revision. Only the author, while still assigned to that college, can change a draft or returned request. Submission locks editing. OLOI can approve or return with required correction remarks; both sides can see the history. Returned requests require an actual saved detail change before resubmission. Revision checks reject stale edits, transactional locks serialize decisions, and submit/approve/return reuse the centered confirmation dialog with independent server acknowledgement. Changing unsaved program details disables submission until they are saved.

Approval confirms an existing matching `tbl_course` record and a matching `tbl_major` record for each proposed major. Both name and ownership are checked server-side. College IDs come only from explicit `curriculum_publication.colleges` mappings or verified local reference mappings; approved program mappings are bound to the target database. The module does not guess host course types, status conventions, IDs, or department ownership. If the new program has not yet been provisioned in CAIS, the request stays pending until that record and college mapping are available. The review page explains this prerequisite and still allows return with remarks.

Approved requests add module program choices with stable `program-UUID` keys. Since Nov 23, 2026 they become available to the chairs of the request's **owning department** (the requesting chair's, changeable by Admin; see `MD/19_Department_Program_Relationships.md`); chairs with an explicit program list keep the earlier rule (every approved request in their colleges). Scope is checked again on every curriculum operation; moving the chair or the program to another department removes access. Major-free choices are also available for existing inventory programs with listed specialties. The original 47 entries retain their identities; seven additional base choices represent explicitly choosing no major, without changing the supplied inventory. A specialty-only assignment does not grant access to its unrestricted base choice. Existing confirmed specialty mappings can supply a no-major base mapping only when they all agree on one course ID.

Program approval creates no curriculum version or scheduling subjects. Chairs create a curriculum for the approved program, optionally add a major/electives, then use the existing curriculum draft and OLOI review workflow. Curriculum approval separately creates the first official version. Approved program registration and curriculum review remain distinct actions.

Storage: `curriculum_program_requests` lives on the module authentication/access connection, with an author FK, unique normalized-name hash, review history, edit counters, and confirmed cross-database mappings. Apply `database/migrations/2026_10_21_000005_create_curriculum_program_requests.php` on `curriculum_access.connection`. Cross-database CAIS references cannot use a local FK; they are validated against the bound target database on approval and again by the curriculum publisher. Program request pages use `ProgramPageFactory`, `ProgramSubmission`, `ProgramRequestService`, and native browser ES modules.

Both program-request migrations are applied locally on `curriculum_access`. Verification passed 115 PHP tests (two external PDF fixtures skipped), 30 JavaScript tests, the CSS build, and Blade compilation. Tests cover multiple-major editing and approval, independent CAIS mappings, migration of existing keys, and program approval followed by a no-major/no-electives curriculum, its separate approval, first official version, and preservation of an existing scheduling reference.

Submission, approval, and return actions open a centered CLSU confirmation dialog naming the curriculum and describing the effect. Its white card uses green accents, gold for returns, and a dimmed, blurred backdrop. It is mounted outside AJAX catalog fragments and uses native dialog modality for keyboard focus. Cancel receives initial focus; Cancel, Close, Escape, or the backdrop dismiss it without a POST. Return remarks are validated first. Confirm adds an explicit acknowledgement and preserves the chosen action before disabling decision buttons and submitting once. Disconnected forms and duplicate clicks cannot submit after confirmation. Browser history clears pending fields and closes any restored dialog. Laravel requires acknowledgement independently and retains its permission, state, transaction, and duplicate-decision checks. Without JavaScript, the native form requires an explicit confirmation checkbox.

Editor navigation: the sidebar college list starts collapsed on a fresh page and keeps its open/closed state through catalog AJAX updates. Manual entry, PDF review, and revision editing group subjects under collapsible year and semester cards. The active semester opens when adding or moving a subject; completed sections collapse when moving elsewhere, while open sections with incomplete subjects remain available. Section summaries show subject counts, valid units, and completion hints. These hints do not replace server validation or the user's review confirmation.

The entry workspace uses Add year, Add semester within each year, and Add subject within each semester. The separate year/semester placement toolbar has been removed. Years are limited to six and each year offers only the missing 1st, 2nd, or Mid Year/Summer semesters. Empty sections do not create placeholder subject rows; saved curriculum data remains subject-based, so empty layout cards are local to the current editor session. New manual entry starts with an empty Year 1 / Semester 1 card. The Add year toolbar and per-semester Add subject buttons stay accessible while scrolling their workspaces.

Adding a subject opens only the new inline editor (or the revision modal), retaining values in the previous row (superseded on December 7, 2026: it opens the pop-up editor in every mode; see above). Adding a year or semester opens the new section and keeps the existing automatic collapse behavior. Moving through the subject's year/semester fields reveals its destination group. Search expands matching sections and restores disclosure state when cleared; errors reveal containing year/semester cards before focusing the invalid field. Collapse all sections is available in every editor.

October 21 proposal workflow supersedes the earlier save-as-version behavior below. New manual/PDF saves and edits to approved curricula are stored in `curriculum_proposals`, on the curriculum database connection. Proposals have no official version number or scheduling subject rows. Repeated saves update the same proposal. One open proposal per series is enforced by a unique nullable series key and a program transaction lock. ADMIN can continue and submit their own proposals from Drafts; Chairs remain restricted to assigned programs. ADMIN still cannot create unrelated new curricula or edit another user's proposal through their role alone.

Submitting a reviewed proposal sets For Approval and locks edits for both Admin and Chairs. OLOI can return it with remarks; corrections update the same proposal, and an actual saved content change plus a completed review are required before resubmission. Unfinished progress is available in manual entry, PDF review, and revision editing. Existing unit rules still require explicit integers, including zero where appropriate. Unfinished text fields are allowed, but submission independently revalidates the complete checklist. An edit counter rejects saves from stale browser windows.

Only the final approval of a proposal ("Approved by OLOI and CHED", either straight from For Approval or after Waiting for CHED; see `MD/28_Approval_Stages.md`, Nov 18, 2026) publishes new `tbl_curriculum`, `curriculum_versions`, and `tbl_subjects` records. "Approved by OLOI, waiting for CHED" keeps the proposal locked and unversioned. The next official version is allocated from approved versions in the same series under the program lock, inside the same transaction as the decision and proposal closure. First approval creates V1; approval of an edited approved curriculum creates V2, then V3. Failed publication rolls the decision back; repeated decisions cannot create another version. Approval still does not activate the curriculum. Historical subject IDs and scheduling references remain intact.

The additive migration `database/migrations/cais/2026_10_21_000004_create_curriculum_proposals.php` is applied locally. Legacy records saved before this change retain their existing curriculum IDs, subject IDs, and version numbers; they are not renumbered or deleted. Existing legacy pending records can still complete their review. Their subsequent edits use proposals. Original private PDF/source records remain retained, while proposal edits and decisions are authoritative in the database. Earlier sections describing revision saves immediately creating official numbered versions are historical.

The latest November 10 direction supersedes the original exactly-four-digit limit: new and edited numeric catalogue numbers accept 1–4 digits, with leading zeros preserved. The editor permits up to four digits and Laravel independently validates the same range. Stored snapshots are not rewritten, and unusual read-only legacy codes retain their existing preservation rule.

**Current rule (November 30, 2026).** A catalogue number is 1 to 7 letters or digits and starts with a digit: `1`, `1100`, `12345`, `1100A`, `4398B`. Some subjects end in a letter and some use one digit. Leading zeros and entered lengths are preserved. The number box uses a normal keyboard, `maxlength=7` and the pattern `[0-9][A-Za-z0-9]{0,6}`; `CourseIdentity` (Laravel) and `course-code.js` (browser) apply the same rule and message. A letter attached to the number (`FTECH 4400B`) is part of the number, so it can be edited with it; a letter after a space (`BAFIL 4400 A`) is still a separate, locked suffix. Elective-slot placeholders (`ITELEC 4____`, up to 12 characters) are unchanged. Stored codes are not rewritten.

Subject identity editing: the subject form separates alphabetic prefix, catalog number, and descriptive title. Since November 30, 2026 the prefix of a subject already in an approved version is read-only, and only its catalogue number can change; subjects never approved (PDF review, unapproved drafts, subjects added in a proposal) keep an editable prefix (see "November 30 prefix lock only after approval"). Since the same date a letter attached to the number (as in `4398A`) belongs to the number and can change with it; a letter after a space remains fixed on locked subjects. New manually added subjects accept a prefix and number separately. Checklist display, prerequisites, and database publication continue to use the combined code (for example `COMSCI 1100`). Original code formatting is preserved when unchanged. Nonstandard source codes such as Roman-numeral-only codes are preserved read-only and flagged for review instead of guessed.

Laravel independently verifies locked prefixes and suffixes against source snapshots. Encrypted editor row references bind each existing row to its original record and position, so row movement does not change identity; invalid, mismatched, or duplicate references are rejected. These temporary references are stripped before saving. Older clients without references are checked against source positions. Newly added rows are marked explicitly. Renumbering creates a new curriculum version and new subject records; historical subject IDs and scheduling references remain intact.

Approval action forms validate missing return remarks inline before submitting. During valid native form submission both decision buttons are disabled and the chosen action is preserved in a hidden field, preventing duplicate clicks without dropping the submitted action. The guard works after catalog AJAX replacement and resets when browser history restores the page. Server-side state locking still rejects repeated decisions. Catalog pages merge flashed validation errors with query validation errors, so rejected native submissions remain visible beside the remarks field and in the error summary.

Earlier-version detail pages identify the latest accessible version and its current status. When saved corrections are submitted, a returned older version shows **Review Version N** to OLOI (or **Open Version N** to other authorized viewers), rather than incorrectly saying corrections still need saving. The older version retains its historical status; approval controls are on the submitted version itself.

Correction resubmission requires saved edits: a returned version cannot be submitted again directly. The Chair edits it and saves an actually changed new version (unchanged saves are rejected), then submits that saved draft. OLOI can approve only submitted versions; returned and unsubmitted corrected drafts remain ineligible. Returned detail pages show correction instructions in place of the Submit button. Historical returned snapshots remain intact.

OLOI's decision form uses one shared remarks field for both Approve and Return. Approval remarks are optional and are persisted to the snapshot and approval history; correction remarks remain required. Previously, the separate Approve form did not submit text from the correction textarea. Already discarded text cannot be recovered from stored records. Curriculum details now show an explicit empty remarks panel when there are no saved notes, rather than silently omitting the section.

OLOI and Department Chairs see the same larger remarks panel in curriculum details and approval/status listings. It includes retained return remarks after resubmission/approval and notes from earlier accessible versions in the same revision chain, labeled by version and date. Parent snapshots are read only from the viewer's already authorized, non-removed catalog; historical snapshots are not rewritten. Remarks use escaped, whitespace-preserving inline text at base font size. OLOI's correction textarea is also larger.

Approval and Chair status listings apply status/sort dropdown changes automatically through their GET filter form, retaining both selected criteria and resetting pagination. `public/js/approval/approval-page.js` initializes this behavior. The Apply filters button remains a fallback when JavaScript is unavailable; the enhanced page hides it. Navigation uses the shared delayed loading feedback.

Curriculum listings support status filters **Approved**, **For Approval** (`submitted`), **Draft**, and **For Revision** (`returned`). They combine with college/program/year/version filters and alphabetical A–Z/Z–A, created-date oldest/newest, and edited-date oldest/newest sorts. Since December 2, 2026 the Versions filter also offers **No version yet (on approval)** (`scope=proposals`): only open proposals, the curricula whose Version column says "On approval", whatever their status. It combines with the status filter (for example, For Approval lists the proposals waiting on OLOI). Only users who see unapproved curricula get this choice. A proposal reads "On approval" wherever the catalog names its version: the Curricula tab's Version column, the Subject catalog, a subject's history and the Compare picker and headings. "Unversioned" is left for older records with no version that are not proposals. These criteria persist in catalog URLs and AJAX state; Reset clears them together. When a status is selected, Latest is calculated among permitted versions matching that status, so a pending revision does not hide an older approved version. Role restrictions still apply: ADMIN sees approved records only; Chairs see assigned programs; OLOI sees all permitted records. OLOI's approval page defaults to For Approval, while the Chair status page includes all statuses. Both offer status/sort controls and retain those criteria in pagination links.

Listing dates come from saved curriculum content. Revision creation records `edited_at`; original creation is the initial edit time for records without a separate edit timestamp. Approval or return actions do not change the date used for edited sorting. Records without known dates sort last. Alphabetical sorting uses program name followed by curriculum label, with stable ties. No historical source dates are rewritten.

Unit completeness: lecture, laboratory, and total units must be explicitly filled for applying subject edits and all saves, including saved progress. A missing component does not default to zero. Enter `0` explicitly when none applies; zero values show a nonblocking warning asking the user to check that they are intentional. Blank fields show an inline error and disable Apply changes. This supersedes the earlier optional-component-blank guidance below. Incomplete draft text fields remain supported.

The subject editor displays an inline error below Total units when lecture plus laboratory exceeds 12. It marks the unit fields invalid and disables Apply changes until corrected; the apply handler also checks the rule before closing the modal. The message clears immediately once the combined total is valid.

Current unit entry rule: new saves, PDF review saves, revisions, and unfinished drafts accept only whole-number unit values from 0 through 12, with at most two digits. Text, decimals, signs, exponent notation, and source markers such as `-` or `<>` are rejected. Optional lecture/laboratory blanks remain empty and contribute zero; completed manual/revision rows require at least one numeric component. Their calculated total must also be at most 12. Browser inputs enforce this format and Laravel independently validates every save. Numeric digit strings are accepted as the browser/storage representation of integers. Original PDF extraction and previously saved snapshots retain source values; nonconforming values must be corrected before a new save. This supersedes earlier fractional-unit and editable dash guidance below.

Catalog text searches wait three seconds after the last keystroke before requesting results. Every input event resets the timer and cancels the previous request. Explicit search submission and dropdown/checkbox selections still apply immediately.

Department Chairs can open **Approval status** (`GET /curricula/approval-status`, protected by `curricula.view-assigned`) to see submitted, approved, and returned versions within their assigned programs. This page includes all matching versions regardless of the explorer's latest-version filter. Current remarks and retained approval-history remarks are visible; removed publications and other colleges' programs are excluded.

October 21 approval queue: OLOI users can open **Curriculum approvals** from the explorer sidebar (`GET /curricula/approvals`, protected by `curricula.approve`). The paginated queue includes every submitted, non-removed publication version, without the explorer's latest-version filter. Review opens the existing checklist and approval controls. Drafts are excluded until submitted; approved and returned records leave the queue. Approval remains separate from activation.

Database cutover: local browser saves require Eloquent publication; viewing reads MySQL snapshots and removal withdraws database records. Three already-removed curricula were migrated as withdrawn/inactive (151 subjects), preserving source files. Effective year may be null. See `MD/15_Database_Catalog_Cutover.md` for consumer requirements and remaining tasks. Earlier file-only notes below are historical.

Local reference seeding completed after user authorization: 9 colleges, 31 base programs, 18 majors, 43 entry mappings. Program type/status are local-only placeholders `LOCAL_ONLY` / `0`: the module never reads them, and the seeder never writes outside local/testing, so no confirmation is needed (developer, Nov 23, 2026). No curricula or subjects were published. Earlier pending-seeding notes below are historical; see `MD/14_Local_Reference_Seeding.md` for current state and the follow-up reminder.

Local bootstrap preparation: `LocalCaisReferenceSeeder` can populate the nine colleges, 31 base programs and associated majors from all 43 manifest entries, producing a local-only mapping export. It is not run automatically and has not yet populated admissions; required program type/status policy is pending. See `MD/14_Local_Reference_Seeding.md`. Existing browser persistence remains unchanged.

October 19 implementation: Eloquent CAIS models and a console publish command prepared explicit publication of reviewed private records into new curriculum/version/subject rows. (November 16, 2026: that console command and the JSON-file catalog mode were removed; the catalog always uses the database, and publication happens when OLOI approves a proposal.) Publication defaults off, requires confirmed program/major mappings, and creates inactive V1 records only. A pending migration adds `curriculum_publications` with the source snapshot and ordered subject IDs and removes the version uniqueness rule that prevented independent same-year V1 uploads. It has not been applied to CAIS. Browser saves/catalog remain file-backed; no automatic publication or activation occurs. See [Eloquent publication walkthrough](../MD/13_Eloquent_Publication_Walkthrough.md).

October 19 scheduling clarification: the supplied schema includes nullable `tbl_subjects.sched_id` as well as `tbl_class_schedule.subject_code`. Both possible reference directions need backend verification; neither is declared as a scheduling foreign key in the supplied dump. Overlapping subject/schedule attributes do not establish automatic copying or synchronization. See `MD/03_CAIS_Database_Map.md` for the recheck. No scheduling relationship or database behavior was changed.

October 16: the user confirmed removal works. Standalone BAFIL and Agriculture checklists now extract automatically and with explicit page ranges. Missing Lab columns produce zero laboratory units with provenance notes; existing blank/dash cells remain unchanged. Regression checks cover 51 BAFIL entries (149 units), 59 Agriculture entries (169 units), and the original BSIT reference. See [Checklist PDF Formats](../MD/12_Checklist_PDF_Formats.md). No live curricula were saved during verification; browser review remains pending.

Temporary removal (October 15): saved curriculum cards/details now offer a confirmed **Remove curriculum** action under the import permission. Removal hides the record and subjects using a retained `removed_at` marker; it preserves private files and CAIS data. Disable with `CURRICULUM_TEMPORARY_REMOVAL_ENABLED=false`. See [Temporary Curriculum Removal](../MD/11_Temporary_Curriculum_Removal.md).

October 15 catalog update: the live catalog now contains **saved PDF/manual curricula only**. Built-in BSIT Test V1 and fictional Test V2 are removed from browsing, filters, counts and comparison choices. Their source JSON remains unchanged for regression tests, loaded explicitly through `tests/Fixtures/BsitReferenceCatalog.php`. Earlier descriptions below of live BSIT test records are historical. Existing user imports are preserved; an empty saved store produces an empty catalog with the complete program inventory.

The college sidebar is permanent at desktop widths (64rem and above). Below that, **Menu** opens a drawer with a backdrop, close button, Escape handling, keyboard focus containment, and scroll locking. Choosing a college closes it; it continues working after AJAX catalog replacement. Implementation: `public/js/shared/sidebar.js`, `public/js/catalog/catalog-page.js`, `resources/views/curriculum/catalog/index.blade.php`, and `resources/css/app.css`.

For a beginner's explanation of how routes, controllers, Blade, JavaScript, services and saving fit together, see [Codebase Walkthrough](../MD/09_Codebase_Walkthrough.md).

October 14 CAIS standard refactor: page factory methods prepare typed page data; Form Requests create submission DTOs for entry services; `ModuleResponse` provides the JSON envelope; the import route Gate provides the single HTTP permission check. All browser JavaScript now lives in `public/js/`, including the page-specific lazy loader, while Vite builds CSS. Bootstrap staff screens and role-specific permissions await the host CAIS session contract. Private saved records and database-publication status are unchanged.

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Manual-entry subject totals are calculated automatically from lecture + laboratory units in the browser and recalculated by Laravel before saving. The total is read-only; at least one numeric component is required. See `MD/06_Manual_Curriculum_Entry.md` for blank/dash handling and verification.

PDF review (since November 30, 2026): editing a subject's lecture or laboratory units also recalculates its total as lecture + laboratory (`updateRow()` in `public/js/entry/checklist.js`), and the hint under the total says so. A printed total stays until one of those two is edited, and the total box stays editable so the printed value can be typed back. Extraction itself does not fill blank totals. Units printed in parentheses, such as `(3)`, are read as the number (lecture, laboratory and total) with a review note, because they usually mark non-credit units that the printed semester total leaves out; the subtotal check accepts a printed total with or without them, and the source rows keep the notation. Whether such subjects should be marked non-credit and left out of totals still needs the project lead's answer.

Manual entry and PDF review support searching/selecting multiple prerequisite subjects from earlier semesters in the same checklist, plus optional specific-requirement text. Laravel validates the references and builds the prerequisite text used by viewing, history and comparison. Local row UUIDs are private record metadata, not CAIS subject IDs. See `MD/06_Manual_Curriculum_Entry.md` for placement and source-preservation rules.

The prioritized implementation checklist is maintained in [Module TODO](../MD/04_Module_TODO.md), reviewed October 16, 2026. Start with live-site removal verification and current workflow stability, then complete CAIS mappings, database design and publication. PDF layout improvements can proceed in parallel. Implemented features are distinguished from browser verification and future scope.

## Agreed scope

This is a Laravel 10 module with Blade, Tailwind, and native JavaScript for integration into CLSU's CAIS. The current scope is curriculum viewing, filtering, subject history, comparison, PDF Program of Study import with review, and manual V1 checklist entry. V2+ revision entry and OLOI approval workflows remain future work. Authentication and permissions will come from the host application once its integration contract is known. The import ability guards both entry routes and currently permits local/testing environments; deployment must supply the actual CAIS permission.

An effective year identifies a curriculum's adoption period. Each effective year can have several revisions. The highest version number identifies the latest revision within a program and effective year. On October 12, the user confirmed replacing `effective_curricula`: the effective curriculum is the highest `tbl_curriculum.id` per program among mappings whose `curriculum_versions.status` is `1`. Status `0` is inactive; an inactive newest record is skipped, and no eligible mappings means no effective curriculum. Status belongs on versions. This is implemented in the prepared reader and the follow-up migration applied locally; see [the ERD](curriculum-erd.md) and `MD/05_ERD_Review.md`. Since Dec 6, 2026 the rule is applied per program **and major** (see "December 6 curriculum per major" at the top). Latest-per-effective-year browsing remains separate from this effective-curriculum rule, while the subject catalog defaults to all versions. Approval date is not treated as effective year.

The user's complete reference inventory is in `database/imports/clsu-programs.json`: 9 colleges, 39 departments, and 43 program entries including named majors/tracks. Names and original keys are retained as supplied. On October 12, the user confirmed separate Program and Major/Track selectors for curriculum entry: explicit reference metadata groups the inventory into 31 base-program choices with dependent specializations. This confirms local entry grouping; authoritative CAIS program/major representation and IDs, along with department ownership, remain pending. See `MD/07_Program_Major_Selection.md`.

## Available views

- **Curricula:** college, program, subject department, effective year, latest/all-version filtering, and subjects grouped by year level and semester. The list shows 20 curricula per page; its heading counts every match.
- **Subject catalog:** combined prefix/code/title filters, exact whole-word/phrase matching, optional close-spelling suggestions, department grouping, and pagination. Each row is one occurrence in a curriculum, not a deduplicated subject definition.
- **Subject history:** all occurrences of the selected subject across the entire chosen source, regardless of the current browsing filters. Fields with different raw values are highlighted.
- **Comparison:** two curricula with added, removed, changed, matching, and ambiguous subject groups. Comparisons preserve case, punctuation, and whitespace, including spelling mistakes. Whitespace is displayed using `white-space: pre-wrap`.

Subjects are aligned by a stable identity when supplied, otherwise a normalized catalog code. Duplicate codes within a curriculum are reported as ambiguous. Changed codes are added/removed until a stable mapping is supplied. Similar titles are search suggestions only; they do not establish subject identity. Cross-program variations are shown for review, not automatically declared erroneous.

## One catalog and CAIS checklist investigation

The pre-existing tables and their candidate relationships are illustrated in `docs/cais-existing-erd.md`. Comparing the original and updated dumps confirms 108 original tables, two added version/active-selection tables, and the added `tbl_subjects.curriculum_id` column. `tbl_curriculum` itself was already present in CAIS. The provenance inventory is maintained in `MD/03_CAIS_Database_Map.md`.

The [module integration ERD](diagrams/curriculum-module-erd.html), also available as [SVG](diagrams/curriculum-module-erd.svg), highlights the applied additions and their declared FKs, with candidate scheduling joins shown separately. See `docs/curriculum-erd.md` for constraints, interpretation, and regeneration instructions.

On October 10, 2026, the user supplied `admissions (2).sql`, identified it as the actual CAIS schema, confirmed the use of `tbl_class_schedule`, `tbl_major`, and `tbl_subjects`, and relayed permission from the integration developer to add attributes and connecting tables. The expanded schema review is in `MD/03_CAIS_Database_Map.md`. It verifies the local structure against the dump and documents program-to-major references, term metadata, candidate scheduling joins, key/engine limitations, and the database extensions required by current imports. Schema preparation can proceed under this authorization; the missing backend scheduling query limits verification of active-curriculum selection, not knowledge of the named tables.

On October 11, 2026, the user relayed the project lead's permission to use `tbl_subjects` for this module's curriculum subject records. The module's subject-table target is settled. Remaining work is to complete the series/major/source-value mappings, implement database publication, and verify host checklist/scheduling compatibility. The existing host checklist query is still uninspected; that does not prevent designing the module around `tbl_subjects`.

`tbl_major.course_id` provides a structural basis for majors belonging to a base program; `tbl_profile` and `tbl_course_file` also carry major IDs. Neither `tbl_subjects` nor `tbl_class_schedule` carries a major ID. The 43 manifest entries must therefore be mapped explicitly to base programs and optional majors rather than automatically becoming 43 `tbl_course` rows. The SQL defines only migration-history inserts, and the inspected local reference tables are empty, so actual IDs and status conventions cannot be derived from those files.

The module now has **one curriculum catalog**. There is no Demonstration, BSIT testing, or CAIS database source selector. `CatalogRepository::load()` supplies the imported BSIT Program of Study and its separate fictional comparison revision directly. `CURRICULUM_SOURCE` has been removed from configuration and environment files; old `source` URL parameters no longer switch datasets. The earlier small fictional demo dataset is retained only under `tests/Fixtures` for independent filtering/comparison tests.

The available catalog contains 50 BSIT checklist entries totaling 152 units and 18 elective option occurrences, plus Test V2 with 10 changed occurrences, one added course, one removed course, and 57 matching occurrences. Test V2 totals 153 checklist units. Open records through the regular curriculum cards and compare them through **Compare curricula**; the dedicated BSIT shortcuts have been removed. Synthetic values remain clearly labelled as testing data. All nine colleges, 39 departments, and 43 supplied program entries remain in the reference inventory; other programs will acquire curriculum records as their checklists are imported.

The user clarified on October 7, 2026 that CAIS has checklists and may have no populated curriculum catalog. The local `admissions` database confirms that `tbl_curriculum`, `tbl_subjects`, and `tbl_subjects_old` currently have zero rows. This local schema-only copy cannot identify the actual production checklist query or recover checklist content.

The investigation found these candidates, without establishing any as the authoritative checklist source:

| Table | Observed fields / limitation |
| --- | --- |
| `tbl_subjects` | Confirmed by the user as the scheduling subject source; has course, subject code/title, units, prerequisites, year/semester, and scheduling fields. Empty locally. Scheduling use alone does not establish the checklist query. |
| `tbl_course_file` | Course ID, major ID, semester number, year level, and regular units; no subject-list or document-path fields. Empty locally. It may supply program/term metadata, but the schema cannot prove checklist usage. |
| `tbl_section_subjects_list` | Section-to-subject links. Empty locally; these links do not establish curriculum revision membership. |
| `tbl_curriculum` | Present in the original schema, but empty locally. Its name is not evidence that CAIS already stores complete curricula there. |

The earlier investigation did not designate a checklist source based solely on its table name. The project lead has since permitted `tbl_subjects` as the module's subject table. The existing CAIS checklist page/menu/URL and controller/query remain useful for verifying host compatibility. The single catalog continues to use imported checklist files until database publication and the reader are implemented and connected; this is not a fallback triggered by CAIS availability.

The local `C:/xampp/htdocs/CAIS/CAIS` folder was also inspected. It is an Expo client with registration, grades, and subject-schedule screens; no curriculum checklist query/controller was found there. Its README's checklist concerns installation verification, not academic checklist data.

`CaisCatalogReader` retains the read-only integration adapter and its constraint tests for future wiring. It is not exposed as a separate user mode and is not called by the current catalog page. The `cais` connection defaults to `admissions`, with `CAIS_DB_*` overrides; sessions default to read-only transactions. `cais_migrations` is a separate connection for explicit schema updates. The program import planner still reads existing CAIS programs without changing them.

The confirmed module subject table remains `CAIS_SUBJECT_TABLE=tbl_subjects`. No scheduling query or subject ID has been rewritten. During publication and host integration, preserve existing CAIS IDs, program/major associations, subject department IDs, and historical records rather than inferring them from the reference inventory.

## Effective-year and version mapping

The October 7 migration introduced the mapping and a separate selection table. The October 12 follow-up `database/migrations/cais/2026_10_12_000001_replace_effective_curricula_with_version_status.php` adds status and removes that selection table. Both have been applied locally. The original migration remains unchanged for migration history.

The additive migration `database/migrations/cais/2026_10_07_000001_add_curriculum_version_mapping.php` was applied to local `admissions` on October 7, 2026. It adds:

| Table/column | Meaning |
| --- | --- |
| `tbl_subjects.curriculum_id` | Nullable signed integer referencing existing `tbl_curriculum.id`; subject IDs and scheduling fields remain intact. |
| `curriculum_versions.id` | Identifier for a program's curriculum revision mapping. |
| `curriculum_versions.curriculum_id` | Existing curriculum record whose subject rows form this revision. |
| `curriculum_versions.course_id` | Existing `tbl_course.course_id`; paired with curriculum ID uniquely. |
| `curriculum_versions.effective_year` | Explicit effective-year label, independent of approval date. |
| `curriculum_versions.version_number` | Revision number within the program and effective year; the tuple is unique. |
| `curriculum_versions.status` | Unsigned tiny integer: `1` eligible/active, `0` inactive; default `0`. |

The prepared module mapping reuses the empty `tbl_curriculum` table: each revision of a given program requires a distinct curriculum record and its own associated subject rows. Historical subject records must not be overwritten or reassigned to a newer revision. Keep existing subject IDs and schedule references intact; create new curriculum/subject records for new revisions. No historical data can be recovered from a link alone if the original values were already overwritten.

Existing subject rows receive a null curriculum ID. No curriculum IDs, effective years, version numbers, or active selections are guessed or backfilled. The local subjects and schedule tables were both empty before and after the migration; the mapping tables are initially empty too. The BSIT test fixture remains separate and has not been inserted into these official-data tables.

The prepared adapter supports **Active curriculum**, **Latest per effective year**, and **All versions**. (The module's own catalog also offers **No version yet (on approval)** for open proposals; the prepared adapter has no proposals.) Active means the highest eligible curriculum ID for the program; mapping IDs, year labels, and revision numbers do not determine it. Inactive/older mappings remain available under All versions and for history/comparison. New mappings default to inactive, and old explicit selections are preserved as status `1` during migration. Missing status schema is reported as requiring the migration, with no legacy-selection fallback. Eligibility editing and approval screens remain future work; the module catalog was file-backed at the time (it has always used the database since November 16, 2026, via `curriculum_proposals`/`curriculum_publications`; this prepared reader is still not connected to it).

Foreign keys restrict deletion of referenced records. Numeric types match the supplied CAIS schema (signed legacy IDs, unsigned IDs for the new version table). A future import must validate curriculum/program membership before assigning subject rows; `tbl_subjects` still carries its existing `course_id`. Major/track-specific eligibility and effective selection remain pending the CAIS major mapping contract and must not be inferred.

For another configured CAIS database, apply only the integration migration:

```sh
php artisan migrate --database=cais_migrations --path=database/migrations/cais
```

The migrations are kept under a dedicated path so this operation does not run Laravel's scaffold user/authentication migrations. Rolling back the October 12 change reconstructs one effective selection per program, but the old schema cannot retain eligibility of other revisions; back up statuses first. Rolling back the original migration removes mapping tables and the subject link, so retain mappings before any deliberate rollback. Normal browsing uses the read-only `cais` connection.

## Program import preparation

### PDF curriculum uploads

The user authorized PDF imports on October 8, 2026, with **every new upload starting at version 1**. The explorer's **Import curriculum** link opens `/curricula/import`: choose a base program and its listed major/track (resolving to one of the original 43 entries), name the curriculum, optionally type a confirmed effective year, and upload a PDF. The extractor finds the Program of Study section or accepts an explicit PDF page range. Users review and correct rows, including elective slots/options, before saving. Elective options printed under a major or specialization heading get that heading as their elective group, exactly as printed: a `MAJOR IN …` line (BSIT) or a numbered line such as `1. Construction and Management Engineering (CME)` (BSCE), when the next line reads "Professional electives". Changing program or major invalidates an extracted preview.

The full PDF is retained under private `storage/app/curriculum-imports/sources/`. Since November 16, 2026 the original extraction, reviewed rows, and source pages/checksum are saved straight to a draft row in `curriculum_proposals` (its version number is assigned on OLOI approval); no `records/*.json` file is written. Older JSON files stay in `curriculum-imports/records/` as a backup and still reserve their IDs. If saving the row fails, the PDF copied by that save is deleted; a PDF that was already in `sources/` is never deleted. Saved records join the same catalog through `SavedCurricula`; existing BSIT fixtures and official CAIS tables are preserved. Exact duplicate PDF bytes for the same program are rejected. Another document creates another independent curriculum at V1, not V2 and not an overwrite. Such independent curricula remain visible under the latest filter even when the program/year matches.

This private storage workflow deliberately precedes CAIS publication: manifest programs have no confirmed legacy mappings, and the current CAIS uniqueness constraint on `(course_id, effective_year, version_number)` cannot represent two independent V1 uploads for the same program/year without an agreed series mapping. The project lead has permitted `tbl_subjects`; complete these storage/mapping requirements before connecting uploads to official tables. See `MD/02_Curriculum_PDF_Import.md` for setup, limits, permissions, persistence, and verification.

### Manual curriculum entry

On October 12, the user authorized manual entry before adding support for further PDF formats. **Manual Entry** opens `/curricula/create`. Users choose a base program and its listed major/track, name the curriculum, optionally type a confirmed effective year and enter a source reference, and copy checklist courses, elective slots, and elective options into the shared row editor. Semester and overall totals exclude elective options. Review confirmation is required and cleared after edits; changing program or major preserves entered rows and changing program resets its previous major. Saved records retain local base-program/major metadata, which is shown on curriculum cards and details. Original inventory identities remain in use for catalog filters/history/comparison; no CAIS IDs are inferred.

Effective year on both entry forms is two boxes where the user types both years (since December 7, 2026; a dropdown of 2024-2025 to 2035-2036 from December 2, free text before that). Blank means **Not confirmed**. Manual and PDF saves, working drafts, revisions and publication accept blank or two four-digit years where the second is later than the first (`Validation/EffectiveYear`). The saved format, such as `2018-2019`, did not change, so no record needed converting.

Each new manual form saves a distinct series as a draft row in `curriculum_proposals` (since November 16, 2026; earlier saves were JSON files in `storage/app/curriculum-imports/records/`, kept as a backup) and opens in the same catalog for filtering, history, and comparison. Retrying one form does not duplicate or overwrite it. Records carry manual provenance, null PDF/checksum/extraction/page fields, and no invented printed totals. No PDF attachment is required or retained by this workflow. Unsaved forms are not autosaved. CAIS publication remains pending under the same integration requirements as PDF imports. See `MD/06_Manual_Curriculum_Entry.md` for validation, access, and persistence details.

### Program of Study source

The user confirmed that the **Program of Study checklist** in a supplied curriculum document is the source to use for curriculum contents. The BSIT example is documented in [BSIT checklist reference](bsit-checklist-reference.md). Preserve the printed titles, prerequisites, lecture/laboratory credit units, and total units; flag apparent inconsistencies for review rather than silently correcting them. Keep elective slots separate from the lists of available elective courses.

The PDF checklist is imported into `database/imports/bsit-program-of-study.json`, with source SHA-256, page numbers, original extracted cells, printed semester totals, and review notes. `database/imports/bsit-fictional-revision.json` defines deterministic testing changes separately; loading the fake revision never modifies the baseline file. `CatalogRepository` loads and validates both documents directly. No CAIS database rows are inserted or changed.

Checklist views display lecture/laboratory/total credit units and retain PDF row order within each semester. Elective options are grouped separately and excluded from checklist counts and unit totals. Comparison and history include both credit-unit fields, entry type, and elective group. Explicit fixture identities preserve the four elective slots and the two group occurrences of Cloud Computing; they also allow a deliberate code change to align across the two testing records. These fixture identities are not CAIS identifiers.

Test V1 and Test V2 are synthetic version labels. The filter label `2024-2025 (test)` uses the document's proposed implementation year for testing only; approved effectivity and official revision remain null in the source manifest. Subject department ownership remains unassigned because the cover identifies only the program department. The imported files currently populate the one catalog; connecting the prepared CAIS reader requires completed publication and program/major/source-value mappings, alongside verification of host checklist compatibility.

Run:

```sh
php artisan curriculum:plan-program-import --write
```

This reads the manifest and existing `tbl_college`, `tbl_course`, and `tbl_major` records. It writes a review CSV to `storage/app/imports/clsu-program-import-plan.csv`, containing every one of the 43 source entries, candidate existing IDs, and mapping requirements. It never inserts or updates a CAIS record. Repeated runs preserve database state; the review CSV is regenerated.

Before implementing import execution, confirm:

1. Existing college IDs and naming conventions; preserve the CAIS IDs.
2. Whether named specializations/tracks are separate courses, `tbl_major` records, or another relationship.
3. Department-to-program relationships, including shared programs.
4. Required `tbl_course` values: `course_name` abbreviation, `course_type`, `course_variant`, and `course_status`. Their domain meanings are not specified by the SQL schema.

Program import preparation makes no changes to `DatabaseSeeder` or CAIS program records; the separate curriculum mapping migration is described above. Import planning remains independent from default application seeding.

## Running locally

```sh
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. Use `npm run dev` during frontend development. The root page is the module entry; CAIS can mount that entry under its own route/layout later.

The prepared CAIS reader loads curriculum subjects into an in-memory read model to support complete version comparisons. For a large production catalog, move filtered pagination into SQL and scope comparison reads to selected curricula. CAIS deployment also needs its authentication/authorization middleware and confirmed schema mappings.

## Validation

The user's standing coding guidelines are stored under `MD/guidelines/` and linked from `AGENTS.md`. See `CLAUDE.md` (project root) for project-specific applicability and `MD/01_Curriculum_Explorer.md` for filter/action validation, catalog failure handling, and the current rendering flow. Invalid filters retain their previous valid values and show validation messages; invalid URL values reset to defaults. Missing or malformed catalog files show a retry state, never a successful empty catalog or alternate dataset.

`php artisan test` covers latest-per-effective-year selection, catalog-wide history, combined filtering and close spellings, exact text differences, added/removed subjects, duplicate codes, HTTP response rendering and native JavaScript state transitions, legacy missing metadata, manifest completeness, and import planning without database changes.

`php artisan test --filter=BsitTestCatalogTest` verifies source preservation, all eight semester subtotals, elective separation, blank/dash handling, deterministic fictional changes, filtering, history, deep links, Blade views, and loading without a CAIS connection.

CAIS integration tests apply both migrations to SQLite fixtures, verify subject/schedule preservation, select the highest eligible curriculum ID independently of mapping IDs/years/revision numbers, isolate programs, skip inactive/unknown statuses, handle no eligible records and missing migrations, and exercise upgrade/rollback behavior. The migrations were applied successfully to local MySQL/MariaDB. On October 12 the focused CAIS suite passed 13 tests / 92 assertions.
# Revision editing update

Generated PDFs now repeat the CLSU letterhead and right-aligned program/major/effective-year footer from the user's November 15 `Header and Footer.docx` reference. Unknown years are omitted. This supersedes earlier no-footer descriptions; page numbers remain omitted. The existing document body and approval/download access are unchanged. See `MD/23_Approved_PDF_Downloads.md` for layout and asset provenance.

Saved database curricula can be edited through **Edit as a new version**. Explicit reviewed saves create V2+ with fresh subject IDs, retaining earlier versions for comparison. Program/major and original PDF provenance remain fixed. Revisions remain inactive until a separate activation workflow exists. See `MD/16_Curriculum_Revisions.md` for lineage, unchanged-save and stale-edit rules; older statements that revision editing is future scope are superseded.

