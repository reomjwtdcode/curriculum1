# Semester notes in the editor Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chairs write semester notes in the editor's semester cards; the curriculum page only shows them.

**Architecture:** `semesterNotes` rides along with every editor save; `SemesterComments` validates and syncs it
inside the save transaction. The page's note form and route are removed.

**Tech Stack:** Laravel 10, Blade, native ES modules, PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-11-24-editor-semester-notes-design.md`

## Global Constraints

- Record-level checks only in `AccessScope` (`canCommentOnSemesters`).
- Keys `"{year}-{semester}"`, year 1-6, semester 1-3; up to 2,000 characters; trimmed; empty = removed.
- A notes-only save never bumps `edit_count`.
- Status strings only through `ApprovalStatus` constants.

## Review Focus

- Notes-only save of a returned proposal: accepted; resubmit still refused until a checklist change.
- A note on a semester whose last subject was removed: save refused with the error under that note.
- Revision of an approved curriculum: editor starts with no notes even though old notes exist in the table.
- Retrying a manual save with the same token: no duplicate notes or change log lines.
- Submitted curriculum: editor save refused (403), notes unchanged.

---

### Task 1: Server (tests first)

**Files:** `app/Services/Curriculum/Approval/SemesterComments.php`, `app/Data/Curriculum/ChecklistSubmission.php`,
the Entry/Import/Revision/Draft requests, `EntryService`, `ImportStore`, `ProposalStore`, `RevisionService`,
`WorkingDraftStore`, `PageFactory::revision`, `manual.blade.php` (`data-initial-notes`); remove
`SemesterCommentController`, `SemesterCommentRequest`, the route, Gate `comment-on-semesters`,
`CurriculumPolicy::commentOnSemesters`, the page form. Test: `tests/Feature/SemesterCommentsTest.php` (rewritten
around editor saves: draft notes, errors, submit lock, return + notes-only save + resubmit rule, approval hides
them, manual entry and working draft carry them, older draft/returned move them, approved revision starts empty,
page has no form).

### Task 2: Editor

**Files:** `public/js/entry/editor-sections.js` (`semesterNoteKey`, `notesForSave`, note box in `render`),
`public/js/entry/entry-page.js` (state, input, payloads, reset on new PDF), `public/js/entry/stepper.js`.
Test: `tests/js/editor-sections.test.js` (`semesterNoteKey`, `notesForSave`, `stepForErrors(['semesterNotes.1-2'])
=== 3`), then a browser check of the Subjects step.

### Task 3: Docs

`MD/30`, `MD/29`, `MD/28`, `MD/23`, `MD/Codebase_Explained.md`.
