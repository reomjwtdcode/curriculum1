# Role split: Super Admin, OAD Admin, OLOI Approver, OLOI Viewer (design)

Date: 2026-11-25. Status: approved by the user on 2026-11-25 and built (plan: `docs/superpowers/plans/2026-11-25-role-split.md`; rules: `MD/31_Roles_and_Permissions.md`).

## Why

The office structure turned out to be different from the three roles the module has today (`ADMIN`, `Department Chair`,
`OLOI`):

- **OLOI has more than one kind of staff.** Some decide on curricula, others only need to look at them.
- **Today's `ADMIN` does two unrelated jobs.** It manages users (the Manage access page) and also does the OAD work
  (BOR Resolution No., form code, review clean-up). The user wants those split: a **Super Admin** for users, version
  numbers and deletion, and an **OAD Admin** for the OAD work.

The user also plans the module's own login later. That is not part of this work (see Non-goals).

## Goals

Five roles, one per user (as today):

| Role (stored name) | Was | Can do |
|---|---|---|
| `Super Admin` | new | **Everything the OAD Admin and the OLOI Approver can do** (user's decision, Nov 25), plus: Manage access (give any user any of the five roles, and a department for chairs); set which department owns a requested program; set a curriculum's version; delete a curriculum. So it also approves and returns (curricula and program requests), records CHED's decision, has the Curriculum approvals queue, enters OAD details, does review management, and downloads every PDF. It does **not** do the Department Chair's work (creating, editing or submitting curricula and program requests; see Non-goals). |
| `OAD Admin` | `ADMIN` | View every curriculum; review management (delete a remark, reset to Draft); OAD details (BOR Resolution No., form code); every PDF download; change log page and PDF. **No longer**: Manage access, set version, delete, set a requested program's department. |
| `OLOI Approver` | `OLOI` | Everything OLOI does today (view every curriculum, the four decisions, both returns, recording CHED's decision with the CHED date, reviewing program requests, the Curriculum approvals queue). **New**: every PDF download, not only the CHED copy. |
| `OLOI Viewer` | new | View every curriculum, its remarks, approval history and change log page, and program requests. **No** downloads of any kind (Program of Study either version, OAD Checklist, change log PDF), **no** decisions, **no** approvals queue. |
| `Department Chair` | same | No change. |

Permissions (in `app/Services/Curriculum/Access/Roles.php`):

| Role | Permissions |
|---|---|
| Super Admin | `curricula.view-all`, `curricula.manage-access`, `curricula.manage-version`, `curricula.remove`, `curricula.manage-review`, `curricula.manage-oad-details`, `curricula.approve`, `curricula.return`, `curricula.download` |
| OAD Admin | `curricula.view-all`, `curricula.manage-review`, `curricula.manage-oad-details`, `curricula.download` |
| OLOI Approver | `curricula.view-all`, `curricula.approve`, `curricula.return`, `curricula.download` |
| OLOI Viewer | `curricula.view-all` |
| Department Chair | `curricula.view-assigned`, `curricula.create`, `curricula.edit-draft`, `curricula.submit`, `curricula.download` |

`curricula.download` is new. Downloads are decided by this permission instead of by a list of role names.

The Super Admin gets "everything" as an explicit list of permissions, **not** a `Gate::before` shortcut that answers
yes to every check. A shortcut would also say yes to `curricula.create`, `curricula.edit-draft` and every policy,
which would skip the record rules in `AccessScope`.

When the Super Admin makes an OLOI decision, the decision keeps its name ("Approved by OLOI and CHED", "Returned by
OLOI"): those name the approval stage, not the person. The change log already records who did it and their role
(`actor_name`, `actor_role`), so it shows "Super Admin" there.

## Non-goals

- **Creating accounts and the login.** The user will build a login later. Until then, the Super Admin gives roles to
  users who already exist (from the CAIS sign-in, or the local sample users), exactly as Manage access works now.
- **An OLOI admin.** The user dropped it (Nov 25): not different enough from the approver.
- No change to what Department Chairs can do, to the approval steps, or to the PDFs themselves.
- **The Super Admin does not do the Chair's work** (my call, Nov 25): creating, editing and submitting curricula and
  program requests are tied to a department, and the Super Admin has none. If the Super Admin should also create or
  edit curricula, that is a separate change (which programs, and who reviews a Super Admin's own submission).

## Anti-goals (would count as failure even if it works)

- An existing user losing access they should keep, or gaining access they should not, after the rename. Every current
  `ADMIN` must end up as OAD Admin and every current `OLOI` as OLOI Approver, with no manual re-assignment.
- An OLOI Viewer getting any PDF through any route (including old links and direct URLs).
- Nobody being able to open Manage access after the change (see "First Super Admin").

## Approaches (the user picked B on 2026-11-25)

- **A. Keep the stored names `ADMIN` and `OLOI`, show "OAD Admin" / "OLOI Approver" on screen, add two roles.** No data
  change. Trade-off: the database name and the screen name differ.
- **B. Rename the stored roles** to `OAD Admin` and `OLOI Approver`, add two roles. **Picked.** One name everywhere.
  Trade-off: a migration renames rows in the roles table, and it must be run on the real database. Anything outside
  this module that checks the role name `ADMIN` or `OLOI` would break (none is known in this repository).

## How (decided)

1. **Rename migration** (new file in `database/migrations/`, the default connection, where
   `2026_10_21_000001_create_permission_tables.php` created the roles table): rename the `web`-guard role rows
   `ADMIN` → `OAD Admin` and `OLOI` → `OLOI Approver`. Renaming the row keeps every user's link to it
   (`model_has_roles.role_id`), so existing accounts follow automatically. `down()` renames them back.
   - If the target name already exists (for example the seeder ran first and created an empty `OAD Admin`), the
     migration moves that role's users and permissions onto the renamed row and deletes the empty one, instead of
     failing on the unique name.
   - It clears Spatie's permission cache (`PermissionRegistrar::forgetCachedPermissions()`), **not** `cache:clear`
     (the cache holds PDF import previews).
   - Run order: migrate, then `db:seed --class=CurriculumRoleSeeder` (creates the two new roles and syncs every role's
     permissions). Running it on the real database needs the user's OK first (CLAUDE.md).
2. **`Roles.php`**: constants `SUPER_ADMIN`, `OAD_ADMIN`, `CHAIR`, `OLOI_APPROVER`, `OLOI_VIEWER`; the permission table
   above; `curricula.download` added. Every `Roles::ADMIN` / `Roles::OLOI` use moves to the new constants.
3. **`AccessScope`** (record rules stay only here):
   - `canDownload()` and `canDownloadChedSubmission()`: `$user->can('curricula.download')` replaces the role lists. The
     status rules and the Chair's own-programs rule (through `canView`) stay as they are.
   - `canViewChangeLog()`: allowed for anyone with `view-all`, and Chairs for their assigned programs (same rule as
     today, now also covering Super Admin and OLOI Viewer).
   - New `canDownloadChangeLog()`: `canViewChangeLog()` **and** `curricula.download`. The change log PDF route uses it
     (through a new `CurriculumPolicy` ability), so the OLOI Viewer sees the page but not the PDF; the page hides the
     download button for them.
   - `scopeLabel()`: "<role> · All departments" for every all-departments role ("Super Admin · All departments",
     "OAD Admin · …", "OLOI Approver · …", "OLOI Viewer · …").
   - `canEdit()`: keeps refusing the OAD Admin, and refuses the Super Admin the same way. Both OLOI roles have no edit
     permissions, so they cannot edit either.
4. **Manage access page** (`resources/views/curriculum/admin/access/index.blade.php`, `public/js/access/access-page.js`):
   lists the five roles, with a one-line description each; badge colours per role; the department fields only for
   Department Chair (as today). Guarded by `curricula.manage-access`, so only the Super Admin opens it.
   - A Super Admin cannot change their own role (today's "Ask another administrator to change your role" rule, now for
     the Super Admin).
5. **Other role-name checks** move to permissions:
   - `comparison.blade.php`: `hasAnyRole(['ADMIN', 'OLOI'])` → `@can('curricula.view-all')`.
   - `CatalogPageFactory`: the "show every version by default" rule applies to OAD Admin and Super Admin (the Super
     Admin sets versions, so they need to see all of them).
   - Sidebar **Program requests** link: shown to `curricula.create`, `curricula.approve`, `curricula.view-all` or
     `curricula.manage-access` (the route already lets every all-departments role read the list; the OAD Admin would
     otherwise lose the link with `manage-access`).
6. **First Super Admin.** After the rename nobody has `manage-access`. A new artisan command
   `curriculum:make-super-admin {email}` gives that existing user the Super Admin role (other CAIS modules' roles kept,
   as `AccessManager::assign()` does). Run once per environment, with the user's OK on the real database.
7. **Local role preview** (`/local/roles`, `LocalCurriculumUserSeeder`, `LocalRolePreviewController`): five sample
   users. Existing emails keep their meaning (`admin@…` = OAD Admin, `oloi@…` = OLOI Approver); new
   `super-admin@curriculum.local.invalid` and `oloi-viewer@curriculum.local.invalid`.
8. **Docs**: new `MD/31_Roles_and_Permissions.md` (the table above, the If/Then rules, the first-Super-Admin step);
   update `MD/23_Approved_PDF_Downloads.md` (OLOI Approver now downloads everything; OLOI Viewer nothing; the OAD
   details status line is shown to everyone who can download, so the OLOI Approver sees it too), `MD/28_Approval_Stages.md`
   (OLOI → OLOI Approver), `MD/Codebase_Explained.md` (roles section), `docs/curriculum-module.md`, `PRODUCT.md`
   (roles list), and `CLAUDE.md`/`AGENTS.md` only if they name a role.
9. **Tests**: role permission table (`tests/Unit/PermissionChecksTest.php` keeps catching unknown permission names);
   each role's downloads (OLOI Viewer gets 403 on all four PDF routes, OLOI Approver gets the Final Version and OAD
   Checklist); Manage access only for Super Admin (OAD Admin gets 403); version and delete only for Super Admin;
   review management and OAD details for OAD Admin and Super Admin; the Super Admin can approve, return, record
   CHED's decision, download every PDF and open the approvals queue, but cannot create, edit or submit a curriculum; the rename migration keeps existing users' roles; the
   make-super-admin command; scope labels; `tests/js/access.test.js` for the new role descriptions.

## Rollout order (each environment)

1. Deploy the code. Until step 2 runs, users with the old `ADMIN` / `OLOI` names have no module role and cannot open
   the module, so steps 2 to 4 follow straight away.
2. `php artisan migrate` (the rename).
3. `php artisan db:seed --class=CurriculumRoleSeeder` (new roles, every role's permissions).
4. `php artisan curriculum:make-super-admin <email>` (the first Super Admin).

On the user's real database, each of steps 2 to 4 waits for the user's OK.

## Left to the builder

- Exact wording of the role descriptions on Manage access and the badge colours (follow `docs/design-reference.md`).
- Test names and how the existing tests that use `Roles::ADMIN` / `Roles::OLOI` are split between the new roles (each
  test should keep testing the job it tested: user management → Super Admin, OAD work → OAD Admin).
