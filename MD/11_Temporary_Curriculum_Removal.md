# Temporary Curriculum Removal

October 16 user confirmation: removal works. The earlier reported live-site failure is closed based on that confirmation; this does not claim broader manual-entry/PDF browser verification.

## Behavior

Saved PDF/manual curriculum cards and their detail view have **Remove curriculum** for users allowed by the existing `import-curricula` Gate. Clicking it expands a native HTML confirmation naming the selected curriculum. **Confirm removal** submits a standard Laravel form with CSRF protection and DELETE method override. Close the section to cancel. JavaScript is not required. Failures return to the catalog with a safe message; success redirects with HTTP 303 and a removal notice.

Removal marks the private JSON record with `removed_at`. The catalog skips that record and all its subjects, so it disappears from browsing, filtering, history, counts and comparison. This is reversible storage removal, not permanent file deletion. There is no restore UI in this temporary feature.

Original source PDFs, extracted data and subject rows remain private. CAIS tables, scheduling references and reference fixtures are untouched. Existing duplicate-PDF checks still apply to retained records; removing a curriculum does not enable importing the same PDF/program again. Retrying an already-saved form does not reactivate a removed curriculum.

## Files Used (Source of Truth)

- `config/curriculum.php`: `temporary_removal_enabled`, controlled by `CURRICULUM_TEMPORARY_REMOVAL_ENABLED` (default true).
- `routes/web.php`: DELETE `/curricula/{curriculum}`, inside the existing Gate group and save rate limiter.
- `app/Http/Controllers/Curriculum/CurriculumController.php`: `destroy()` returns the shared API Resource and a catalog redirect.
- `app/Services/Curriculum/Revision/CurriculumRemovalService.php`: validates the identifier, acquires the same lock as saving, and atomically writes the removal timestamp.
- `app/Services/Curriculum/Import/CurriculumImportStore.php`: excludes removed records during catalog loading.
- `resources/views/curriculum/partials/remove-button.blade.php`: native confirmation and POST form with DELETE override.
- `public/js/removal.js`: compatibility export only for an older cached explorer import. Current explorer code does not import it.

## Conditions and sequence

1. User opens the confirmation for a saved curriculum.
2. Confirm submits POST with `_method=DELETE`, `_token` and session credentials to a same-origin relative URL.
3. Laravel checks the import Gate, rate limit and feature switch. Only `manual-`/`import-` followed by 64 lowercase hexadecimal characters is accepted; paths are constructed internally.
4. The service locks the record, checks its identity and writes `removed_at` atomically. Repeated removal succeeds without rewriting the original timestamp.
5. Browser opens the catalog and displays the removal notice.

Set `CURRICULUM_TEMPORARY_REMOVAL_ENABLED=false` to disable both buttons and server-side removal. Apply the usual configuration deployment procedure if configuration is cached. This switch does not restore previously removed curricula.

To restore a record administratively, first back up its JSON and coordinate with active writers, then remove its `removed_at` property. Do not change IDs, source paths or subject values. No automatic restore or permanent purge is provided.

## Verification

Targeted removal, manual-entry and PDF-import tests: 16 passed, 1 optional Psychology PDF test skipped (853 assertions). Checks cover permission denial, disabled feature, CSRF, invalid/missing IDs, repeat removal, exclusion from the catalog and preservation of source files. Manual browser visual verification has not been performed.

The original JavaScript dialog was replaced after the user reported removal did not work. The exact browser failure could not be reproduced because no browser session was available. The local server served the original files with HTTP 200, which does not prove browser execution. The new native-form regression and removal tests passed: 4 tests, 33 assertions, including escaped labels, CSRF field, relative action URL, DELETE override, HTTP 303 redirect and catalog exclusion. The previous dialog test was retired with that implementation.

The revised CSS production build passed. Live HTTP reads continued to show the older dialog even after `view:clear`; Herd's site link and the host view file both pointed to the updated workspace. A final uncached fetch did not complete, so live browser behavior remains unverified. No actual saved user curriculum was removed during diagnosis.
# Version-series removal update

Follow-up correction: removal now offers **Remove selected versions** with version checkboxes, or an explicit **Remove all versions** button. The default service behavior removes only the selected version. The all-versions-only behavior described below is superseded. Membership is checked on the server before any changes, and the program lock still serializes removal with revision saves. Previously archived Literature versions were not restored by this change.

October 20: in database catalog mode, **Remove curriculum** withdraws all publications in the selected curriculum's series and makes their versions inactive. The confirmation now states this explicitly. This fixes removing V2 while V1 continued blocking PDF reimport. Independent curricula remain untouched; archived records, PDFs and subjects are retained. Removal serializes with revision saves using the program lock.

