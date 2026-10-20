# Curriculum Revisions

Edit a saved checklist and explicitly save the changes as the next version.

## Files Used (Source of Truth)

- `routes/web.php`: edit GET and revision POST inside the existing import permission group.
- `CurriculumController`, `CurriculumPageFactory`, `CurriculumRevisionRequest`: render the populated editor, validate metadata/review, and create the submission DTO.
- `CurriculumRevisionService`: session-bound retry identity, unchanged-content detection and immutable revision snapshot.
- `CurriculumPublisher`: locks the program, checks the parent/latest version, and creates new curriculum/version/subject/publication rows in a transaction.
- `public/js/entry.js`, `resources/views/curriculum/manual-entry.blade.php`: reuse the checklist editor with existing subjects, prerequisites, electives and metadata.
- `CurriculumImportStore`: reads actual version numbers and series identifiers for viewing, latest filtering and comparisons.
- `tests/Feature/CurriculumPublicationTest.php`: revision HTTP workflow and PDF source preservation.

## Sequence

Editor layout: revisions group subjects by year/semester, with elective options grouped separately. Compact summaries show code, title, units and an Edit action. Code/title search hides nonmatching rows without changing the saved checklist. Close all editors collapses fields; detailed entry instructions are under Help. Adding a row clears the search so the new subject is visible.

1. Open a saved curriculum and click **Edit curriculum** beside **Compare this curriculum** in the heading. The checklist display itself is read-only; the button opens the populated editor.
2. Edit its name, effective year or checklist rows. The program/major stays fixed for the series.
3. Review the totals and check the review confirmation.
4. Save: V1 becomes a separate V2 record; editing V2 produces V3.
5. Browse or compare previous versions. Original subject IDs and scheduling references remain unchanged.

## Conditions

- **Remove curriculum** offers checkboxes and **Remove selected versions**, plus a separate **Remove all versions** action. Only explicitly selected versions are withdrawn by default. Server validation rejects IDs outside the curriculum series. Source snapshots, PDFs and subject IDs remain archived. Independent curricula for the same program are unaffected.

- Only database-published, non-withdrawn curricula are editable. Publication/catalog configuration and existing permissions must be enabled.
- Each save requires explicit review. Typing does not autosave or create versions.
- No academic changes means no new version. Browser-generated row identities alone are not changes.
- Retrying the same successful form returns the same version. A stale form cannot branch from an earlier version once a newer version exists, including a withdrawn newer version.
- New versions start inactive (`status = 0`); saving does not change approval or deactivate the previous active version.
- New subjects receive new IDs. Existing curricula, versions, publications, subjects and schedules are never overwritten by editing.
- The existing source snapshot stores `series_id` (original V1 record ID) and `revision_of` (immediate parent record ID). No additional table or migration is required. Normalized `curriculum_versions.version_number` receives the real revision number. Consumers needing lineage must read publication snapshots; it is not a separate relational foreign key yet.
- PDF revisions retain the original PDF path/checksum/extraction and original row page references. Newly added rows have no source page and display **Added in revision**. The original PDF is evidence of V1, not a regenerated document for V2.
- Program/major changes require a new curriculum, avoiding accidental reassignment of historical records.
- A failed database save may leave a private candidate JSON file for retry. The database catalog does not display it until publication succeeds.

## Integration limits

Verification: 29 publication/native HTTP tests passed (387 assertions), and 13 JavaScript tests passed. These cover sequential versions, unchanged saves, retry identity, stale edits, retained source PDFs and subjects, and existing entry flows. Visual browser verification remains outstanding. No user curriculum was changed by these isolated tests.

Activation and major-aware host scheduling remain separate work. This feature does not resolve CAIS role mappings or schedule queries. Withdrawn latest versions are not resurrected or renumbered automatically.
