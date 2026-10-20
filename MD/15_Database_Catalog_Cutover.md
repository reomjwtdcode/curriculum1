# Database Catalog Cutover

October 20: explicit editing now creates V2+ publications with fresh subject IDs and retained history. See `MD/16_Curriculum_Revisions.md`. Activation remains future work; the older TODO for revision editing below is superseded.

Reimport behavior: the same PDF/program may be imported again after withdrawal as a distinct V1. Duplicate detection consults the publication's `removed_at`, not just the retained JSON file's existence. Active copies remain protected from duplicates; withdrawn source files and subject history remain intact.

## Files Used (Source of Truth)

- `CurriculumEntryService::publishSaved()`: browser save coordination.
- `CurriculumPublisher`: source verification, mapping, idempotent transaction and new subject IDs.
- `CurriculumImportStore::appendToCatalog()`: database snapshot catalog; no disk fallback when enabled.
- `CurriculumRemovalService`: transactional withdrawal without deleting subjects.
- `config/curriculum_publication.php`: switches for database catalog, publication and local mappings.
- `2026_10_20_000001_add_publication_withdrawal.php`: nullable effectivity and withdrawal timestamp.
- `tests/Feature/CurriculumPublicationTest.php`: HTTP save, file-independent catalog, withdrawal, rollback and source preservation.

## Current local state

### Herd transfer check (October 20)

The configured `admissions` connection at `127.0.0.1:3306` currently rejects authentication (MySQL 1045, root with no password). `CatalogRepository` reports an unavailable catalog with empty lists when loading fails; this does not establish that database records were deleted. Eight private JSON records remain on disk. Destination database counts cannot be verified until authentication succeeds.

Set the `CAIS_DB_HOST`, `CAIS_DB_PORT`, `CAIS_DB_DATABASE`, `CAIS_DB_USERNAME`, and `CAIS_DB_PASSWORD` environment values to the transferred database's actual connection settings. Keep passwords private. Clear Laravel's configuration cache after changes. The local mapping file is scoped to database name `admissions`; if renamed, verify mapped IDs against destination records before changing that scope. Do not reseed or republish merely because the connection failed.

The terminal's default PHP is now 8.3.35, but installed Composer dependencies require PHP >= 8.4. Use the installed Herd PHP 8.4 executable for Artisan and configure the site's PHP version accordingly; do not disable Composer's platform check.

Publication and withdrawal migrations are applied to admissions. Browser saving now retains source artifacts, then publishes through Eloquent before reporting success. Viewing/filtering/comparison load `curriculum_publications.source_record` snapshots from MySQL. The normalized curriculum/version/subject rows are also available to other modules. Local configuration enables database catalog and local mappings using the writable `cais_migrations` connection; `cais` itself remains read-only.

Three existing JSON curricula were migrated as **withdrawn and inactive**, with 151 subject rows. All three were already removed; they were not restored to the visible catalog. Repeating migration retained the same IDs. Original JSON/PDFs were not changed. Unknown effective years remain null.

## Conditions

- If publication fails after private source retention, return an error and retain files for retry; unpublished files do not silently appear in the database catalog.
- If an unchanged saved record is retried, reuse its publication. If withdrawn, reject a normal save retry rather than resurrect it.
- If removed through the browser, set publication `removed_at` and version `status = 0` in one transaction; preserve all subject/schedule IDs.
- If the database is unavailable, report catalog failure rather than silently reverting to files.
- If the publisher cannot represent fractional units or long prerequisites in legacy columns, reject instead of truncating.

## Consumer contract

Join subjects to curricula by `tbl_subjects.curriculum_id` and to the program version mapping. Module records are identified by `curriculum_publications.curriculum_id`. Exclude withdrawn publications. Official effective selection additionally requires `curriculum_versions.status = 1` and the highest eligible curriculum ID per program. New saves are inactive; consumers must not assume all inserted subjects are approved or schedulable.

Major association, source lecture/lab values, elective information and original extraction remain in the publication snapshot. Direct external subject edits do not update that reviewed snapshot; consumers should be read-only until a revision contract is agreed. Scheduling queries were not modified.

## Remaining TODO, in order

Verification: 83 PHP tests passed with 2,062 assertions; one optional Psychology PDF fixture skipped. PSR-12 checks passed. Local migration rerun reused IDs and retained 3 curricula/3 versions/151 subjects. No schedule records were created.

1. Manually verify browser PDF/manual entry, blank effective year, filters, comparison and withdrawal. HTTP tests are not visual browser verification.
2. Agree consumer queries: inactive versus active records, withdrawal exclusion, major membership and required fields. Inspect actual scheduling code before host deployment.
3. Ask the user again for real program type/status meanings; replace temporary `LOCAL_ONLY`/`0` values and review destination IDs before integration.
4. Normalize lecture/lab units, electives and structured prerequisites where consumers require relational access. Resolve fractional units/long prerequisite storage.
5. Implement V2+ revisions and authorized, major-aware activation without overwriting history.
6. Connect CAIS user permissions and role-specific Bootstrap/Tailwind screens.
7. Add recovery UI for correcting retained private records after failed publication. There is no cross-filesystem/database transaction; retries are idempotent.
8. Verify target MySQL migration/backup/restore and concurrency behavior; update visual ERDs for withdrawal and optional effective year.
