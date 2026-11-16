# Debugging, Known Errors and Deployment

## Debugging steps

1. **Read the whole error**: message, type (TypeError, QueryException, 403, 500…), file and line.
2. **Check the usual small causes first**: a typo in a name; wrong argument order; missing `return`; `=` instead of `===`; a null being accessed; a type mismatch (`"1"` vs `1`); case sensitivity; a missing comma or bracket; a wrong array key; a listener that fires the event it listens for.
3. **Use the right tool**:
   - PHP: `dd()` / `dump()`, `Log::info('message', ['context' => $value])`, `storage/logs/laravel.log`, `php artisan tinker`.
   - JS: `console.log` / `console.table` / `console.error`, `debugger;`.
   - Browser DevTools: Console (JS errors), Network (status codes, request and response bodies), Elements (rendered HTML), Application (cookies, storage).
4. **Check the environment**: the right `.env`, correct values (database, `APP_URL`), `php artisan config:clear` after `.env` changes. Use PHP 8.4 via Herd (see `CLAUDE.md`).
5. **Check versions**: framework, packages, PHP, Node, browser and database versions.
6. **Check the database**: migrations run (`php artisan migrate:status --database=cais_migrations --path=database/migrations/cais` for CAIS tables), correct table/column names, unexpected nulls, relationships, empty results, foreign key blocks.
7. **Check the request**: URL, HTTP method, payload, response, CSRF token, session cookie.
8. **When stuck**: isolate — remove code until the error disappears, then narrow down. Clear config/view caches (`config:clear`, `view:clear`); **never** run `cache:clear` without asking (it holds PDF import previews).

## Common errors

| Error | Likely cause | Fix |
|---|---|---|
| `419 Page Expired` | Missing `@csrf`, or the session expired | Add `@csrf` / the CSRF header to `fetch()` |
| `403 Forbidden` | Missing role/permission, or `AccessScope` refused the record | Check the route guard and the service check |
| `404 Not Found` | Wrong route, ID not matching the route pattern, or missing record | Check `routes/web.php` and the record |
| `500 Server Error` | PHP exception | Read `storage/logs/laravel.log` |
| `SQLSTATE[23000]` integrity violation | Duplicate in a unique column, or a foreign key failure | Validate first; keep the constraint and handle the conflict |
| `SQLSTATE[42S22]` column not found | Wrong column name or migration not run | Check the migration status |
| `SQLSTATE[HY000] 1215` cannot add FK | Referenced table missing, or column types differ | Create tables in dependency order; match types exactly |
| `SQLSTATE[42S01]` table already exists | Half-run migration or manual table | Fix by hand in dev; never create migrated tables manually |
| `Class not found` | Wrong namespace or missing `use` | Fix the import |
| `Call to a member function … on null` | A query returned null | Guard for null; use `findOrFail()` when missing really is an error |
| `Undefined variable` in Blade | Not passed to the view | Pass it from the page factory/controller |
| Mass assignment exception | Field not in `$fillable` | Add it to `$fillable` when the field is meant to be filled |
| `Cannot read properties of undefined` (JS) | Data not loaded yet, or null from the API | Optional chaining; handle loading and empty states |
| Repeated save requests, flickering UI | An auto-save firing the event it listens for | Guard flag or one-directional flow |
| 404 on a second delete click | The first request already removed it | Treat "already gone" as a no-op where that is expected |
| `.env` change has no effect | Cached config | `php artisan config:clear` |
| Uploaded public file returns 404 | Missing storage symlink | `php artisan storage:link` (only if public files are used) |
| `php` rejected by Composer | `php` on PATH is 8.3 | Use the Herd PHP 8.4 path from `CLAUDE.md` |

**Add new entries** to this table when you fix a recurring error: symptom, cause, fix.

## Deployment checklist

Use for an authorized deployment only, not after every edit.

- Verify the target environment and the reviewed release; run the tests first.
- Review migrations for data loss, locking, existing duplicates and compatibility. Confirm a recoverable backup of the CAIS database and a rollback plan before production schema changes.
- Install dependencies from lockfiles; build production assets the established way.
- Verify production configuration without printing secrets: `APP_ENV=production`, `APP_DEBUG=false`, URL, database, mail, storage, queue, session.
- Run `php artisan migrate --force` only as part of the authorized deployment. Never `migrate:fresh` on live data.
- Rebuild config/route/view caches per the deployment setup (`config:clear`, `view:clear`, `route:clear`); don't clear application data caches. Create the storage link only if needed.
- Restart long-running workers if any; check scheduler/queue.
- Smoke-test sign-in, a protected route, assets and the changed workflow; read the logs for new errors. If something breaks, check the environment step above and the common-errors table first.
