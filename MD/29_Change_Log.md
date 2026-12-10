# Change log (logsheet)

Added Nov 18, 2026, from the project lead's meeting notes: "There should be a logsheet for changes with every
curriculum: the changes, when it was changed, and who changed it."

**Applied to the developer's local CAIS database on Nov 18, 2026** (batch 7, at the developer's request; previewed with
`--pretend` first, only this migration was pending). It created 123 lines for 33 curriculum series, from 41
publications and 8 proposals.

Other databases (for example production CAIS) need the same migration **before** this code runs there. Until it runs,
every save, approval or Admin action fails, because each one writes a log line in the same transaction:
`php artisan migrate --database=cais_migrations --path=database/migrations/cais`.

## What it shows

One line per change, for the whole curriculum **series** (every version and proposal), newest first:

| Column | Example |
|---|---|
| Date and time | Nov 18, 2026 2:15 PM |
| Changed by | Name, and role underneath |
| Version | Version 2, or Proposal (not approved yet) |
| Change | Edits saved |
| Details | Changed IT 1200 Programming 1: Descriptive title. Also changed: Effective year. |

## What is logged

| Change | When | Details |
|---|---|---|
| Curriculum created | First save of a manual entry or PDF import | Source and number of checklist rows |
| Revision proposal started | First edit of an approved version | The version it is based on, and what changed |
| Edits saved | Every later save that changes content | Subjects added, removed or changed (with the fields), other parts changed |
| Submitted to OLOI | Chair submits | |
| Approved by OLOI, waiting for CHED | OLOI | "With remarks" when remarks were given |
| Approved by OLOI and CHED / Approved by CHED (recorded by OLOI) | OLOI | The official version number |
| Returned by OLOI | OLOI | The reason, and "With remarks" |
| Status reset to Draft by Admin, OLOI remark deleted by Admin | Super Admin (also the OAD Admin before Dec 10, 2026; the labels still say "Admin") | |
| Version number changed | Super Admin | From and to |
| OAD details changed | OAD Admin or Super Admin, only when a value really changes | Old and new value |
| Removed from the catalog | Super Admin | One line per removed version |
| Semester note added / changed / removed | Department Chair, with an editor save while Draft or returned | The semester and the note text ([30_Semester_Comments.md](30_Semester_Comments.md)) |
| Change log started | Once per series, when the migration ran | Earlier edits were not recorded |

## Conditions (If / Then)

- If a change fails or is refused (for example a 422):
  - Then no line is written. The line is part of the same database transaction as the change.
- If a save changes nothing (for example only finishing an unfinished draft):
  - Then no line is written.
- If someone saves a private working draft ("Save unfinished draft"):
  - Then nothing is logged. Those drafts are private until saved as a curriculum.
- If OLOI gives remarks:
  - Then the line says "With remarks (shown with the curriculum)". The remark text is **not** copied, because the OAD Admin
    or Super Admin can delete a remark and a copy would keep it alive.
- If a user's name changes later:
  - Then lines written after Nov 18, 2026 keep the name saved with them. Lines copied from older history look the name
    up by user ID; an unknown user shows as "User #ID".
- If a curriculum is removed from the catalog:
  - Then its lines stay in the table, but the page is no longer reachable (404), like the curriculum itself.
- Lines are never edited or deleted by the app.

## Older history (copied by the migration)

The records already kept some history. The migration copies it, marked "Copied from the saved history":
creation (date and owner), every `approval_history` entry (submit, approve, return with reason, Admin reset),
`version_history`, deleted remarks, the last OAD details edit, and removal. Then it adds **Change log started**,
because edits saved before then were never recorded and cannot be rebuilt.

## Who can see it

- **Every all-departments role** (Super Admin, OAD Admin, OLOI Approver, OLOI Viewer): every curriculum they can view.
  Since Dec 10, 2026 the OAD Admin and OLOI do not see some statuses (`MD/31`); in a curriculum they can see, the lines
  about a version they cannot open (for example a newer draft revision) are left out.
- **Department Chairs:** only curricula of their assigned programs.
- **Anyone else** (for example a user with only the view-approved permission): no.
- All of them except the OLOI Viewer can also download the PDF (it needs `curricula.download`:
  `AccessScope::canDownloadChangeLog`, MD/31).
- Rule: `AccessScope::canViewChangeLog` → `CurriculumPolicy::viewChangeLog` → Gate `view-change-log`.

## Where

- **Change log** button on the curriculum page (next to Compare) → `GET /curricula/{id}/change-log`
  (`curricula.change-log`).
- **Download change log (PDF)** on that page → `GET /curricula/{id}/change-log/download`
  (`curricula.change-log.download`, 20 per minute). A4 landscape, CLSU letterhead, page numbers.
  File name: `{program-slug}-change-log.pdf`.
- Times on the page and in the PDF are Philippine time (`config('curriculum.timezone')`); `occurred_at` is saved in
  UTC (since Dec 10, 2026; before that the page showed UTC).

## Files

- `database/migrations/cais/2026_11_18_000001_create_curriculum_change_log.php`, `app/Models/Cais/ChangeLogEntry.php`
- `app/Services/Curriculum/ChangeLog/ChangeLog.php`: action names, labels, `add()` (write), `forSeries()` (read, with the
  text for each line).
- `app/Services/Curriculum/ChangeLog/ChangeSummary.php`: what an edit changed (subjects matched by `row_key`).
- `app/Services/Curriculum/ChangeLog/ChangeLogSheet.php`: one curriculum's log for the page and PDF (access check).
- `app/Services/Curriculum/Export/ChangeLogPdf.php`, `app/Http/Controllers/Curriculum/Shared/ChangeLogController.php`
- Views: `resources/views/curriculum/shared/change-log/index.blade.php` (page), `pdf.blade.php` (PDF).
- Writers: `ProposalStore::stage`, `RevisionService::save`, `ApprovalService::transition`, `ReviewManagement::update`,
  `VersionService::set`, `OadDetailsService::save`, `RemovalService::remove`, `SemesterComments::sync`.
- Tests: `tests/Feature/ChangeLogTest.php`, `tests/Unit/ChangeSummaryTest.php`.
