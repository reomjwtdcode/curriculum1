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
| **Super Admin** | new | Everything the OAD Admin and the OLOI Approver can do, plus: Manage access (gives every user their role, and chairs their department), sets which department owns a requested program, sets version numbers, deletes curricula, and picks the major that students without a major follow ("Students without a major", `manage-version`, since Dec 6, 2026; `MD/26_Admin_Curriculum_Management.md`). Does **not** create, edit or submit curricula (that is the Chair's work). |
| **OAD Admin** | `ADMIN` | Views every curriculum; enters the BOR Resolution No. and form code (OAD details); deletes remarks and resets a curriculum to Draft; downloads every PDF; change log. |
| **OLOI Approver** | `OLOI` | Views every curriculum; the four OLOI decisions and both returns; records CHED's decision with the CHED date; reviews program requests; the Curriculum approvals queue; downloads every PDF; change log. |
| **OLOI Viewer** | new | Views every curriculum, its remarks and approval history, the change log page and program requests. **No** downloads, **no** decisions, **no** approvals queue. |
| **Department Chair** | same | No change: creates, edits and submits curricula for their department's programs and downloads their PDFs. |

Permissions (`app/Services/Curriculum/Access/Roles.php`):

| Role | Permissions |
|---|---|
| Super Admin | `view-all`, `manage-access`, `manage-version`, `remove`, `manage-review`, `manage-oad-details`, `approve`, `return`, `download` |
| OAD Admin | `view-all`, `manage-review`, `manage-oad-details`, `download` |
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
- The OAD Admin and the Super Admin see every version in the explorer by default.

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
roles to users who already exist (from the CAIS sign-in, or the local sample users).

## Local role preview

`/local/roles` (local only) offers one sample user per role: `super-admin`, `admin` (OAD Admin), `chair`, `oloi`
(OLOI Approver), `oloi-viewer`, all `@curriculum.local.invalid`. Create them with
`php artisan db:seed --class=LocalCurriculumUserSeeder`.

## Files

- `app/Services/Curriculum/Access/Roles.php`: role names, permissions, `DESCRIPTIONS` (the texts on Manage access).
- `app/Services/Curriculum/Access/AccessScope.php`: `canDownload`, `canDownloadChedSubmission`, `canViewChangeLog`,
  `canDownloadChangeLog`, `canEdit`, `scopeLabel`.
- `app/Services/Curriculum/Access/AccessManager.php`: assigning roles; the Super Admin self-protection.
- `database/migrations/2026_11_25_000001_rename_curriculum_roles.php`, `app/Console/Commands/MakeCurriculumSuperAdmin.php`.
- `resources/views/curriculum/super-admin/access/index.blade.php`, `public/js/access/access-page.js`: Manage access.
- `app/Http/Controllers/Curriculum/SuperAdmin/UndecidedMajorController.php`, `app/Services/Curriculum/Catalog/UndecidedMajors.php`,
  `resources/views/curriculum/super-admin/undecided-majors/index.blade.php`: Students without a major (Dec 6, 2026).
- `database/seeders/LocalCurriculumUserSeeder.php`, `app/Http/Controllers/Curriculum/Shared/LocalRolePreviewController.php`.
- Tests: `tests/Feature/RoleSplitTest.php`, `tests/Feature/CurriculumAccessTest.php`, `tests/js/access.test.js`,
  `tests/Feature/UndecidedMajorsTest.php`.
