# Eloquent Curriculum Publication — Code Walkthrough

**Current update:** local browser saves now require database publication; viewing/removal use MySQL. Three withdrawn curricula were migrated (151 subjects). See [Database Catalog Cutover](15_Database_Catalog_Cutover.md). Earlier disabled/pending statements below describe the initial phase.

Local reference bootstrap follow-up: the user authorized creating local college/program/major records. The repeatable seeder and its pending required type/status policy are documented in [Local Reference Seeding](14_Local_Reference_Seeding.md). Generated mappings are local-only and are not automatically enabled for publication.

Visual reference: [zoomable crow’s-foot ERD](../docs/diagrams/curriculum-module-erd.html) and [SVG](../docs/diagrams/curriculum-module-erd.svg). Panel 04 shows the pending publication table, its unique curriculum link, program FK and application-validated major reference. `subject_ids` is JSON, not a relational FK. Regenerate with `node scripts/docs/render-curriculum-erd.mjs`.

October 19, 2026. Read this guide from top to bottom to understand the database work.

## What is working now?

We now have Eloquent models and an explicit database-publication command. It can take a saved, reviewed curriculum and create new rows in `tbl_curriculum`, `curriculum_versions`, and `tbl_subjects`. It also retains the complete original record in a connecting publication table.

**The browser Save button still saves the existing private JSON record.** Database publication is a separate, disabled-by-default operation. The live catalog still reads those private records. This implementation prepares publication without pretending that the real CAIS mappings or scheduling behavior are already confirmed.

No live migration or publication was performed in this session. The configured CAIS connection was unavailable during read-only mapping inspection; all 43 program entries remain pending mapping. Tests use an isolated in-memory database, not your admissions database.

## Files Used (Source of Truth)

| File | Responsibility |
| --- | --- |
| `app/Models/Cais/CaisModel.php` | Selects the configured CAIS database connection for all module models. |
| `app/Models/Cais/Program.php` | Represents `tbl_course`; primary key is `course_id`. |
| `app/Models/Cais/Major.php` | Represents `tbl_major`; primary key is `major_id`. |
| `app/Models/Cais/Curriculum.php` | Represents `tbl_curriculum`; exposes subjects and versions. |
| `app/Models/Cais/Subject.php` | Represents `tbl_subjects`; belongs to a curriculum. |
| `app/Models/Cais/CurriculumVersion.php` | Represents version/effectivity/status records. |
| `app/Models/Cais/CurriculumPublication.php` | Records which saved file produced which database curriculum and subjects. |
| `app/Data/Curriculum/PublicationPlan.php` | Carries the checked source record, content hash, program ID and major ID. |
| `app/Services/Curriculum/Publication/CurriculumPublisher.php` | Validates and publishes a saved curriculum inside a transaction. |
| `app/Console/Commands/PublishCurriculum.php` | Provides the Artisan command; reports validation failures. |
| `config/curriculum_publication.php` | Controls publication and explicit manifest-to-CAIS mappings. |
| `database/migrations/cais/2026_10_19_000001_add_curriculum_publications.php` | Creates publication storage and permits independent V1 uploads for the same year/program. |
| `app/Services/Curriculum/Catalog/CaisCatalogReader.php` | Now uses Eloquent for programs, curricula, versions and subjects; remains a prepared reader, not the live catalog. |
| `tests/Feature/CurriculumPublicationTest.php` | Exercises publication, preservation, retries, rejected mappings and transaction rollback. |

## 1. What does a model do?

A model tells Laravel which table represents an object and how its relationships work.

For example, `Program` explicitly declares `tbl_course` and `course_id`. Otherwise Laravel would guess a table named `programs` and a primary key named `id`, which would be wrong for CAIS.

```php
Program::query()->whereKey($courseId)->first();
```

This uses Eloquent to find an existing program. It does not create or rename CAIS programs.

`Program::majors()` connects `tbl_course.course_id` to `tbl_major.course_id`. `Curriculum::subjects()` connects `tbl_curriculum.id` to `tbl_subjects.curriculum_id`. Models declare explicit `$fillable` lists so only intended attributes can be passed to `create()`.

No schedule relationship was invented. The two possible schedule links still need host-code verification.

## 2. Why is there a publication record?

Your existing saved file has a stable ID such as `manual-<hash>` or `import-<hash>`. A CAIS curriculum has a numeric ID. `curriculum_publications` connects the two.

It stores:

- A unique saved-record ID and its SHA-256 hash.
- The new curriculum ID and confirmed course/major IDs.
- The complete source record, including lecture/lab cells, electives, prerequisites, source pages and extraction information.
- The created subject IDs, in the same order as the source rows.

This keeps fields that the legacy subject table cannot represent separately. The source snapshot is JSON **inside the database**, alongside actual relational curriculum/version/subject rows. PDFs remain in private storage; the database snapshot records their path and checksum.

Major association is recorded here for traceability. It does not finish major-aware schedule selection or active-version selection. Publishing a row does not activate it.

## 3. How does data move?

```mermaid
flowchart TD
    A[Existing reviewed JSON record] --> B[Artisan publication command]
    B --> C[Publisher validates source and explicit mapping]
    C --> D[PublicationPlan DTO]
    D --> E{Write requested and enabled?}
    E -->|No write requested| F[Display plan only]
    E -->|Enabled write| G[Database transaction and program lock]
    G --> H[Check existing publication]
    H -->|Same record already saved| I[Return existing curriculum ID]
    H -->|New record| J[Create curriculum and inactive V1]
    J --> K[Create new subject rows]
    K --> L[Save source snapshot and subject ID mapping]
    L --> M[Commit transaction]
```

The command handles terminal input/output. The service handles rules. Eloquent models handle database rows. The DTO carries checked information between the planning and writing steps.

## 4. What prevents duplicate or partial saves?

- Publication locks the mapped program row during the transaction.
- `record_id` is unique in the publication table.
- Publishing the same unchanged record returns the existing curriculum ID.
- A changed source or changed mapping is rejected after publication; it cannot silently replace history.
- If a subject insert fails, the transaction rolls back the new curriculum, version and publication rows.
- Existing subjects are never updated or reassigned. New subjects get new IDs.
- Schedule rows are never created, updated or deleted by this service.
- Original JSON and PDFs remain on disk.

The new migration removes the old unique `(course_id, effective_year, version_number)` rule because every independent upload starts at V1. Existing curriculum/program uniqueness remains. Official V2+ series editing is still future work.

## 5. How do mappings work?

`config/curriculum_publication.php` has an initially empty `programs` array. Each entry must use an exact original manifest program/specialization key and confirmed database IDs:

```text
original_manifest_entry_key => course_id + major_id (or null)
```

For a specialization, `major_id` is required and must belong to that `course_id`. For an entry with no specialization, the mapping must explicitly contain `major_id => null`. Names alone never assign numeric IDs. The service verifies database existence and membership but cannot prove that an operator selected the academically correct matching name; review remains necessary.

## 6. Conditions checked before publication

| If | Then |
| --- | --- |
| Publication is disabled | A write fails without creating records. Planning remains available. |
| Mapping is absent, invalid or references another program's major | Reject it. |
| Saved record is removed | Reject it. |
| Source PDF is missing or has a different checksum | Reject it. |
| Effective year is missing or longer than 32 characters | Keep the private record; publication is blocked by the existing version-table requirements. No year is invented. |
| Subject units are fractional | Block publication because the legacy units column is integer. Never truncate. |
| Prerequisite text exceeds 255 characters | Block publication instead of truncating the legacy field. |
| Existing publication differs from the current file/mapping | Reject replacement. Create a separate curriculum instead. |

All new versions have `status = 0`; approval date remains null. Lecture/lab units are not assigned to `class_type` or `lab_type`, whose host semantics are unconfirmed. Department and scheduling fields are not guessed.

## 7. Commands for the integration stage

These are instructions for a reviewed target database; they have **not** been run against live CAIS here.

1. Verify the connection in `config/curriculum.php`, populate confirmed mappings and review a backup of the target schema.
2. Apply the pending CAIS migration chain to that connection (existing project convention):

```powershell
php artisan migrate --database=cais --path=database/migrations/cais
```

3. Validate a saved record without writing:

```powershell
php artisan curriculum:publish RECORD_ID
```

4. Once the target/mappings and host compatibility are reviewed, set `CURRICULUM_PUBLICATION_ENABLED=true`, refresh cached configuration if used, and explicitly publish:

```powershell
php artisan curriculum:publish RECORD_ID --write
```

Replace `RECORD_ID` with the saved filename minus `.json`. The command is an operator tool, not an HTTP endpoint; access requires trusted shell access. Browser entry routes retain their existing Gate.

Migration rollback deliberately refuses to drop populated publication records or restore an incompatible uniqueness rule. MySQL DDL is not transactional; do not treat this migration as a substitute for a database backup.

## 8. What still needs integration?

- Actual program/major mappings and a reachable CAIS database.
- Host schedule-creation behavior and any visibility rules for newly inserted inactive subjects.
- A reviewed policy for optional effective years, fractional units and long prerequisites in CAIS.
- Major-aware activation and official revision/series behavior.
- Browser saving and catalog cutover to database persistence, including database removal semantics. The temporary file-removal action currently affects the file catalog only; it does not withdraw a published database record.
- MySQL-specific migration/concurrency verification and browser checks. SQLite regression tests cannot establish host compatibility.

## Recommended reading order

Verification on October 19: `php artisan test` passed **78 tests / 2,028 assertions**, with one optional Psychology PDF test skipped. Seven publication tests cover retries, independent V1 uploads, rollback, old schedule preservation, source retention, missing mappings, wrong-major membership, fractional units, removed records and disabled writes. Changed PHP files passed the configured PSR-12 formatter. No frontend code changed.

1. `app/Models/Cais/Curriculum.php` — see a table and its relationships.
2. `app/Models/Cais/Subject.php` — see allowed database attributes.
3. `app/Data/Curriculum/PublicationPlan.php` — see the information passed around.
4. `CurriculumPublisher::plan()` — understand validation.
5. `CurriculumPublisher::publish()` — follow the transaction and inserts.
6. `PublishCurriculum::handle()` — see how the command calls the service.
7. `CurriculumPublicationTest.php` — see the expected behavior through examples.
# Revision update (October 20)

Saved curricula now offer **Edit as a new version**. Each changed, reviewed save creates a new curriculum/version/publication and new subjects; earlier rows remain intact. `curriculum_versions.version_number` stores V2, V3, etc. Publication snapshots retain `series_id` and `revision_of`. See `MD/16_Curriculum_Revisions.md` for the workflow and retry rules. Earlier V1-only descriptions below are historical.

