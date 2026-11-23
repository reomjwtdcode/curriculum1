# Requested program ownership — design (approved Nov 23, 2026)

## Intent
A Department Chair who requests a new program must be able to create curricula for it once OLOI approves it.
The program stays with the chair's department when chairs change (terms end, a new chair takes over).
Admin can correct the owning department. Answers the open question in `MD/27_Cleanup_Plan.md`, Step 4.

## Approaches
- **A. The requesting chair's department owns it** (chosen by the project lead). Fits how department chairs
  already get programs (`users.curriculum_department_key`, read live by `AccessScope`).
- B. The requesting chair as a person owns it. Dropped: the program is orphaned whenever that chair leaves.

## Design
1. **Data:** new nullable `department_key` column on `curriculum_program_requests` (same format as
   `users.curriculum_department_key`: `<college>:<department>`). A new request stores the requesting chair's
   department; a chair without a department leaves it empty.
2. **Existing rows:** the migration fills `department_key` from the author's current department, only when that
   department belongs to the request's college; otherwise empty (Admin sets it). Ask before running it on the
   developer's database.
3. **Access** (only in `AccessScope`): a department chair is assigned an approved requested program, and its major
   entries, when the program's department equals theirs. Chairs with an explicit program list (no department) keep
   today's rule: every approved requested program in their college.
4. **Admin sets it** on the program request page (`/curricula/programs/{id}`), at any status: an "Owning department"
   select limited to the request's college's departments, plus Save. Guard: `can:curricula.manage-access` on the
   route and in the service. Everyone else sees the department as text, or "No department yet".
5. **Catalog:** the requested program's entry carries its department (role `primary`), so the curriculum overview
   and the Curricula department filter show it.
6. **Text:** "available in curriculum entry for Chairs assigned to this college" becomes "for Chairs of <department>".

## Calls made by the developer's assistant (approved with the design)
- Only Admin changes the department; OLOI does not pick it at approval.
- Department changes are not written to the request's review history.
- One department per requested program; no supporting departments.
- If the author changes the request's college while editing, the department is cleared.

## Non-goals
- Changing who can edit the program request itself (still only its author, while draft/returned).
- Changing access for chairs with an explicit program list.

## Tests
- Flip `CurriculumChairScopeTest::test_department_chair_sees_their_own_program_request_but_not_its_curricula_yet`.
- New: a request saves its department; a (new) chair of that department gets the approved program, another
  department's chair does not; Admin moves it and access moves; non-Admin gets 403; a department outside the
  college gets 422; the migration backfill.

## Docs
`MD/19_Department_Program_Relationships.md` (last If/Then), `MD/27_Cleanup_Plan.md` (Step 4 question and the
Bootstrap/Tailwind question answered), `docs/curriculum-module.md` line about `LOCAL_ONLY` (no confirmation needed).

## Left to the builder
- Checking a requested program's department without one database query per record in list checks.
