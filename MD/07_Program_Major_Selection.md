# Program and Major Selection

Frontend update (October 12): Laravel 10 + Blade + Tailwind + native JavaScript; Livewire is removed. See `MD/08_Native_JavaScript_Refactor.md` for current endpoints, requests, validation, and verification. Older verification counts below describe earlier checkpoints.

Choose a base program and its listed major or track when adding a curriculum manually or importing a PDF.

## Why separate selectors

On October 12, 2026, the user confirmed separate Program and Major/Track dropdowns. The 43 supplied program entries include 18 specialized entries across six base programs. Curriculum entry groups these into 31 program choices. This is local reference grouping for entry; it does not assign official CAIS program/major IDs, create database records, or change the effective-curriculum schema.

The original inventory keys, full names, department lists, and null legacy IDs remain intact. Optional `base_program_name` and `specialization_name` fields explicitly describe the supplied specializations; grouping does not depend on guessing from punctuation at runtime.

## Files Used (Source of Truth)

- Reference and validation
  - `database/imports/clsu-programs.json`.
  - `app/Services/Curriculum/Reference/ProgramManifest.php`: entry options, membership validation, and resolution to the original inventory entry.
- Entry state and views
  - `app/Http/Controllers/Curriculum/CurriculumController.php`, `app/Http/Requests/Curriculum/CurriculumEntryRequest.php`, and `public/js/entry.js`.
  - `resources/views/curriculum/partials/program-major-fields.blade.php`.
  - `resources/views/curriculum/manual-entry.blade.php` and `resources/views/curriculum/import.blade.php`.
  - `resources/views/components/searchable-select.blade.php`.
- Persistence and viewing
  - `app/Services/Curriculum/Import/CurriculumImportStore.php`.
  - `resources/views/curriculum/curricula.blade.php`.
- Verification
  - `tests/Feature/CurriculumMajorSelectionTest.php`.
  - `tests/Feature/CurriculumManualEntryTest.php` and `CurriculumImportTest.php`.

## Conditions (If / Then)

- If a program has listed specializations:
  - Then show its majors/tracks in a second searchable dropdown and require a selection before saving or extracting.
  - Then offer only its own listed choices. Reject missing, unknown, wrong-type, and other-program major values on the server.
- If no specialization is listed for a program:
  - Then allow saving without a major and show that no majors/tracks are listed in the supplied inventory. This does not assert that the institution has no other majors.
  - Then reject a submitted major from another program. Do not invent new choices from department names.
- If a base program is represented only by specialized entries:
  - Then require one of those entries. Do not invent an additional whole-program curriculum entry.
- If changing the selected program:
  - Then clear the previous major and rebuild its choices.
  - Then preserve manual checklist rows and clear review confirmation. PDF previews are invalidated and require extraction again.
- If changing a major:
  - Then preserve manual rows and clear review confirmation, or invalidate the PDF preview as applicable.
- If saving a valid selection:
  - Then resolve it to the original 43-entry manifest key before invoking the store. Existing program validation and PDF duplicate detection continue to use that key.
  - Then store the local `base_program_id`, `base_program_name`, `major_key`, and `major_name` alongside the unchanged `program_id`. These string keys are not `tbl_course.course_id` or `tbl_major.major_id`.
  - Then start an independent V1 curriculum under the existing entry workflow. Selecting a major does not approve, activate, or publish it to CAIS.
- If reading an older saved record without these fields:
  - Then derive display grouping from its unchanged manifest key without rewriting the file.
  - Then display the base program and major separately on curriculum cards/details. Catalog filtering, history, and comparison still use the original full program entries, preserving their existing identities.

## Sequences (Typical Flow)

1. Open **Manual Entry** or **Import curriculum**.
2. Select **Bachelor of Science in Biology** in Program.
3. Select **Botany** in Major/Track. Other Biology choices are Biotechnology, Zoology, and Microbiology.
4. Complete the manual checklist or extract/review its PDF, then save as V1.
5. View the saved curriculum with its base program and major shown separately.

## Verification

October 12: the complete PHP suite passed **65 tests / 1,447 assertions**, with one optional Psychology PDF test skipped. The asset build passed. Dedicated tests cover all 43 selection round trips, 31 base-program options, manual/PDF persistence, invalid membership, resetting selections, and compatibility with older records.

See `MD/06_Manual_Curriculum_Entry.md`, `MD/02_Curriculum_PDF_Import.md`, and `MD/03_CAIS_Database_Map.md` for persistence, access, and the remaining authoritative database mapping.
# Inventory addition (October 20)

Added the user-supplied CHSI Bachelor of Science in Textile and Fashion Technology with separate Fashion Designing and Fashion Merchandising majors. The user also confirmed Bachelor of Science in Agribusiness under Agriculture, with no major. The original inventory keys remain unchanged; the two supplied textile keys are preserved. Inventory now contains 46 entries grouped into 33 base programs. Local reference mappings were refreshed using the existing idempotent seeder. Department ownership and authoritative host CAIS IDs are not inferred. Five selection/seeder tests passed (129 assertions).

