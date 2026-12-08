# Remove program requests and "Students without a major" (Dec 8, 2026)

Status: waiting for the developer's OK. Nothing is changed yet.

## Why

- **CAIS sets each student's curriculum itself**, from the year in the student's ID number (developer, Dec 8):
  an ID of 24-xxxx means the student started in 2024, so they get the newest curriculum of their program (and
  major) whose effective year is not later than 2024. A student without a major has `major_id = null` in CAIS
  (the CAIS developer). The module therefore no longer decides which curriculum a student gets.
- **Program requests are not needed for now** (developer, Dec 8). From now on a developer adds a new program to
  `database/imports/clsu-programs.json`; Chairs cannot request one.

## Goals

1. Program requests are gone: the "Program requests" menu item and pages, the "+ New program" form, OLOI's
   submit/approve/return of a request, the Super Admin's department picker, and the way an approved request joined
   the program list, the access rules and the CAIS mapping.
2. "Students without a major" is gone: the menu item, the page, the saved choices, and the module's "which
   curriculum a student gets" rule (`EffectiveCurricula::forStudent()`) with its write-up for CAIS.
3. Their three database tables are deleted by new migrations (option A, below).

## Non-goals (these stay)

- How curricula are made, approved, shown and downloaded.
- `curriculum_versions.major_id`, `status = 1` (usable after OLOI and CHED approval) and the effective year: CAIS
  needs a curriculum's program, major, year and status to apply its rule.
- `EffectiveCurricula::newestUsable()` and `key()`: the catalog uses them to mark a CAIS curriculum as current
  (`CaisCatalogReader`).
- The permissions `curricula.create`, `curricula.return` and `curricula.manage-access`: curricula still use them.
- The old migrations that created the tables, and the old design docs and plans in `docs/superpowers/`: they are
  history.
- CAIS's ID-year rule itself: that is CAIS's code, not this module's.

## Anti-goals (a failure even if everything else works)

- A Chair loses access to a program they can work on today. Only the requested-program branches go; the rules for
  programs in `clsu-programs.json` stay as they are. The existing access tests prove it
  (`CurriculumAccessTest`, `CurriculumChairScopeTest`, `CurriculumPolicyTest`).
- Data deleted without a backup or without the developer's OK.

## Approaches

**What happens to the stored data**
- **A. Delete the tables with new migrations. Picked (developer, Dec 8).** The database holds only tables the module
  uses. It loses one request, "Bachelor of Science in Data science" (Engineering, Nov 23), which the developer
  confirmed was a test.
- B. Keep the tables and stop using them. Rejected: the leftover tables suggest the feature still exists, and the
  test server would still create an empty `curriculum_undecided_majors` table for nothing.

**How much of the Dec 6 rule goes**
- **Remove the whole rule (picked).** CAIS picks by the student's ID year. The Dec 6 rule picked "the newest approved
  curriculum" and ignored the student's year, so keeping it would give CAIS a rule that disagrees with the real one.
- Keeping the rule without the "students without a major" step was rejected for the same reason.

## What changes

### Program requests: delete
- Routes `curricula.programs`, `curricula.programs.show`, `.review`, `.department`, `.create`, `.store`, `.update`.
- `Http/Controllers/Curriculum/Shared/ProgramController.php`, `Http/Requests/Curriculum/ProgramRequest.php`,
  `Data/Curriculum/ProgramSubmission.php`, `Factories/Curriculum/ProgramPageFactory.php`,
  `Services/Curriculum/Reference/ProgramRequestService.php`, `Models/Curriculum/RequestedProgram.php`,
  `Models/Curriculum/ProgramMajor.php`.
- Views `resources/views/curriculum/shared/programs/` (index, show and the three partials).
- JavaScript `public/js/programs/` (`program-page.js`, `program-majors.js`), the `programs` branch in
  `public/js/app.js`, and the program-request messages in `public/js/approval/approval-actions.js`.
- CSS `.program-request-metadata` in `resources/css/app.css`.
- Tests: delete `CurriculumProgramRequestTest`, `RequestedProgramOwnershipTest` and `tests/js/programs.test.js`.
  Remove `CurriculumChairScopeTest::test_department_chair_sees_their_own_program_request_and_its_curricula`,
  `CurriculumPublicationTest::test_approved_program_accepts_a_no_major_no_electives_curriculum_and_requires_separate_review`,
  and the program-request cases in `tests/js/approval-actions.test.js`.

### Program requests: simplify the code that used them
- `ProgramManifest`: `reference()` stops adding requested programs; delete `requestedProgramEntries()`.
- `AccessScope`: remove the requested-program branches (`program-` keys, `program_request_id`,
  `requestedEntries()`, `requestedEntriesFor()`, the `ProgramRequestService` lookup and the `$requested`
  parameters). The class comment then names only `ProgramManifest` as looked up with `app()`.
- `ProgramMappings::program()`: remove the requested-program branch.
- `LocalReferenceSeeder`: remove the filter that skipped requested programs.
- Menu: remove "Program requests" from `components/curriculum/workspace.blade.php`. In `index.blade.php`, remove
  the programs screen; the fallback page label becomes the catalog's.

### Students without a major: delete
- Routes `curricula.undecided-majors` and `curricula.undecided-majors.update`.
- `SuperAdmin/UndecidedMajorController.php`, `Requests/Curriculum/UndecidedMajorRequest.php`,
  `Models/Cais/UndecidedMajor.php`, `Services/Curriculum/Catalog/UndecidedMajors.php`, the view
  `curriculum/super-admin/undecided-majors/`, the menu item, `PageFactory::undecidedMajors()` and its constructor
  parameter, and its two lines in `index.blade.php`.
- `EffectiveCurricula::forStudent()`. The class comment is rewritten: it marks the newest usable curriculum per
  program and major for the catalog; CAIS picks each student's curriculum by ID year.
- `Roles` Super Admin description: drop "the major that students without a major follow".
- Tests: delete `UndecidedMajorsTest`. In `EffectiveCurriculaTest`, keep the migration and `newestUsable()` tests,
  rewrite "the newest usable version of a major wins" on `newestUsable()` (the catalog still relies on that), and
  delete the other five `forStudent()` tests.

### Database (option A)
- New `database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php` (accounts connection,
  `curriculum_access`): drops `curriculum_program_majors`, then `curriculum_program_requests`. `down()` recreates
  both, empty, with every column they had (including `checklist_structure` and `department_key`).
- New `database/migrations/cais/2026_12_08_000001_drop_curriculum_undecided_majors.php`: drops
  `curriculum_undecided_majors`; `down()` recreates it empty.
- The test setup (`tests/TestCase.php`, `CurriculumAccessTest`) stops running the program-request migrations.
- Running them on the developer's databases happens **only after the developer's OK**:
  1. Back up to `storage/app/backups/2026-12-08-before-removal/` (a copy of `curriculum-access.sqlite` and a dump of
     `curriculum_undecided_majors`).
  2. Preview with `--pretend`.
  3. Run them:
     - `artisan migrate --database=curriculum_access --path=database/migrations/2026_12_08_000001_drop_curriculum_program_requests.php`;
     - `artisan migrate --database=cais_migrations --path=database/migrations/cais`.
- The cloud test server runs them later, with the other migrations it is still missing.

### Docs
- `MD/19_Department_Program_Relationships.md` ("Requested programs"), `MD/26_Admin_Curriculum_Management.md`
  ("Students without a major"), `MD/31_Roles_and_Permissions.md`, `MD/Codebase_Explained.md`,
  `docs/curriculum-module.md`, `AGENTS.md`, `DESIGN.md`: remove or mark as removed (Dec 8, 2026).
- `docs/curriculum-erd.md`: "Picking a student's curriculum" becomes a short section: CAIS picks by the student's ID
  year; the module supplies each curriculum's program, major, effective year and status. A curriculum whose
  effective year is blank ("Not confirmed") cannot be matched by that rule.
- `MD/guidelines/02-coding-standards.md`: the naming example `RequestedProgram` becomes a model that still exists.
- `MD/27_Cleanup_Plan.md`: a dated section for this removal. The "Later" item "Assign a student's curriculum from
  their ID number" **stays**, marked: "Not decided (Dec 8, 2026): whether this module or CAIS does this; the
  developer will confirm."

## How we know it worked

- The full PHP suite and the JavaScript tests pass.
- `route:list` before and after: only the 9 removed routes differ.
- No `RequestedProgram`, `ProgramRequest`, `ProgramMajor`, `ProgramSubmission`, `UndecidedMajor`, `forStudent` or
  `program_request` is left in `app/`, `routes/`, `resources/`, `public/js/` or `tests/` (the old migrations keep
  theirs).
- `npm run build` (CSS changed). In a browser, as Super Admin and as a Chair, the menu shows neither item and every
  other page opens.

## Left to the builder

- Whether to add a small test that each drop migration removes its tables and that `down()` brings them back (my
  suggestion: yes).
