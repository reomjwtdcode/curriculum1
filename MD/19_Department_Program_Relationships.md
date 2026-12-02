# Department and program relationships

Which departments own or support each program, how that shows in the catalog, and how it decides a Department Chair's access.

## Files Used (Source of Truth)

- Inventory
  - `database/imports/clsu-programs.json` (colleges, departments, programs, majors, `program_departments` links)
- Services
  - `app/Services/Curriculum/Reference/ProgramManifest.php` (reads and validates the inventory; exposes departments per program;
    `requestedProgramEntries()` gives approved requested programs their owning department)
  - `app/Services/Curriculum/Access/AccessScope.php` (`assigned()`, `programKeys()`: the one access rule)
  - `app/Services/Curriculum/Access/AccessManager.php` (admin assigns a role + college + department)
  - `app/Services/Curriculum/Reference/ProgramRequestService.php` (`save()` records the requesting chair's department;
    `setDepartment()` lets the Super Admin change it; it was the Admin's job before Nov 25, 2026, MD/31)
- Super Admin screens
  - `app/Http/Controllers/Curriculum/SuperAdmin/AccessController.php`, `app/Http/Requests/Curriculum/AccessRequest.php`
  - `resources/views/curriculum/super-admin/access/index.blade.php`
  - Program request page: `ProgramController::department()`, `app/Http/Requests/Curriculum/ProgramDepartmentRequest.php`,
    `resources/views/curriculum/shared/programs/partials/department.blade.php` (route `curricula.programs.department`)
- Migrations
  - `database/migrations/2026_10_28_000001_add_curriculum_department_to_users.php` (`users.curriculum_department_key`)
  - `database/migrations/2026_11_23_000001_add_department_to_program_requests.php` (`curriculum_program_requests.department_key`)
- Tests
  - `ProgramDepartmentTest`, `CurriculumExplorerTest`, `LocalReferenceSeederTest`, `CurriculumAccessTest`, `CurriculumChairScopeTest`,
    `RequestedProgramOwnershipTest`

## Key Concepts

- Each college lists its links in `program_departments`: `program_key`, `department_key`, `role` (`primary` or `supporting`).
- As confirmed on Oct 28, 2026 (from the user's reference file, which is not installed or run): 44 links (33 primary, 11 supporting) over 33 base programs and 37 departments in nine colleges. The inventory has 40 department entries; 37 have links.
- Major entries and the optional no-major entry **inherit** their base program's links. This does not merge their curricula.
- Department keys are local manifest keys, **not CAIS IDs**. There is no CAIS department table or pivot table; publishing these links to CAIS needs the host's department/course IDs first.

## Conditions (If / Then)

### Inventory rules

- If a link is outside its college, repeats a pair, has an unknown role, or a base program has zero or several primary departments:
  - Then the inventory fails validation.
- If a program or department was renamed for display (Social Sciences → Social Science; Textile and Fashion Technology → Fashion and Textile Technology):
  - Then only the display name changed. Original keys and names stay, so saved records are not re-keyed. Program requests reject both spellings as duplicates, and PDF filename checks accept either.
- Department decisions (Oct 28, 2026): Global Studies and Sports and Physical Education were added. The Institute for Sports and Leisure Studies stays separate (equivalence not confirmed). CLSU Laboratory for Teaching and Learning and CTMRD stay without links. Engineering Science was removed at the user's request; a stored selection of it grants no programs and must be replaced by an admin.

### Catalog display

- If a curriculum is opened:
  - Then the overview shows its primary and supporting departments.
- If the **Curricula** list is filtered by department:
  - Then it uses these program links, including supporting departments ("Program department").
- If the **Subjects** list is filtered by department:
  - Then it uses each subject's own department ownership ("Subject department"). Program links never assign subject ownership.

### Department Chair access (confirmed Oct 28, 2026)

- If an admin assigns a chair to a college and department:
  - Then the chair can work on that department's **primary and supporting** programs and their majors.
  - Then Laravel validates the college/department and derives the programs on the server; a posted program list cannot widen access.
  - Then `users.curriculum_department_key` is saved together with the role in one transaction. It is not mass assignable; changing the role clears it.
- If a program is added to the department later:
  - Then the chair gets it everywhere at once — catalog, Approval Status, program requests — because `AccessScope` reads the department's programs live (cleanup Step 4, Nov 16, 2026). The `curriculum_program_assignments` rows are only a display snapshot for department chairs.
- If a department chair (department set, no view-approved or view-all) opens the Curriculum explorer (Nov 24, 2026):
  - Then the **Browse by college** sidebar list and the **College** and department filters are hidden on every tab;
    they filter by **Program** only, which lists just their programs. Rule: `AccessScope::seesOwnDepartmentOnly()`.
  - Then `college` and `department` values in the URL are ignored, so an old link cannot apply a hidden filter.
  - The all-departments roles (Super Admin, OAD Admin, OLOI Approver, OLOI Viewer), chairs with view-approved, and
    chairs without a department keep both filters.
- If any user opens a workspace page (Nov 24, 2026):
  - Then the top bar shows, under their name, the department they work as: `<department> · <college>` for a chair
    with a department, `<role> · All departments` for Super Admin, OAD Admin, OLOI Approver and OLOI Viewer (since
    Nov 25, 2026; before: `Admin · …` / `OLOI · …`), or `Department Chair · Assigned programs`
    for a chair with no department (or one no longer in the program list). Text: `AccessScope::scopeLabel()`;
    names: `ProgramManifest::department()`, read from the program list file only.
- If a chair has no department (an explicit program list):
  - Then their `curriculum_program_assignments` rows are their programs.
- If a department has no links:
  - Then it can be selected but grants no programs.
- If an existing account had program access before departments existed:
  - Then it keeps that access until the Super Admin selects a department and saves. No department is guessed.
### Requested programs (decided by the project lead, Nov 23, 2026)

- If a department chair requests a new program:
  - Then the request records the chair's department (`curriculum_program_requests.department_key`) as the **owning department**.
  - Then, once OLOI approves it, every chair of that department gets the program and its majors (role `primary`), including
    chairs assigned to the department later. Chairs of other departments do not.
  - Then the catalog shows that department in the curriculum overview and the department filter.
- If a chair without a department (an explicit program list) requests a program:
  - Then no department owns it until the Super Admin sets one.
- If the author changes the request's college while editing:
  - Then the owning department is cleared (a department in another college cannot own it).
- If the Super Admin opens **Program requests** (sidebar link) and then a request:
  - Then an **Owning department** form lists only that college's departments. The Super Admin can change it at any
    status (`can:curricula.manage-access`); everyone else sees the name, or "No department yet". Changes are not
    written to the request's review history.
  - Then a department from another college, or an empty choice, is refused (422); anyone else is refused (403).
- If the owning department is empty or no longer in the inventory:
  - Then no department chair gets the program, and the approved page says Admin must set the owning department (the
    screen text still says "Admin"; it is the Super Admin's job).
- If a chair has an explicit program list (no department):
  - Then they keep the earlier rule: every approved requested program in their colleges.

## Sequences (Typical Flow)

1. The Super Admin opens Manage access, picks a user, role Department Chair, college, then department, and saves.
2. The chair signs in and sees only the department's programs in the entry dropdowns, the catalog and Approval Status.
   Import and manual entry start at Program: the department's college is filled in, with no College choice (Dec 2, 2026).
3. When the inventory gains a program for that department, the chair sees it without being reassigned.

## Deployment note

On another installation, run the users migration and `2026_11_23_000001_add_department_to_program_requests.php` against its
curriculum authentication connection before deploying this code (the second one also fills existing requests from their
author's department). No CAIS academic tables are changed.
