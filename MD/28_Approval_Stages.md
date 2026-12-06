# Approval stages (OLOI and CHED)

Added Nov 18, 2026, from the project lead's meeting notes.

**Roles (Nov 25, 2026):** "OLOI" below means whoever may make OLOI's decisions: the **OLOI Approver** and the **Super
Admin** (`curricula.approve` / `curricula.return`). The **OLOI Viewer** sees the curricula and their history but makes no
decision and has no approvals queue (`MD/31_Roles_and_Permissions.md`). The change log records who decided and their
role.

CHED reviews curricula too, but **CHED is not a user of this system**. OLOI sends the checklist to CHED
outside the system and records CHED's decision here.

## Statuses

| Status (code) | Shown as | Meaning | Editable? |
|---|---|---|---|
| `draft` | Draft | Being prepared by the Department Chair. | Yes |
| `submitted` | For Approval | Sent to OLOI, waiting for OLOI's decision. | No |
| `awaiting_ched` | Waiting for CHED | Approved by OLOI and sent to CHED. Still a proposal; no version number yet. | No |
| `returned` | For Revision | Returned by OLOI with remarks and a reason. | Yes |
| `approved` | Approved | Approved by OLOI and CHED. The official version, usable in CAIS (since Dec 6, 2026). | Only as a new proposal |

Program requests keep their own four statuses (no CHED stage).

## OLOI's four options

When a curriculum is **For Approval**, OLOI chooses one of:

1. **Approved by OLOI, waiting for CHED** (`approve-oloi`) → Waiting for CHED.
2. **Approved by OLOI and CHED** (`approve`) → Approved.
3. **Return for draft corrections** (`return-draft`) → For Revision. OLOI reviewed it but did not pass it to CHED.
4. **Return for corrections in accordance with CHED** (`return-ched`) → For Revision.

When a curriculum is **Waiting for CHED**, OLOI records CHED's decision:

- **Approved by CHED** (`approve`) → Approved.
- **Return for corrections in accordance with CHED** (`return-ched`) → For Revision.
- "Return for draft corrections" is not offered, because the curriculum already went to CHED.

## Conditions (If / Then)

- If OLOI returns a curriculum:
  - Then remarks are required (both reasons).
  - Then the Department Chair may add or edit a note on each semester in the editor, as on a Draft
    ([30_Semester_Comments.md](30_Semester_Comments.md)).
  - Then the reason is saved as `return_reason` on the record and on its `approval_history` entry.
  - Then the page shows, for example, *Returned for draft corrections by OLOI.*; the remarks and the approval history show
    the reason too.
- If a returned curriculum is submitted again, reset to Draft by Admin, or approved:
  - Then `return_reason` is removed from the record. The history entries keep theirs.
- If a return was saved before Nov 18, 2026:
  - Then it has no reason, and none is shown.
- If a curriculum is Waiting for CHED:
  - Then nobody can edit it, and the Final Version of the Program of Study and the OAD Checklist cannot be downloaded.
  - Then everyone with `curricula.download` (Super Admin, OAD Admin, OLOI Approver, the program's Chair) can download
    the **Program of Study for CHED submission** (the Contents Noted checklist), and the OAD Admin can enter the BOR
    Resolution No. it prints (`MD/23_Approved_PDF_Downloads.md`,
    changed Nov 24, 2026).
- If OLOI chooses **Approved by OLOI and CHED** or **Approved by CHED**:
  - Then OLOI must enter the **date CHED noted the contents** (a valid date, not after today). It is saved with the OAD
    details, not in the snapshot, and printed on the Final Version (added Nov 24, 2026).
  - Then the proposal becomes the next official version (V1, V2, …), is copied into the CAIS tables, and the
    Program of Study (Final Version) and OAD Checklist can be downloaded (`MD/23_Approved_PDF_Downloads.md`).
  - Then the curriculum becomes **usable** in CAIS: its `curriculum_versions.status` is set to `1` in the same save
    (added Dec 6, 2026). This holds for older curricula approved without a proposal too.
  - Then earlier approved versions of that curriculum **stay usable**, so students already on them keep them. CAIS
    treats the newest usable curriculum of a program **and major** as the current one (since Dec 6, 2026). Students
    without a major follow the major the Super Admin chose on "Students without a major" (`docs/curriculum-erd.md`,
    "Picking a student's curriculum").
- If a curriculum is Waiting for CHED, For Approval, For Revision or Draft:
  - Then it is not usable (`status` stays `0`). Admin's **Reset to Draft** and **Delete curriculum** set it back to `0`.
- If someone sends an action that is not allowed from the current status (for example `return-draft` while Waiting
  for CHED, or the old plain `return`):
  - Then 422, and nothing changes.
- Curricula approved before Nov 18, 2026 keep the status Approved (they count as approved by OLOI and CHED).

## Where OLOI finds them

- **Curriculum approvals** (`/curricula/approvals`): defaults to For Approval; the status filter has **Waiting for CHED**.
- The catalog's summary cards include a **Waiting for CHED** card.

## Files

- `app/Services/Curriculum/Approval/ApprovalStatus.php`: `AWAITING_CHED`, `LABELS`, `RETURN_REASONS`, `returnReasonText()`.
- `app/Services/Curriculum/Approval/ApprovalService.php`: `DECISIONS` (which move is allowed from which status) and `transition()`.
- `app/Http/Requests/Curriculum/ApprovalRequest.php`: allowed actions; remarks required for both returns.
- `resources/views/curriculum/shared/approval/partials/actions.blade.php`: OLOI's buttons.
- `public/js/approval/approval-actions.js`: confirmation messages; remarks check for every return.
- `resources/views/components/curriculum/status.blade.php` and `resources/css/app.css`: the *Waiting for CHED* badge.
- Tests: `tests/Feature/CurriculumPublicationTest.php` (`test_approval_by_oloi_waits_for_ched_…`,
  `test_oloi_can_approve_with_ched_directly_…`, `test_returns_keep_their_reason_…`), `tests/Unit/ApprovalStatusTest.php`,
  `tests/js/approval-actions.test.js`.

## Contents Noted checklist (built Nov 24, 2026)

- The user's standard form turned out to be the **Program of Study [For Submission to CHED]** template. It is built as
  the CHED version of the Program of Study, with the Chair's semester comments in its NOTE rows
  (`MD/23_Approved_PDF_Downloads.md`, `docs/superpowers/specs/2026-11-24-program-of-study-versions-design.md`).
