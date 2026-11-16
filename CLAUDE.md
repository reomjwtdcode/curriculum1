# CLAUDE.md

## Rules to follow
- Follow `AGENTS.md` and the guides in `MD/guidelines/` (start at `MD/guidelines/00-INDEX.md`).
- `MD/guidelines/CAIS_Technical_Standard.md` wins any conflict between guides.

## Stack
- Laravel 10, Blade, Tailwind CSS. PHP 8.4 via Herd:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...`
  (the `php` on PATH is 8.3 and Composer rejects it).
- Frontend JavaScript: native ES modules in `public/js/`. No Livewire, Alpine.js, or jQuery.
- PHP style: PSR-12.

## Access control
- Routes keep coarse role guards (middleware / route Gates).
- Record-level checks (can this user see/edit this curriculum or program?) go in
  `app/Services/Curriculum/Access/AccessScope.php`, nowhere else.

## Never without asking first
- `php artisan cache:clear`: the cache holds PDF import previews.
- `php artisan migrate:fresh`, or any migration on the real database.

## How to work
- Explain each change simply and wait for my OK before editing.
- After changes, run the tests:
  `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
- When a cleanup step is done, update `MD/27_Cleanup_Plan.md` and any docs that describe the changed behaviour.
- Commit only when asked, directly on `main`.
