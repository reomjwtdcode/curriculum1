# Native JavaScript Frontend

## Decision and scope

On October 12, 2026, the user confirmed that Laravel 10 stays as the backend, while Blade and native JavaScript replace Livewire. Tailwind and the shared CLSU palette remain. There is no jQuery, Alpine, Axios, React, or Vue runtime. AJAX uses browser `fetch()` with `async`/`await` and promises. This decision supersedes older TALL examples in the supplied guidelines.

The module still has one catalog, the reviewed BSIT reference, labelled fictional comparison data, and private saved PDF/manual records. This refactor performs no CAIS publication or schema migration. Existing stored records and sources retain their formats and identifiers.

## Files Used (Source of Truth)

| Responsibility | Files |
| --- | --- |
| Routes, authorization and responses | `routes/web.php`, `app/Http/Controllers/CurriculumController.php`, `app/Providers/AppServiceProvider.php` |
| Metadata validation | `app/Http/Requests/CurriculumEntryRequest.php`, existing `ProgramManifest` and `CurriculumImportStore` rules |
| Catalog validation, URL state and view data | `app/Services/Curriculum/CatalogPage.php` |
| Source cell preservation at the HTTP boundary | `app/Http/Middleware/TrimStrings.php`, `ConvertEmptyStringsToNull.php` |
| JSON errors | `app/Exceptions/Handler.php` |
| Entry pages and escaped catalog markup | `resources/views/welcome.blade.php`, `resources/views/curriculum/` |
| Requests and error display | `resources/js/http.js` |
| Explorer interaction and state | `resources/js/explorer.js`, `catalog-state.js` |
| Local row editing and totals | `resources/js/entry.js`, `checklist.js`, `resources/views/curriculum/partials/row-template.blade.php` |
| Searchable dropdowns | `resources/js/searchable-select.js`, `resources/views/components/searchable-select.blade.php` |
| Verification | `tests/Feature/NativeCurriculumTest.php`, existing domain/service tests, `tests/js/curriculum.test.js` |

## HTTP contract

All routes use Laravel's web session and CSRF middleware. Fetch includes same-origin credentials and sends `Accept: application/json`; POST requests include the CSRF header. The PDF extraction request uses `FormData`; the browser supplies its multipart boundary. Save requests use JSON.

JSON responses use `{success, message, data, errors}`. Errors are keyed by field, including `rows.0.units`. Validation failures return 422; denied access 403; expired CSRF/session 419; rate limits 429; unexpected failures 500 with a safe message. The UI retains entered rows after failed saves, opens invalid rows, shows inline errors, and distinguishes network failures from empty catalog results.

| Method and route | Purpose |
| --- | --- |
| `GET /` | Complete HTML page, or escaped Blade catalog fragment plus canonical state for JSON requests |
| `GET /curricula/create` | Manual V1 entry with an encrypted, session-bound form identity |
| `GET /curricula/import` | PDF upload and review page |
| `GET /curricula/majors?program=…` | Validated program's listed majors/tracks |
| `POST /curricula/extract` | Private PDF preview; five requests per IP per minute |
| `POST /curricula/manual` | Reviewed manual V1 save |
| `POST /curricula/imports` | Reviewed PDF preview save |

Save routes share a separate 30-request-per-IP-per-minute limiter. Every entry endpoint checks `import-curricula`; the permission still permits only local/testing. Production needs the host CAIS authorization contract.

## Conditions (If / Then)

- If catalog filters change, clear dependent selections and reset pagination. Search text is debounced by 350 ms. Abort previous requests and reject stale responses before replacing escaped server-rendered markup.
- If a catalog request succeeds, synchronize controls to canonical server state and update the URL. Browser Back/Forward reloads that URL state; history requests focus the history panel.
- If a filter is malformed in a direct HTML URL, show an error and use its default. For AJAX return 422 and retain the displayed results. Pagination must be an integer from 1 to 1,000,000 and is clamped to the result range.
- If a program changes, reset Major/Track and load its allowed choices. Failed choice loading blocks extraction/saving until retry succeeds. Manual rows remain intact; PDF metadata changes invalidate its preview.
- If a row or metadata changes, clear review confirmation. Local totals include checklist courses and elective slots, exclude elective options, and flag missing/invalid units. The server independently validates every saved field.
- If a source cell contains blank, null, dash, leading/trailing spaces, spelling or case differences, preserve it. HTTP trimming/null conversion excludes `rows.*`; ordinary metadata still uses Laravel normalization.
- If manual saving is retried, decrypt and verify the form UUID/session binding and reuse the existing store's idempotent save. Tampered or other-session tokens are rejected. A newly opened form creates a separate V1 identity.
- If PDF saving is retried, use the server-held, session-bound preview and existing duplicate/idempotency rules. Source PDFs and raw extraction remain private; Smalot remains the parser.

## Sequences (Typical Flow)

1. Laravel renders the page and native JavaScript initializes its controls.
2. The explorer requests filtered Blade markup; entry pages edit rows locally without server requests for each cell.
3. A PDF is uploaded for extraction, or rows are entered manually; the user checks totals and confirms review.
4. Laravel validates metadata, program/major membership, source identity, permission, and rows before saving through the existing service.
5. A successful save opens the stored checklist in the same explorer.

## Verification and rollout

Run `php artisan test --compact`, `npm test`, and `npm run build`. HTTP tests replace the retired component tests; service tests still cover real BSIT PDF extraction, source preservation, comparison and CAIS mapping constraints. JavaScript tests cover filter transitions, URL encoding, fractional/elective totals, source cell distinctions, CSRF/FormData requests and failure handling.

October 12 verification: **55 PHP tests passed (1,438 assertions), seven JavaScript tests passed, and the Vite production build passed**. One optional Psychology PDF regression was skipped because `PSYCHOLOGY_REFERENCE_PDF` was not set. The real BSIT extraction regression passed. Tests use fake private storage; existing imported records were preserved.

After updating an installation, run `composer install`, `npm ci`, `php artisan view:clear`, and `npm run build`. Clearing compiled views removes generated references to the retired Livewire package. Do not clear private import storage or recreate the database.

No connected browser was available for visual/keyboard end-to-end verification in this session. Check searchable selectors, Back/Forward, row add/remove, review reset, PDF preview invalidation and failed-save retention in the host browser before release. The optional Psychology regression requires `PSYCHOLOGY_REFERENCE_PDF`. CAIS publication, authoritative IDs, authentication and scheduling compatibility remain separate integration work.
