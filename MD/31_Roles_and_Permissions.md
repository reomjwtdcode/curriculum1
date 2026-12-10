# Roles and permissions (Super Admin, OAD Admin, OLOI Approver, OLOI Viewer)

Changed Nov 25, 2026, from the project lead's direction. Design: `docs/superpowers/specs/2026-11-25-role-split-design.md`.

Before this change the module had three roles: `ADMIN`, `Department Chair` and `OLOI`. Two things changed:

- **OLOI has two kinds of staff.** Some decide on curricula (OLOI Approver), others only look at them (OLOI Viewer).
- **Today's Admin did two jobs.** Managing users moved to a new **Super Admin**, together with setting version numbers
  and deleting curricula. The OAD work stayed with the **OAD Admin**.

## The five roles

Each user has one module role (roles from other CAIS modules are kept).

| Role | Was | Can do |
|---|---|---|
| **Super Admin** | new | Everything the OAD Admin and the OLOI Approver can do, plus: Manage access (gives every user their role, and chairs their department), sets version numbers, deletes remarks and resets a curriculum to Draft (only the Super Admin since Dec 10, 2026), and deletes curricula. Sees every status. (The "Students without a major" page of Dec 6, 2026 was removed on Dec 8, 2026: CAIS picks each student's curriculum.) Does **not** create, edit or submit curricula (that is the Chair's work). |
| **OAD Admin** | `ADMIN` | Views only the curricula OLOI has approved: **Waiting for CHED** and **Approved** (since Dec 10, 2026); enters the BOR Resolution No. and form code (OAD details) at both; downloads every PDF; change log. No longer deletes remarks or resets to Draft (Dec 10, 2026). |
| **OLOI Approver** | `OLOI` | Views every curriculum **except drafts** (since Dec 10, 2026; For Revision stays); the four OLOI decisions and both returns; records CHED's decision with the CHED date; the Curriculum approvals queue; downloads every PDF; change log. |
| **OLOI Viewer** | new | Views every curriculum **except drafts** (since Dec 10, 2026), its remarks and approval history and the change log page. **No** downloads, **no** decisions, **no** approvals queue. |
| **Department Chair** | same | No change: creates, edits and submits curricula for their department's programs and downloads their PDFs. |

Permissions (`app/Services/Curriculum/Access/Roles.php`):

| Role | Permissions |
|---|---|
| Super Admin | `view-all`, `manage-access`, `manage-version`, `remove`, `manage-review`, `manage-oad-details`, `approve`, `return`, `download` |
| OAD Admin | `view-all`, `manage-oad-details`, `download` (`manage-review` removed Dec 10, 2026) |
| OLOI Approver | `view-all`, `approve`, `return`, `download` |
| OLOI Viewer | `view-all` |
| Department Chair | `view-assigned`, `create`, `edit-draft`, `submit`, `download` |

(All names start with `curricula.`.) `curricula.download` is new: every PDF download needs it, together with the
record rules in `AccessScope` (status, and a Chair's own programs).

## Conditions (If / Then)

- If a user has no `curricula.download` (the OLOI Viewer):
  - Then no download button shows, and the four PDF routes (Final Version, OAD Checklist, CHED copy, change log PDF)
    answer 403.
  - Then the change log page still opens, without its "Download change log (PDF)" button.
  - Then the "OAD details complete / pending" line does not show (it shows to everyone who can download the OAD
    Checklist, so the OLOI Approver sees it now).
- If the Super Admin makes an OLOI decision:
  - Then the decision keeps its name ("Approved by OLOI and CHED", "Returned by OLOI"): it names the approval stage.
  - Then the change log shows who did it and their role (Super Admin).
- If a Super Admin tries to change their own role on Manage access:
  - Then 422 and nothing changes. Another Super Admin has to do it, so the last one cannot lock everyone out.
- If the OAD Admin opens Manage access or tries to set a version or delete a curriculum:
  - Then 403.
- The top bar names the role of every all-departments user: "Super Admin · All departments", "OAD Admin · …",
  "OLOI Approver · …", "OLOI Viewer · …".
- The OAD Admin and the Super Admin see every version they may open in the explorer by default.

## Which statuses each role sees (Dec 10, 2026)

Asked for by the developer. Design: `docs/superpowers/specs/2026-12-10-status-visibility-by-role-design.md`.

| Role | Sees |
|---|---|
| Super Admin | every status |
| OAD Admin | Waiting for CHED, Approved |
| OLOI Approver, OLOI Viewer | Approved, Waiting for CHED, For Approval, For Revision (not Draft) |
| Department Chair | unchanged: every status, for its own programs |

- The list is `Roles::VISIBLE_STATUSES`; `AccessScope::canView` applies it to `curricula.view-all`, so every record
  check follows (opening a curriculum or its link, compare, downloads, OAD details, the change log page). A curriculum
  a role cannot see is left out of the catalog, its status counts, "newer version" note and compare options.
- If the user has a role that is not listed (the Super Admin), nothing is limited. With several listed roles, the user
  sees what any of them sees.
- The status filters (catalog and Curriculum approvals) and the catalog's status cards offer only these statuses.
  `/curricula/approvals?status=draft` is refused for OLOI (validation error).
- If an approved curriculum is reset to Draft: OLOI and the OAD Admin can no longer open it or its change log.
- The change log of a curriculum they can see keeps its whole history, but leaves out the lines about a version they
  cannot open (for example a newer draft revision).
- Rollout: the new statuses apply as soon as the code is deployed. Removing `manage-review` from the OAD Admin needs
  `php artisan db:seed --class=CurriculumRoleSeeder` on each accounts database; until then the OAD Admin still has it.

## Rollout (each environment)

Existing accounts move automatically: every `ADMIN` becomes OAD Admin, every `OLOI` becomes OLOI Approver.

1. Deploy the code. Until step 2 runs, users with the old names have no module role and cannot open the module, so
   steps 2 to 4 follow straight away.
2. `php artisan migrate`: `2026_11_25_000001_rename_curriculum_roles` renames the two role rows. If the seeder already
   made a role with the new name, the old role's users move onto it and the old row is deleted. It clears only
   Spatie's permission cache (never `cache:clear`: the cache holds PDF import previews).
3. `php artisan db:seed --class=CurriculumRoleSeeder`: creates Super Admin and OLOI Viewer and sets every role's
   permissions.
4. `php artisan curriculum:make-super-admin <email>`: makes an existing user the first Super Admin. Until then nobody
   can open Manage access.

On the real database, each of steps 2 to 4 waits for the user's OK.

**Accounts:** with the module's own login switched on (`CURRICULUM_OWN_LOGIN=true`), the Super Admin also creates
accounts, resets passwords and deactivates accounts from Manage access (MD/32). With it off, the Super Admin gives
roles to users who already exist (from the CAIS sign-in).

## Test accounts (developer's computer)

The local role switcher (`/local/roles` and its sample users' seeder) was removed on Dec 9, 2026. On a developer's
computer everyone signs in like on a server, with test accounts made by `curriculum:make-test-accounts` (MD/32):
one account per role and one college-wide Department Chair per college.

## Files

- `app/Services/Curriculum/Access/Roles.php`: role names, permissions, `DESCRIPTIONS` (the texts on Manage access).
- `app/Services/Curriculum/Access/AccessScope.php`: `canDownload`, `canDownloadChedSubmission`, `canViewChangeLog`,
  `canDownloadChangeLog`, `canEdit`, `scopeLabel`.
- `app/Services/Curriculum/Access/AccessManager.php`: assigning roles; the Super Admin self-protection.
- `database/migrations/2026_11_25_000001_rename_curriculum_roles.php`, `app/Console/Commands/MakeCurriculumSuperAdmin.php`.
- `resources/views/curriculum/super-admin/access/index.blade.php`, `public/js/access/access-page.js`: Manage access.
- Tests: `tests/Feature/RoleSplitTest.php`, `tests/Feature/CurriculumAccessTest.php`, `tests/js/access.test.js`,
  `tests/Feature/RemovedFeaturesTest.php` (program requests and "Students without a major" stay removed, Dec 8, 2026).
