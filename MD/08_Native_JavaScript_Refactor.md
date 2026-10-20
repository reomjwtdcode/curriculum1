# Native JavaScript Frontend

October 16 cache correction: `CurriculumScripts` supplies a content-hashed URL for `app.js` and an import map for every `public/js/*.js` module. The map appears before module execution and resolves both lazy-loaded screens and their relative dependencies to versioned URLs, retaining Laravel's asset host/subdirectory. This prevents unchanged dependency URLs from reusing stale code after fixes (including the UUID fallback). JavaScript remains in public and Vite still builds CSS only. Reload the document after updates; already-running pages retain their loaded modules.

October 16: prerequisite row IDs now use `crypto.getRandomValues()` to generate UUID v4 values when `crypto.randomUUID()` is unavailable (including HTTP LAN access). Existing row IDs and prerequisite links are preserved. This fixes PDF preview/manual row initialization without weakening Laravel UUID validation. Regression coverage simulates the missing API and checks UUID format, uniqueness across 500 rows, and retained links.

October 15: `public/js/sidebar.js` adds the explorer's responsive college drawer. Below 64rem, Menu opens it with a backdrop, focus containment and body scroll lock. Escape, Close, backdrop click or college selection closes it and restores focus. Desktop resizing releases the lock; listeners resolve the current explorer root after AJAX replacement. The live catalog no longer loads built-in BSIT test curricula; comparisons no longer auto-select the fictional revision.

Verification for this update: all 12 JavaScript tests passed (including drawer open/close, focus, resize and replacement behavior); CSS production build and targeted PSR-12 checks passed. The PHP suite initially passed 62 tests with one optional PDF skip and exposed two tests that relied on automatic BSIT fixtures. After explicit fixture binding, all eight tests in the affected explorer/validation/live-catalog classes passed (128 assertions). Manual browser visual verification was not performed.

## Decision and scope

On October 12, 2026, the user confirmed that Laravel 10 stays as the backend, while Blade and native JavaScript replace Livewire. Tailwind and the shared CLSU palette remain. There is no jQuery, Alpine, Axios, React, or Vue runtime. AJAX uses browser `fetch()` with `async`/`await` and promises. This decision supersedes older TALL examples in the supplied guidelines.

The module still has one catalog, the reviewed BSIT reference, labelled fictional comparison data, and private saved PDF/manual records. This refactor performs no CAIS publication or schema migration. Existing stored records and sources retain their formats and identifiers.

## Files Used (Source of Truth)

| Responsibility | Files |
| --- | --- |
| Routes, authorization and responses | `routes/web.php`, `app/Http/Controllers/Curriculum/CurriculumController.php`, `app/Providers/AppServiceProvider.php` |
| Metadata validation | `app/Http/Requests/Curriculum/CurriculumEntryRequest.php`, existing `ProgramManifest` and `CurriculumImportStore` rules |
| Catalog validation, URL state and view data | `app/Services/Curriculum/Catalog/CatalogPage.php` |
| Page factories, DTOs and entry workflows | `app/Factories/Curriculum/CurriculumPageFactory.php`, `app/Data/Curriculum/`, `app/Services/Curriculum/Import/CurriculumEntryService.php` |
| Source cell preservation at the HTTP boundary | `app/Http/Middleware/TrimStrings.php`, `ConvertEmptyStringsToNull.php` |
| JSON responses and errors | `app/Http/Resources/Curriculum/CurriculumResponse.php`, `app/Exceptions/Handler.php`, `app/Exceptions/CurriculumOperationFailed.php` |
| Entry pages and escaped catalog markup | `resources/views/index.blade.php`, `resources/views/curriculum/` |
| Requests and error display | `public/js/http.js` |
| Page-specific lazy loading | `public/js/app.js` |
| Explorer interaction and state | `public/js/explorer.js`, `catalog-state.js` |
| Local row editing and totals | `public/js/entry.js`, `checklist.js`, `resources/views/curriculum/partials/row-template.blade.php` |
| Prerequisite selection and validation | `public/js/prerequisites.js`, `resources/views/curriculum/partials/prerequisite-fields.blade.php`, `app/Services/Curriculum/Validation/ChecklistPrerequisites.php` |
| Searchable dropdowns | `public/js/searchable-select.js`, `resources/views/components/searchable-select.blade.php` |
| Verification | `tests/Feature/NativeCurriculumTest.php`, existing domain/service tests, `tests/js/curriculum.test.js` |

## HTTP contract

### Public JavaScript modules

On October 14, the CAIS standard moved the startup file into `public/js/app.js` as well. Blade loads it using `<script type="module" src="{{ asset('js/app.js') }}"></script>`; `@vite` and `vite.config.js` now contain only the CSS entry. The body marks the current page as `explorer` or `entry`, and the loader imports only that page's module. This supersedes the earlier exception for a Vite JavaScript entry.

The layout still supplies `asset('js')` in the `curriculum-js-base` meta tag. The loader resolves that base against `window.location.href`, preserving Laravel's origin, configured subdirectories and absolute asset hosts. Module-loading failures show the existing actionable page message. Explicit `.js` imports remain required throughout public modules.

Deploy the entire `public/js/` directory alongside the built CSS. Public modules are not content-hashed by Vite; refresh or invalidate their browser/CDN caches when deploying edits. Run `npm run build` for Tailwind changes. JavaScript edits no longer require a Vite build.

Earlier startup regressions involved a nonexistent Vite entry filename and imports resolving to Vite's origin. Their protection remains in the HTTP script-URL test and the actual bootstrap test, now covering root/subdirectory/asset-host loading and only the selected page module. Current verification and backend changes are in `MD/10_CAIS_Standard_Refactor.md`.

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
- If no program is selected or the program has no listed major/track, disable the Major/Track trigger with a gray background/text and a disabled cursor. Keep its panel closed and display the specific placeholder (for example, “No majors or tracks listed”), even when the native list has no selected option. Programs with listed majors enable the same control after choices load.
- If a searchable dropdown has more choices than its six visible rows, allow vertical scrolling independently of the shared control's text truncation. Scrollbar/empty-space clicks keep the list open; choosing an option or pressing Enter confirms selection. October 12 correction: explicitly override the shared `overflow: hidden` on these lists.
- If a row or metadata changes, clear review confirmation. Local totals include checklist courses and elective slots, exclude elective options, and flag missing/invalid units. The server independently validates every saved field.
- If lecture/laboratory units change in manual entry, calculate the read-only subject total immediately and update row, semester and overall summaries. Treat a blank/dash component as zero when another component is numeric; retain an empty total if both are absent or any component is invalid. Laravel recalculates manual totals before saving. PDF review retains its independent printed source-total field. See `MD/06_Manual_Curriculum_Entry.md` for the calculation and verification rules.
- If editing prerequisites in manual entry or PDF review, offer a searchable checkbox list of earlier-semester subjects and a separate specific-requirements text field. Preserve local row UUID selections across edits, show invalid references after removal/placement changes, and validate again in Laravel. Search Enter does not submit the form; Escape closes the picker and restores focus. Add/remove/selection/text changes clear review confirmation. PDF source text is retained for review; links are explicit. See `MD/06_Manual_Curriculum_Entry.md` for stored fields and validation.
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

The subsequent dropdown scrolling correction passed the asset build and all seven existing JavaScript checks. Those checks do not exercise browser scrolling; visual verification remains pending as described below.

After updating an installation, run `composer install`, `npm ci`, `php artisan view:clear`, and `npm run build`. Clearing compiled views removes generated references to the retired Livewire package. Do not clear private import storage or recreate the database.

No connected browser was available for visual/keyboard end-to-end verification in this session. Check searchable selectors, Back/Forward, row add/remove, review reset, PDF preview invalidation and failed-save retention in the host browser before release. The optional Psychology regression requires `PSYCHOLOGY_REFERENCE_PDF`. CAIS publication, authoritative IDs, authentication and scheduling compatibility remain separate integration work.
