# Semester notes in the editor: design

Date: 2026-11-24
Status: approved by the user on 2026-11-24 ("Editor only")
Follows: `2026-11-24-draft-semester-notes-design.md` (notes allowed on Drafts)

## Why

The user looks for the semester note where the semester is built: the editor's semester cards ("Checklist
structure"). The CHED form puts the NOTE line right under each semester's Total row, so the note box belongs there.
The note box on the curriculum page was not found.

## Goals

- Every semester card in the editor (not the Elective options groups) has a **NOTE** box under its Total units.
- Notes are saved with the curriculum, by every editor save: new manual entry, PDF import, "Save unfinished draft"
  (including private working drafts), and edits of a Draft or returned curriculum.
- The curriculum page shows notes read-only. Its "Add note" form, the `PUT /curricula/{id}/semester-comments`
  route, its controller, request, Gate and policy method are removed (user picked "Editor only").
- Same rules as before: only while Draft or returned, only by a Chair who can edit it, 2,000 characters, a note
  needs a semester with subjects, every change is a change log line, a note is not a correction.

## Approaches

1. **Notes travel with the editor's save (picked).** One save, one unsaved-changes warning, works before the
   curriculum exists (new entries).
2. **The editor's note box saves on its own (AJAX to the old route).** Rejected: needs a saved curriculum first,
   and bypasses the editor's save and unsaved-changes flow.

## Design

- Payload: `semesterNotes`: object keyed `"{year}-{semester}"` (year 1-6, semester 1-3) → text. Sent with every
  editor save. Missing (older clients) means "leave notes unchanged".
- `SemesterComments`:
  - `rules()` / `attributes()` for the four requests (Entry, Import, Revision, Draft);
  - `normalize(notes, rows, checkSemesters)`: trims, drops empty notes, rejects unknown keys and (unless private
    working draft) notes on a semester with no subjects: error `semesterNotes.{key}` "Add a subject to this
    semester, or clear its note.";
  - `forEditing(record)`: the notes the editor starts with: the record's own notes while Draft or returned, none
    for an approved curriculum (a revision of an approved curriculum starts without notes);
  - `sync(proposal, actor, notes)`: makes the stored notes match, checks `AccessScope::canCommentOnSemesters` only
    when something changes, one change log line per change. Replaces `save()`.
- `ProposalStore::stage` syncs notes after creating a new proposal. `ImportStore::saveManual` / `save` normalize
  them first.
- `RevisionService::save`: a save that only changes notes is accepted (no "No changes to save"), but does not bump
  `edit_count`, so it is not a correction for resubmission.
- Private working drafts keep `semesterNotes` in their payload.
- Editor (`editor-sections.js`, `entry-page.js`): note box with label "NOTE", help text, maxlength 2000, error line
  `data-error="semesterNotes.{key}"`; typing marks the form unsaved; errors open the Subjects step
  (`stepper.js` `semesterNotes: 3`).
