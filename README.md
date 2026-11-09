# CLSU Curriculum Management

Laravel 10, Blade, Tailwind CSS and native JavaScript ES modules for curriculum preparation, comparison and review.

## Start here

Read [the developer guide](MD/22_Developer_Start_Here.md) first. It explains the folders, traces actual requests, and lists the CAIS integration points without assuming senior-level Laravel knowledge.

- [Current module behavior and decisions](docs/curriculum-module.md)
- [Detailed codebase walkthrough](MD/Codebase_Explained.md)
- [CLSU design reference](docs/design-reference.md)
- [Project rules](AGENTS.md) and [CAIS technical standard](MD/guidelines/CAIS_Technical_Standard.md)

## Working on the module

Start at `routes/web.php` to find a screen's controller. Page factories prepare read-only screen data; services perform saves and workflow transitions. Blade lives under `resources/views/curriculum/`. Browser code lives under `public/js/`; Vite builds only `resources/css/app.css`.

For an already configured development checkout:

```sh
php artisan test --compact
npm test
npm run build
php artisan view:cache
```

Use a PHP executable compatible with the installed Composer dependencies. This workstation's checks use PHP 8.4 from Herd; the application manifest still targets Laravel 10. Do not change the framework version as part of host integration.

CAIS database and authentication setup require confirmed host values. See the developer guide before enabling publication, applying migrations, or changing mappings. Local role preview is development-only.

The current `.gitignore` excludes new files under `tests/`, although some existing tests are already tracked. Check `git ls-files tests` and include missing tests/fixtures in the handoff rather than assuming all local coverage is available in a fresh checkout.
