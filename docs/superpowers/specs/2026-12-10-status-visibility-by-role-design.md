# Which statuses each office role sees (Dec 10, 2026)

## Intent
Each office sees only the stages it works on. The developer's rule:
- **OAD Admin** sees a curriculum only once OLOI has approved it: **Waiting for CHED** (approved by OLOI) and
  **Approved** (approved by OLOI and CHED). It enters the BOR Resolution No. at both stages, as decided on Nov 24.
- **OLOI Approver** and **OLOI Viewer** see everything except **Draft**. **For Revision** (returned) stays visible.
  A curriculum the Admin resets to Draft disappears for them like any other draft.
- **OAD Admin can no longer delete review remarks or reset a curriculum to Draft.** The Super Admin keeps both.
- Super Admin and Department Chairs: unchanged.

## Non-goals
- No change to stored data, no migration.
- No change to what Chairs, or users with only `curricula.view-approved` / `curricula.revise-approved`, see.

## Approaches
- **A (picked): a status list per role.** `Roles::VISIBLE_STATUSES` names the statuses each office role sees;
  `AccessScope` applies it. Reads the way the rule was described; a later change is one line.
- B: new permissions ("view drafts", "view in review") given to roles by the seeder. Fits the permission style and
  could be given to one person, but "who sees what" is split across permission names.
- Rejected: filtering only the lists. Drafts would still open from a link, and record checks belong in `AccessScope`.

## Design
1. **`Roles::VISIBLE_STATUSES`**: `OAD Admin` → Approved, Waiting for CHED; `OLOI Approver` and `OLOI Viewer` →
   Approved, Waiting for CHED, For Approval, For Revision. A role not listed (the Super Admin) sees every status.
   A user with several roles sees what any of them sees.
2. **`AccessScope`** gets `visibleStatuses($user)` and uses it in the `curricula.view-all` branch of `canView`. Every
   record check built on `canView` follows: opening a curriculum or its link, compare, downloads, OAD details, the
   change log page. The Chair and view-approved branches are untouched.
3. **Lists.** The catalog already filters with `canView`, so its list, status counts, "newer version" note and
   proposal links follow. The status filter (catalog and approval list) and the catalog's status cards show only the
   visible statuses. `ApprovalListService` (OLOI's queue) refuses a status the user cannot see and drops rows
   `canView` refuses (today it skips `AccessScope` for view-all users).
4. **Change log.** An approved curriculum's log keeps its full history (its draft-stage lines share its record ID).
   Lines about a version the user cannot open (for example a newer draft revision) are left out.
5. **Review management.** `curricula.manage-review` is taken out of the OAD Admin's permissions and its role
   description. The delete-remark and reset buttons already check that permission. Takes effect after
   `php artisan db:seed --class=CurriculumRoleSeeder` on each accounts database (local `curriculum`, then the cloud
   test server): ask before each run.

## Tests (written first)
- `canView` per role and status: OAD Admin (only Approved and Waiting for CHED), OLOI Approver and Viewer (not
  Draft), Super Admin (all), Chair (unchanged).
- Catalog: hidden curricula are not listed, cannot be opened by link, and their status is not offered as a filter.
- OLOI's queue with `status=draft` is refused, and no draft appears in it.
- Change log: a hidden newer draft's lines are not shown; the approved version's own history is.
- OAD Admin: 403 on deleting a remark or resetting status, no buttons; still saves the BOR number at Waiting for CHED.

## Docs to update
`MD/31_Roles_and_Permissions.md`, `MD/27_Cleanup_Plan.md`, `MD/28_Approval_Stages.md`, `MD/Codebase_Explained.md`.
