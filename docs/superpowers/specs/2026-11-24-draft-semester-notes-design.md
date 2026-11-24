# Semester notes on drafts: design

Date: 2026-11-24
Status: approved by the user on 2026-11-24

## Why

The Department Chair's semester comments (`MD/30_Semester_Comments.md`) print in the NOTE line of each semester
on the Program of Study for CHED submission (the Contents Noted checklist). Today a Chair can write them only while
OLOI has returned the curriculum. A curriculum that OLOI approves on the first submission can never carry notes to
CHED. The user wants Chairs to write them while the curriculum is still a **Draft** as well as when it is returned
for either reason (draft corrections, or corrections in accordance with CHED).

## Goals

- A Chair who may edit the curriculum can add, change and remove semester notes while it is **Draft** or
  **For Revision** (returned, either reason).
- Notes lock once the curriculum is submitted, as today.
- When a Chair edits an older draft that is not a proposal, the edits go into a new proposal; the notes move with
  them, as they already do for returned curricula.
- The page says **note** instead of **comment** ("Add note", "Department Chair's note"), matching the NOTE line
  on the CHED form.

## Non-goals

- No change to who can see notes, where they print, or when they are hidden (after final approval).
- A note is still not a correction: resubmitting a returned curriculum still needs a saved checklist change.
- OLOI and Admin still cannot write notes.
- Code, routes, the table (`curriculum_semester_comments`) and change log action names keep the word "comment".

## Approaches

1. **Widen the existing rule (picked).** `AccessScope::canCommentOnSemesters` allows Draft as well as Returned;
   `RevisionService::save` copies notes for a non-proposal source that is Draft or Returned. Everything else
   (page, PDF, change log) already works for any status before final approval.
2. **A separate notes feature for drafts.** Rejected: two stores for the same NOTE line, and the CHED PDF would
   have to merge them.

## Design

- `AccessScope::canCommentOnSemesters`: status in [Draft, Returned] and `canEdit`.
- `RevisionService::save`: copy semester comments from a non-proposal source whose status is Draft or Returned.
  OAD details keep their current rule (copied only from a returned source): the BOR number belongs to a
  submission, and this change is about notes only.
- `semester-comment.blade.php`: wording "note"; help text says it prints in the NOTE line of the Program of Study
  for CHED submission.
- Change log lines and the flash message say "Semester note …". The change log label is built when the log is
  shown, so older lines read "note" too; nothing stored is rewritten.
- Tests: `SemesterCommentsTest` expects drafts to allow notes and keeps the lock-after-submit, final-approval and
  PDF checks; a new test covers an older draft's notes moving to its proposal.
- Docs: `MD/30_Semester_Comments.md` and any doc that says "only while returned".
