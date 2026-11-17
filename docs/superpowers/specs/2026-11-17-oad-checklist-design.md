# OAD Checklist download — design

Date: 2026-11-17
Status: approved by the user on 2026-11-17 (with the access change below)

## Why

Approved curricula need two printable forms, not one:

1. **Program of Study** (OVPAA / CHED notation) — already generated today, but the button calls it "checklist".
2. **OAD Checklist** — the Office of Admissions form (`ACA.OAD.YYY.F.183 …` for BSIT) that the
   Records-in-Charge uses to track a student's grades. It is not generated today.

The reference is the BSIT 2024 OAD Checklist PDF the user supplied.

In this system the Admin role **is** OAD.

## Goals

- **Who can download (both PDFs):** Admin (OAD) and Department Chairs, the Chairs only for the programs
  assigned to them. **OLOI can no longer download either PDF**; they view the curriculum in the system only.
  This replaces the Nov 9, 2026 rule in `MD/23_Approved_Checklist_Downloads.md` that every role could download.
- OAD (Admin) can enter, per approved curriculum version, the **BOR Resolution No.** and the **form code**
  (the footer line, e.g. `ACA.OAD.YYY.F.183 (Revision No. 0; August 12, 2024)`).
- Until OAD enters them, the checklist still downloads, with placeholders, and the curriculum page shows that
  OAD details are pending.
- The existing download is renamed to Program of Study.

## Non-goals

- No student data: Name, Grade, "Rechecked", "Prepared by" and the "Total No. of Subjects/Units Passed",
  "Total Weighted Average" and "Grade Point Average" lines print as blank lines to fill in by hand.
- No change to what the Program of Study contains (only who can download it, see Goals).
- No change to the saved approved snapshot.

## Anti-goals (would be a failure even if it works)

- NSTP units counted in the OAD Checklist totals (the form says 20 / 146, not 23 / 152).
- NSTP units dropped from the Program of Study totals (it still counts them).
- A missing BOR number or form code silently printed as nothing. Missing values must be visibly pending.
- Editing OAD details changing the approved snapshot or its hash.

## Constraints

- Laravel 10, Blade, Dompdf (already used by `ChecklistPdf`), PSR-12, no new JS frameworks.
- Record-level checks live in `AccessScope` only; routes keep coarse role guards.
- New migrations must not be run on the real database without asking the user first.
- Reuse the existing PDF safety settings (no remote fetching, no PHP, no JS; Blade escaping).

## Approaches considered

Where to store the BOR number and form code:

1. **New small table keyed by curriculum version — chosen.** Does not touch the approved snapshot or the
   legacy CAIS tables; easy to add fields later (for example Revision No. as its own field).
2. Two new columns on the CAIS `curriculum_versions` table. Simpler to read, but changes a legacy table.
3. Inside the saved snapshot (`source_record`). Rejected: the snapshot is hashed, so editing it after approval
   breaks change detection.

How to know which units print in brackets and are left out of OAD totals:

1. **Fixed rule: subject codes starting with `NSTP` — chosen.** NSTP is non-credit nationally; no data entry,
   cannot be forgotten.
2. OAD ticks non-credit subjects per curriculum. Rejected: flexible but easy to forget, and totals are wrong
   until done.

## What gets built

### 1. Storage

- New table `curriculum_oad_details` on the same connection as `curriculum_publications` (migration in
  `database/migrations/cais/`):
  - `record_id` (string 80, unique, references `curriculum_publications.record_id`)
  - `bor_resolution` (string, nullable)
  - `form_code` (string, nullable)
  - `updated_by` (user id, nullable), timestamps
- One row per approved curriculum version. A new revision has no row, so it starts as pending.
- The catalog loader adds `oad_details` (`bor_resolution`, `form_code`, `complete` bool) to each record.

### 2. OAD enters the details (Admin only)

- New permission `curricula.manage-oad-details`, granted to Admin in `Roles::PERMISSIONS`.
- Route `PUT /curricula/{curriculum}/oad-details`, guarded by `can:curricula.manage-oad-details` and the
  usual save throttle.
- Record-level check in `AccessScope` (new `canManageOadDetails`): record is approved, not a proposal, and
  visible to the user.
- UI: an "OAD details" panel on the approved curriculum page, next to the existing Admin version controls,
  with two text fields and Save. Both fields are optional so OAD can save one at a time; values are trimmed;
  max 100 characters for BOR, 191 for form code. Saving shows a success message like the version controls do.

### 3. Status on the curriculum page

- Shown on approved curricula to Admin and the Chairs who can download, next to the download buttons
  (OLOI does not see download buttons, so the status is not shown to them):
  - **OAD details pending** — when either value is missing (names which one is missing).
  - **OAD details complete** — when both are saved.

### 4. Download buttons

- Existing button renamed **Download Program of Study (PDF)**. Route and contents unchanged.
- New button **Download OAD Checklist (PDF)**, route `GET /curricula/{curriculum}/download/oad-checklist`,
  same throttle and the same `download-curriculum` gate.
- `AccessScope::canDownload()` changes for both PDFs: the record is approved, not a proposal, visible to the
  user, **and the user is Admin or a Department Chair** (Chairs already only see their assigned programs).
  OLOI gets `false`, so neither button shows for them and the routes refuse them.
- Status codes match the existing download: 403 not approved or not allowed to download (OLOI on a record
  they can view), 404 unknown/not visible, 503 catalog unavailable.

### 5. The OAD Checklist PDF

New service `OadChecklistPdf` beside `ChecklistPdf`, with its own Blade view. Layout follows the BSIT
reference:

- **Header (first page):** CLSU seal (cropped from `public/images/clsu-pdf-letterhead.jpeg`, saved as
  `public/images/clsu-seal.png`), then centered: *Republic of the Philippines* / **CENTRAL LUZON STATE
  UNIVERSITY** / *Science City of Muñoz, Nueva Ecija* / OFFICE OF ADMISSIONS /
  **CHECKLIST - {PROGRAM NAME IN CAPITALS}** / `(BOR Res. No. {bor}; Effective SY {effective year})`.
  - Missing BOR → `BOR Res. No. ________`. Missing effective year → `Effective SY ________`.
  - If the record has a major, a line `MAJOR IN {MAJOR}` under the title.
- **Body:** ordinal year headings (FIRST YEAR …), then per semester a table: Catalogue No. (code), Descriptive
  Title, Units, Grade (blank underline), Prerequisite. Semester 3 is headed "Mid Year / Summer".
  Semester total under the Units column. Rows print exactly as saved (e.g. `ITELEC 4___ (IT Elective 1)`).
- **NSTP rule:** any subject whose code, trimmed, starts with `NSTP` (case-insensitive) prints its units as
  `[3]` and is excluded from the semester total and grand total. This applies only to this PDF.
- **Totals:** `Total No. of Units: {sum}` under the Name line, summing checklist rows (not elective options),
  without NSTP. If any counted row has no units, print the sum and "Some units not recorded".
- **End blocks:** Name line, "Prepared by: ____ Records-in-Charge", the four blank "passed / average" lines,
  "Rechecked: ____".
- **Elective lists:** after the checklist, "List of Professional Electives", one table per saved elective
  group (group name as saved, e.g. MAJOR IN SOFTWARE SYSTEMS …), columns Catalogue No., Descriptive Title,
  Units, Pre-requisite.
- **Footer on every page:** form code on the left, *Not valid without seal or with erasure or alteration.* on
  the right. Missing form code → `Form code pending`.
- A4, DejaVu Sans, monochrome. Same Dompdf options as `ChecklistPdf`.
- Filenames use one shared scheme, built from the program name the same way for both PDFs:
  `{program-slug}-v{version}-program-of-study.pdf` and `{program-slug}-v{version}-oad-checklist.pdf`.

### 6. Tests

Feature tests covering: download access for both PDFs (Chair assigned → allowed, Chair unassigned → 404,
OLOI → 403 and no buttons, Admin → allowed; approved vs draft vs proposal), replacing the existing
"all roles download" test; placeholders when details are missing; real values after saving; NSTP brackets and totals
(BSIT fixture: 20 per first-year semester, 146 overall) while the Program of Study total is unchanged; only
Admin can save OAD details; saving on a non-approved record is refused; status label states.

### 7. Docs

- Update `MD/23_Approved_Checklist_Downloads.md` (rename to Program of Study, add the OAD Checklist section).
- Mention the new table in the curriculum ERD docs.

## Decisions confirmed by the user (2026-11-17)

- Admin and Chairs (their programs) download both PDFs; OLOI views only.
- OAD details are per curriculum version; a revision starts pending.
- Both fields optional and editable at any time; the last editor and time are recorded.
- The status shows on the curriculum detail page only, not in the list of curricula.
- Both PDFs share one filename scheme (`…-program-of-study.pdf`, `…-oad-checklist.pdf`).
- A4 paper, like the Program of Study.
- Elective list heading is generic ("List of Professional Electives").

## Later (not in this work)

- A fix to manual curriculum entry, to be discussed separately.

## Left to the builder

- Exact Blade/CSS for the PDF tables and the Admin panel (follow existing version-controls styling).
- How the catalog loader joins `curriculum_oad_details`.
- Seal crop dimensions.
