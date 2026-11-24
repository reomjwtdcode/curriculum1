# Semester notes (Department Chair)

Added Nov 18, 2026, from the project lead's meeting notes: an option on every semester of the Program of Study tables
for the Department Chair to add a comment, only when OLOI returns the curriculum ("Return for draft corrections" or
"Return for corrections in accordance with CHED").

**Changed Nov 24, 2026** (at the developer's request):
- the Chair can also write them while the curriculum is still a **Draft**, so a curriculum that OLOI approves on the
  first submission can carry notes to CHED too;
- they are called **notes**, matching the NOTE line on the CHED form. The code, table and change log action keep the
  name "comment";
- they are written **in the editor**, in a NOTE box under each semester's Total units (Subjects step), and saved
  with the editor's save. The curriculum page only shows them; its "Add note" form and the
  `PUT /curricula/{id}/semester-comments` route were removed (developer's choice: "Editor only").

**Applied to the developer's local CAIS database on Nov 18, 2026** (batch 8, at the developer's request; previewed with
`--pretend` first, only this migration was pending). The table starts empty.

Other databases (for example production CAIS) need the same migration **before** this code runs there. Until it runs,
opening a curriculum that is not approved fails, because the page reads its comments:
`php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## Rules (decided with the developer, Nov 18, 2026)

- **Who:** the Department Chair who may edit the curriculum (`AccessScope::canCommentOnSemesters`: status *Draft* or
  *For Revision*, and `canEdit`). Not OLOI, not Admin, not a Chair of another program.
- **When:** while the curriculum is a Draft (unfinished drafts included), and while OLOI has returned it, for either
  reason. Once submitted the editor is closed, so the notes are locked; if OLOI returns it, they can be edited again.
- **How:** in the editor (new manual entry, PDF import, or editing a curriculum), each semester card has a NOTE box
  under its Total units (not the Elective options groups). Notes are sent as `semesterNotes`
  (`{"{year}-{semester}": text}`) with every editor save: "Save unfinished draft" and the final save. Typing a note
  marks the form unsaved but does not clear the "reviewed" box. A private working draft keeps the notes as typed.
- **What:** one optional note per semester (year level + semester, including Mid Year/Summer), up to 2,000
  characters, trimmed. Saving an empty note removes it. Only semesters that have checklist subjects can keep a note:
  otherwise the save is refused with "Add a subject to this semester, or clear its note." under that note, and the
  editor opens the Subjects step.
- **A note is not a correction.** A save that only changes notes is accepted (no "No changes to save"), but it does
  not count as a correction: resubmitting a returned curriculum still needs a saved change to the checklist, exactly
  as before ("why would they resubmit the same thing?").
- **Where it shows:**
  - read-only on the curriculum page, under the semester's table ("Department Chair's note"), for everyone who can
    view the curriculum, while it is Draft, For Revision, For Approval or Waiting for CHED;
  - **not** after final approval (approved by OLOI and CHED). The comment stays in the database and the change log;
  - in the **NOTE row** of its semester on the **Program of Study for CHED submission** (the Contents Noted
    checklist), downloadable while the curriculum is Waiting for CHED (built Nov 24, 2026,
    `MD/23_Approved_PDF_Downloads.md`). Printed exactly as written, line breaks included;
  - **never** on the Final Version of the Program of Study (its NOTE rows stay blank) or the OAD Checklist PDF.
- **Older curricula:** a draft or returned curriculum that is not a proposal keeps its edits in a new proposal (a
  Draft); its notes are copied to that proposal, where the Chair can keep editing them. Its OAD details are copied
  only when it was returned. A new revision of an approved curriculum starts without notes (the editor opens with
  none).
- **Change log:** every add, change and removal is a line ("Semester note added", "… changed", "… removed") with the
  semester and the note text. Older lines read "note" too: the label is built when the log is shown. Unlike OLOI
  remarks, the text is kept: only the Chair writes it and nobody else deletes it.

## Storage

Table `curriculum_semester_comments`: `record_id`, `year_level`, `semester`, `comment`, `updated_by`, timestamps;
unique (`record_id`, `year_level`, `semester`). Kept out of the hashed `source_record`. No foreign key, because the
record can be a proposal or a publication.

## Files

- `database/migrations/cais/2026_11_18_000002_create_curriculum_semester_comments.php`, `app/Models/Cais/SemesterComment.php`
- `app/Services/Curriculum/Approval/SemesterComments.php`: `rules()`/`attributes()` (for the editor's requests),
  `normalize()` (trim, drop empty, check the semester), `forEditing()` (the notes the editor starts with), `sync()`
  (save inside the editor's save transaction, change log lines), `forRecord()`, `copy()`.
- Requests: `EntryRequest` (manual), `ImportRequest`, `RevisionRequest`, `DraftRequest`; `ChecklistSubmission::$semesterNotes`
  (null = the client sent none, notes stay as they are).
- Saves: `ImportStore::saveManual` / `save` → `ProposalStore::stage` (new proposals), `RevisionService::save` (edits),
  `WorkingDraftStore::save` (private working drafts, no semester check).
- Access: `AccessScope::canCommentOnSemesters`, checked by `sync()` only when a note changes (the editor itself needs
  `canEdit`).
- Editor: `public/js/entry/editor-sections.js` (`semesterNoteKey`, `notesForSave`, the NOTE box), `entry-page.js`
  (state, input, payloads), `stepper.js` (`semesterNotes` errors open step 3); starting notes in
  `data-initial-notes` (`PageFactory::revision`, `entry/manual.blade.php`).
- Page: `resources/views/curriculum/shared/catalog/partials/semester-comment.blade.php` (read-only, included under each
  semester in `catalog/curricula.blade.php`); the comments come from `CatalogPageFactory` (`semesterComments`).
- Tests: `tests/Feature/SemesterCommentsTest.php`, `tests/js/editor-sections.test.js`, `tests/js/stepper.test.js`.
