# Curriculum Explorer Mockup Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle the Curriculum explorer (and the shared shell it uses) to match the user's Design mockup: deep green rail, flat white surfaces, underline tabs, one card for filters and results.

**Architecture:** Almost all of the work is in `resources/css/app.css` (tokens in `@theme`, component classes in `@layer components`). Three Blade files change lightly: the explorer index wraps filters and list in one card and adds a tab count, the filters partial loses its Sort field, the curricula partial gains the results header with Sort, a version chip, text-button actions and a card footer. No JavaScript, route, service or permission changes.

**Tech Stack:** Laravel 10 Blade, Tailwind CSS v4 (`source(none)`, Vite), Public Sans (bundled), native ES modules (untouched).

**Spec:** `docs/superpowers/specs/2026-11-17-explorer-mockup-design.md`

## Global Constraints

- CLSU palette only; Public Sans; no external font or script requests.
- Smallest text 13px (`--text-xs: 0.8125rem`); shared controls at least 44px tall (`min-h-11`), text buttons in table rows at least 36px.
- Status always shows a text label; colour never carries meaning alone.
- Both filter rows stay visible at 48rem+; the phone Filters toggle (`[data-filters-toggle]`, `[data-filter-body]`) and `public/js/catalog/catalog-page.js` are unchanged.
- Every `data-action`, `data-filter`, `data-value`, `data-field`, `name`, `id`, `aria-*` attribute in the touched Blade files keeps its value.
- Tailwind scans only `resources/**/*.blade.php`, `resources/**/*.js`, `public/js/**/*.js`: every utility class used must appear in those files.
- PHP: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`. JS: `npm test`. CSS: `npm run build`.
- Do not commit; the user commits on request (CLAUDE.md).

## Review Focus

1. Phone width (390px): the explorer must not scroll horizontally; the records table scrolls inside its own box and the tab row wraps. Covered by the screenshot step in Task 8.
2. Phone Filters toggle: the collapsed state must still hide the filter body inside the new card, and the card's filter block must not keep a bottom border when collapsed. Covered by the CSS selector change in Task 6 and the 390px screenshot in Task 8.
3. The Subject catalog tab still renders the filters as a standalone panel with its search form, and the Compare tab renders no filters. Covered by the render test in Task 6.
4. A user who may not create curricula sees no header actions and the page header still lays out correctly. Covered by the render test in Task 6 (viewer role).
5. Other pages that use `.page-header`, `.button-primary`, `.status-badge` and the rail (approvals, drafts, program requests, access) keep working layouts after the shared pieces flatten. Covered by the 1440px screenshots of two of those pages in Task 8.

---

### Task 1: Tokens, canvas and buttons

**Files:**
- Modify: `resources/css/app.css:12-91` (`@theme`, `:root`, `@layer base`)
- Modify: `resources/css/app.css:405-419`, `685-687` (`.button-primary`, `.button-secondary` and their hover rules)

**Interfaces:**
- Produces tokens later tasks use: `--color-rail: #123b26`, `--color-rail-deep: #0d2d1c`, `--color-rail-text: #cfe0d4`, `--color-rail-muted: #a9c2b1`, `--color-workspace-ground: #f4f6f2`, `--color-workspace-line: #e1e5dd`, `--color-workspace-soft: #eef4ef`, `--color-table-head: #f8faf6`, `--radius-card: 0.875rem`.
- Keeps: `--shadow-panel`, `--shadow-panel-hover`, `--shadow-raised`, `--shadow-dialog`, `--workspace-panel-radius`, `--workspace-control-radius`, `--workspace-motion`, `--workspace-ease`.
- Removes: `--gradient-accent`, `--gradient-soft`, `--gradient-table-head`, `--shadow-action`, `--workspace-summary-fill`, `--workspace-highlight-fill`, `--workspace-highlight-line`; `--workspace-action-fill` becomes `var(--color-cobra-green)`.

- [x] **Step 1: Edit `@theme`** — add the rail and table-head colours above, set `--color-workspace-ground: #f4f6f2`, `--color-workspace-line: #e1e5dd`, `--color-workspace-soft: #eef4ef`.

- [x] **Step 2: Edit `:root`** — remove the gradient and action-shadow tokens, set `--workspace-action-fill: var(--color-cobra-green)`, add `--radius-card: 0.875rem`. Soften `--shadow-panel` to `0 1px 2px rgb(20 75 44 / 5%)` and `--shadow-panel-hover` to `0 2px 8px rgb(18 59 38 / 8%)`.

- [x] **Step 3: Edit `body` in `@layer base`** — `background: var(--color-workspace-ground)` only; delete `background-image` and `background-attachment`.

- [x] **Step 4: Flatten buttons** — `.button-primary`: remove `box-shadow: var(--shadow-action)`; hover `background: var(--color-action-deep)`, no box-shadow. `.button-secondary:not(:disabled)`: remove the contact shadow; hover stays `bg-workspace-soft`. Keep `rounded-lg` (`0.5rem`) → change both to `border-radius: var(--workspace-control-radius)` (10px). Add a new class in the same block:

  ```css
  .button-text { display: inline-flex; min-height: 2.25rem; align-items: center; justify-content: center; gap: 0.375rem; border-radius: 0.5rem; padding: 0.375rem 0.625rem; color: var(--color-cobra-green); font-size: 0.8125rem; font-weight: 600; white-space: nowrap; transition: background-color var(--workspace-motion), color var(--workspace-motion); }
  .button-text:hover { background: var(--color-workspace-soft); color: var(--color-action-deep); }
  .button-text:focus-visible { outline: 2px solid var(--color-cobra-green); outline-offset: 2px; }
  ```

- [x] **Step 5: Remove every remaining reference to the deleted tokens** — grep `app.css` for `gradient-accent|gradient-soft|gradient-table-head|shadow-action|workspace-summary-fill|workspace-highlight` and replace: `.view-tab-active` border/background (rewritten in Task 5), `.catalog-table th` and `.checklist-table th` background → `var(--color-table-head)`, `.records-table thead th` background → `var(--color-table-head)`, `.page-header h1::after` (deleted in Task 3), `.workspace-avatar` (rewritten in Task 2), `.overview-card.is-selected` (rewritten in Task 4), `.workspace-topbar::after` (deleted in Task 2). Grep must return zero matches when Task 5 is done.

- [x] **Step 6: Build**

Run: `npm run build`
Expected: `✓ built` with no `Cannot apply unknown utility class` errors.

---

### Task 2: Deep green rail and white top bar

**Files:**
- Modify: `resources/css/app.css:456-501` (`.workspace-sidebar` … `.workspace-account-name`)
- Modify: `resources/css/app.css:347-348` (`.college-link`, `.college-link-active`)
- Modify: `resources/views/curriculum/shared/catalog/index.blade.php:4-39` (college disclosure)

**Interfaces:**
- Consumes Task 1 tokens `--color-rail*`.
- Produces: `.college-caption` class used by the index view.

- [x] **Step 1: Rail surface** — `.workspace-sidebar { border-right: 0; background: linear-gradient(180deg, var(--color-rail), var(--color-rail-deep)); color: var(--color-rail-text); }`. Delete the radial glow.

- [x] **Step 2: Brand** — `.workspace-brand`: `border-top: 0; border-bottom: 1px solid rgb(255 255 255 / 10%); padding: 0.25rem 0.5rem 1.25rem`. `strong` colour `white`, `letter-spacing: 0.08em`, `font-size: 1.0625rem`; caption (`span span`) colour `var(--color-rail-muted)`. Keep the seal's white disc; ring becomes `0 0 0 2px var(--color-clsu-gold)`, no drop shadow. Remove the `.workspace-brand { margin-top: -1.25rem }` rule inside the 64rem media query.

- [x] **Step 3: Nav links** — `.workspace-nav-link { color: var(--color-rail-text); min-height: 2.75rem; padding: 0 0.75rem; border-radius: var(--workspace-control-radius); font-weight: 500; }`. `svg`: no tile — `width: 1.125rem; height: 1.125rem; padding: 0; background: none; box-shadow: none; color: currentColor`. Hover: `background: rgb(255 255 255 / 6%); color: white`. `.is-current { background: rgb(255 255 255 / 10%); color: white; font-weight: 600; box-shadow: inset 3px 0 0 var(--color-clsu-gold); }` and delete `.workspace-nav-link.is-current::before` and `.is-current svg` rules. `.workspace-nav-secondary` and `.workspace-brand` dividers use `rgb(255 255 255 / 10%)`.

- [x] **Step 4: College list** — delete the three `.workspace-sidebar [data-college-disclosure]` rules and `.workspace-sidebar .college-link-active`. Add:

  ```css
  .college-caption { margin: 1.5rem 0.5rem 0.5rem; color: #8fb09a; font-size: 0.8125rem; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; }
  .workspace-sidebar .college-link { min-height: 2.25rem; padding: 0.375rem 0.75rem; border: 0; border-radius: 0.5rem; color: #b6ccbd; font-size: 0.8125rem; }
  .workspace-sidebar .college-link:hover { background: rgb(255 255 255 / 6%); color: white; }
  .workspace-sidebar .college-link-active { background: rgb(255 255 255 / 10%); color: white; font-weight: 600; }
  ```

  `.workspace-sidebar-bottom p` colour `var(--color-rail-muted)`, with `border-top: 1px solid rgb(255 255 255 / 10%)`. The rail's `.workspace-close` (phone) keeps `.button-secondary`. Focus outlines inside the rail: `.workspace-sidebar :focus-visible { outline-color: var(--color-clsu-gold); }`.

- [x] **Step 5: Index view college block** — in `index.blade.php` replace the `<details data-college-disclosure>` + `<summary>` wrapper with a caption and the same `<nav>`:

  ```blade
  <p class="college-caption" id="college-caption">Browse by college</p>
  <nav aria-labelledby="college-caption" class="space-y-0.5 px-1">
      … existing buttons unchanged …
  </nav>
  ```

  Keep `data-action="selectCollege"`, `data-value`, `aria-pressed` and the `college-link` classes exactly. Drop the `text-xs opacity-70` count span's `opacity-70` (contrast) and keep the count.

- [x] **Step 6: Top bar** — `.workspace-topbar`: `background: white; border-bottom: 1px solid var(--color-workspace-line); backdrop-filter: none`; delete `.workspace-topbar::after`. `.workspace-avatar { border: 0; background: var(--color-cobra-green); color: white; width: 2.25rem; height: 2.25rem; font-weight: 600; }`. Breadcrumb root `var(--color-muted)`, current `var(--color-ink)` 600 (unchanged).

- [x] **Step 7: Build and check contrast** — `npm run build` succeeds. `#cfe0d4` on `#123b26` ≈ 9.5:1, `#b6ccbd` on `#123b26` ≈ 7.6:1, `#8fb09a` on `#123b26` ≈ 5.1:1: all pass 4.5:1 (no runtime check needed; values are fixed here).

---

### Task 3: Flat page header

**Files:**
- Modify: `resources/css/app.css:505-540` (`.page-header` … `.count-pill`)

- [x] **Step 1: Replace `.page-header`** with `{ margin-bottom: 1.5rem; }` and delete `.page-header::before` and `.page-header h1::after`.

- [x] **Step 2: Title and text** — `h1`: `color: var(--color-cobra-green); font-size: clamp(1.625rem, 2vw, 1.875rem); font-weight: 700; line-height: 1.2; letter-spacing: -0.01em`. `.page-header-description { max-width: 640px; margin-top: 0.375rem; font-size: 0.9375rem; line-height: 1.55; color: var(--color-muted); }`. `.page-header-main` gap `1rem`. `.count-pill` unchanged.

- [x] **Step 3: Build** — `npm run build` succeeds.

---

### Task 4: Flat summary cards

**Files:**
- Modify: `resources/css/app.css:598-617` (`.workspace-overview` … `.overview-static`) plus the `.overview-card` lines inside the 48rem and 47.999rem media queries and the reduced-motion block.

- [x] **Step 1: Rewrite the card rules** (replace the whole block):

  ```css
  .workspace-overview { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
  .overview-card { display: grid; width: 100%; height: 100%; align-content: start; gap: 0.5rem; padding: 1.25rem; border: 1px solid var(--color-workspace-line); border-radius: var(--radius-card); background: white; text-align: left; color: var(--color-ink); }
  .overview-label { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; color: var(--color-ink); font-size: 0.8125rem; font-weight: 600; }
  .overview-icon { display: grid; width: 2rem; height: 2rem; flex-shrink: 0; place-items: center; border-radius: 0.5rem; background: var(--color-workspace-soft); color: var(--color-cobra-green); }
  .overview-card-approved .overview-icon { background: var(--color-success-soft); color: var(--color-success); }
  .overview-card-submitted .overview-icon { background: var(--color-warning-soft); color: #8a6100; }
  .overview-card-programs .overview-icon { background: white; color: var(--color-muted); }
  .overview-value { font-size: 2rem; font-weight: 700; line-height: 1; letter-spacing: -0.01em; font-variant-numeric: tabular-nums; color: var(--color-ink); }
  .overview-hint { font-size: 0.8125rem; line-height: 1.4; color: var(--color-muted); }
  button.overview-card { cursor: pointer; transition: border-color var(--workspace-motion), box-shadow var(--workspace-motion); }
  button.overview-card:hover { border-color: #b9c9bd; box-shadow: var(--shadow-panel-hover); }
  .overview-card.is-selected { border-color: var(--color-cobra-green); box-shadow: 0 0 0 3px rgb(30 96 49 / 12%); }
  .overview-static { border-style: dashed; background: var(--color-table-head); }
  ```

  Delete the old `::before`, `::after`, `--tone` and `.overview-label { padding-right }` rules, the `.overview-card` padding overrides in both media queries, and the `button.overview-card:hover { transform: none }` reduced-motion line. In the 48rem query keep `.workspace-overview { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; }` and drop the `.overview-value` size override.

- [x] **Step 2: Markup order** — in `index.blade.php` the icon currently sits after the label as a sibling. Move the `<span class="overview-icon">` **inside** `<span class="overview-label">` after the label text, for both the button cards and the static card, so the label row is "text … icon". No attribute changes.

- [x] **Step 3: Build** — `npm run build` succeeds.

---

### Task 5: Underline tabs with a count

**Files:**
- Modify: `resources/css/app.css:349-351`, `626-630` (`.view-tab`, `.view-tab-active`, `.catalog-tabs`)
- Modify: `resources/views/curriculum/shared/catalog/index.blade.php:135-150`

- [x] **Step 1: CSS** — replace the four rules with:

  ```css
  .catalog-tabs { display: flex; flex-wrap: wrap; gap: 0 1.75rem; margin-block: 1.75rem 1.25rem; border-bottom: 1px solid var(--color-workspace-line); }
  .view-tab { display: inline-flex; min-height: 2.75rem; align-items: center; gap: 0.5rem; margin-bottom: -1px; border-bottom: 2px solid transparent; padding: 0 0.25rem; color: var(--color-muted); font-size: 0.875rem; font-weight: 500; white-space: nowrap; transition: color var(--workspace-motion), border-color var(--workspace-motion); }
  .view-tab:hover { color: var(--color-ink); }
  .view-tab:focus-visible { outline: 2px solid var(--color-cobra-green); outline-offset: 2px; }
  .view-tab-active { color: var(--color-action-deep); font-weight: 600; border-bottom-color: var(--color-cobra-green); }
  .tab-count { display: inline-grid; min-width: 1.375rem; height: 1.375rem; place-items: center; padding-inline: 0.5rem; border-radius: 9999px; background: var(--color-workspace-soft); color: var(--color-ink); font-size: 0.8125rem; font-weight: 600; font-variant-numeric: tabular-nums; }
  ```

  Delete the `.catalog-tabs .view-tab { white-space: normal … }` rule and the 40rem `.catalog-tabs` override. Below 40rem the tabs wrap naturally thanks to `flex-wrap`.

- [x] **Step 2: Blade** — inside the tab button, after `{{ $label }}`, add for the curricula tab only:

  ```blade
  @if ($value === 'curricula')
      <span class="tab-count">{{ count($data['curricula']) }}<span class="sr-only"> records</span></span>
  @endif
  ```

- [x] **Step 3: Build** — `npm run build` succeeds.

---

### Task 6: One card for filters and results on the Curricula tab

**Files:**
- Modify: `resources/views/curriculum/shared/catalog/index.blade.php:152-170`
- Modify: `resources/views/curriculum/shared/catalog/filters.blade.php:6-7`, `69`, `133-155`
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php:235-245`, `322-345`
- Modify: `resources/css/app.css:632-642` (filter panel rules), `644-645` (`.records-table-wrap`)
- Test: `tests/Feature/CatalogExplorerViewTest.php` (create)

**Interfaces:**
- Produces: `$embedded` (bool) passed into the filters include; `.catalog-card`, `.catalog-card-filters`, `.catalog-results-header`, `.catalog-card-footer`, `.catalog-empty` classes.
- The Sort `<select id="curriculum-sort" name="sort" data-filter class="control">` keeps its id, name, options and `@selected` logic; only its position changes.

- [x] **Step 1: Write the failing render test** `tests/Feature/CatalogExplorerViewTest.php` (use the existing feature-test base class and whatever helper the other catalog feature tests use to sign in as a viewer and as a creator; copy their setup):

  ```php
  public function test_curricula_tab_renders_one_card_with_sort_in_results_header(): void
  {
      $html = $this->actingAs($this->viewer())->get(route('curricula.index'))->getContent();
      $this->assertStringContainsString('class="catalog-card"', $html);
      $this->assertMatchesRegularExpression('/catalog-results-header.*id="curriculum-sort"/s', $html);
      $this->assertStringContainsString('class="tab-count"', $html);
      $this->assertStringContainsString('college-caption', $html);
  }

  public function test_subject_catalog_tab_keeps_a_standalone_filter_panel(): void
  {
      $html = $this->actingAs($this->viewer())->get(route('curricula.index', ['view' => 'catalog']))->getContent();
      $this->assertStringContainsString('class="panel catalog-filters mb-7"', $html);
      $this->assertStringNotContainsString('class="catalog-card"', $html);
      $this->assertStringContainsString('data-search-form', $html);
  }

  public function test_compare_tab_renders_no_filters(): void
  {
      $html = $this->actingAs($this->viewer())->get(route('curricula.index', ['view' => 'compare']))->getContent();
      $this->assertStringNotContainsString('catalog-filters', $html);
  }
  ```

  If the query key for the tab is not `view`, read `public/js/catalog/catalog-state.js` `switchTab` and the catalog controller to use the real key.

- [x] **Step 2: Run the test to verify it fails**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter CatalogExplorerViewTest`
Expected: FAIL on `catalog-card` not found.

- [x] **Step 3: `index.blade.php`** — replace lines 152-163 with:

  ```blade
  @if ($tab === 'curricula' && ! $selectedCurriculum)
      <div class="catalog-card">
          @include ('curriculum.shared.catalog.filters', ['embedded' => true])
          @include ('curriculum.shared.catalog.curricula')
      </div>
  @elseif ($tab === 'curricula')
      @include ('curriculum.shared.catalog.curricula')
  @elseif ($tab === 'catalog')
      @include ('curriculum.shared.catalog.filters', ['embedded' => false])
      @include ('curriculum.shared.catalog.history')
      @include ('curriculum.shared.catalog.subjects')
  @else
      @include ('curriculum.shared.catalog.comparison')
  @endif
  ```

- [x] **Step 4: `filters.blade.php`** — `<section @class(['catalog-filters', 'panel mb-7' => ! ($embedded ?? false), 'catalog-card-filters' => $embedded ?? false]) aria-labelledby="filter-title">`. The test expects the standalone class string exactly `panel catalog-filters mb-7`, so write the class attribute by hand instead: `class="{{ ($embedded ?? false) ? 'catalog-filters catalog-card-filters' : 'panel catalog-filters mb-7' }}"`. Change the second row grid to `sm:grid-cols-2 xl:grid-cols-3` and delete the Sort block (lines 133-155) entirely.

- [x] **Step 5: `curricula.blade.php` results header** — replace lines 235-242 with:

  ```blade
  @php($recordCount = count($filteredCurricula))
  <div class="catalog-results-header">
      <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h2 id="available-curricula-heading" class="text-base font-semibold text-ink">Available curricula</h2>
          <span class="text-sm text-muted">{{ $recordCount }} {{ $recordCount === 1 ? 'record' : 'records' }}</span>
      </div>
      <div class="flex items-center gap-2">
          <label for="curriculum-sort" class="text-sm text-muted">Sort</label>
          <select id="curriculum-sort" name="sort" data-filter class="control catalog-sort">
              @foreach (\App\Services\Curriculum\Catalog\ListService::SORTS as $value => $label)
                  <option value="{{ $value }}" @selected ($sort === $value)>{{ $label }}</option>
              @endforeach
          </select>
          <x-field-error field="sort" />
      </div>
  </div>
  ```

  Wrap the table in `<div class="records-table-wrap">` as now; after `</div>` (table wrap) add the footer:

  ```blade
  <p class="catalog-card-footer">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
      {{ $scope === 'active' ? 'Explicitly selected active curriculum per program.' : ($scope === 'latest' ? 'Latest version within each effective year.' : 'Showing current and earlier versions.') }}
  </p>
  ```

  Empty state: replace `<div class="curriculum-records"><div class="panel col-span-full px-6 py-14 text-center">` with `<div class="catalog-empty">` (single wrapper, same inner content).

- [x] **Step 6: CSS** — add in the components layer, replacing the filter panel rules at 632-642:

  ```css
  .catalog-card { overflow: hidden; border: 1px solid var(--color-workspace-line); border-radius: 1rem; background: white; }
  .catalog-card-filters { border-bottom: 1px solid var(--color-workspace-line); }
  .catalog-filters-header { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; border-bottom: 1px solid var(--color-workspace-line); padding: 0.75rem 1.25rem; }
  .catalog-card-filters .catalog-filters-header { border-bottom: 0; padding-bottom: 0; }
  .catalog-card-filters .catalog-filters-header h2 { font-size: 0.8125rem; font-weight: 600; color: var(--color-muted); }
  .catalog-filters-toggle { min-height: 2.5rem; padding-inline: 1rem; }
  .catalog-results-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 1rem 1.25rem; }
  .catalog-sort { width: auto; min-width: 12rem; min-height: 2.25rem; padding-block: 0.25rem; font-size: 0.8125rem; }
  .catalog-card .records-table-wrap { border: 0; border-top: 1px solid var(--color-workspace-line); border-radius: 0; box-shadow: none; overflow-x: auto; }
  .catalog-card .records-table thead th:first-child, .catalog-card .records-table thead th:last-child { border-radius: 0; }
  .catalog-card-footer { display: flex; align-items: center; gap: 0.5rem; padding: 0.875rem 1.25rem; border-top: 1px solid var(--color-workspace-line); background: var(--color-table-head); color: var(--color-muted); font-size: 0.8125rem; }
  .catalog-empty { padding: 3.5rem 1.5rem; border-top: 1px solid var(--color-workspace-line); text-align: center; }
  .count-badge { … unchanged … }
  @media (max-width: 47.999rem) {
      [data-filter-body][data-open="false"] { display: none; }
      .catalog-filters:has([data-filter-body][data-open="false"]) .catalog-filters-header { border-bottom: 0; }
      .catalog-card-filters:has([data-filter-body][data-open="false"]) { border-bottom: 1px solid var(--color-workspace-line); }
  }
  @media (min-width: 48rem) { .catalog-filters-toggle { display: none; } }
  ```

  The second filter row's `border-t border-stone-100` utility stays. Delete the `.curriculum-records` rule from the components layer (no longer used by the explorer; grep first and keep it if another view uses it).

- [x] **Step 7: Run the render test**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter CatalogExplorerViewTest`
Expected: PASS (3 tests).

- [x] **Step 8: Build** — `npm run build` succeeds.

---

### Task 7: Table rows, status pill, version chip, text actions

**Files:**
- Modify: `resources/css/app.css` (`.status-badge*`, `.records-table*` block at 644-684, `.badge`)
- Modify: `resources/views/curriculum/shared/catalog/curricula.blade.php` (row cells, lines 261-317)

- [x] **Step 1: Status pill** — `.status-badge { border-radius: 9999px; height: 1.625rem; padding: 0 0.625rem; font-size: 0.8125rem; font-weight: 600; border: 0; }` and dot `0.4375rem`. Colours: draft `background: #eef1f5; color: #3f4b5c`; submitted `background: var(--color-warning-soft); color: #7a5500`; approved `background: var(--color-success-soft); color: #17633a`; returned `background: var(--color-danger-soft); color: var(--color-danger)`. Remove the `border-color` lines.

- [x] **Step 2: Version chip** — add `.records-chip { display: inline-block; padding: 0.1875rem 0.5rem; border-radius: 0.375rem; background: #f1f3ef; color: var(--color-ink); font-size: 0.8125rem; font-weight: 600; font-variant-numeric: tabular-nums; }`. In the Blade Version cell wrap the value: `<span class="records-chip">{{ … }}</span>`.

- [x] **Step 3: Table rules (64rem+)** — `thead th { background: var(--color-table-head); color: var(--color-muted); font-size: 0.8125rem; font-weight: 600; letter-spacing: 0.02em; padding: 0.75rem 1rem; }`; cells `padding: 0.875rem 1rem; border-top: 1px solid #edf0ea;` (replace border-bottom rules with border-top on `tbody td/th`); row hover `background: #fafbf8` and delete the inset green bar and the Cobra name hover. `.records-name { font-size: 0.875rem; font-weight: 600; }`, `.records-college`, `.records-major`, `.records-code` all `0.8125rem`; `.records-major` colour `var(--color-muted)` weight 500. `.records-program` width `36%`. `.records-actions` keeps `text-align: right; white-space: nowrap` and drops the per-child `min-height/padding` overrides (the text button sets its own).

- [x] **Step 4: Actions** — in the Blade actions cell change `class="button-primary"` → `class="button-text"` on View and `class="button-secondary"` → `class="button-text"` on Compare. Phone layout (below 64rem) keeps `.records-actions > * { flex: 1 1 8rem; }`; add `.records-actions .button-text { min-height: 2.75rem; border: 1px solid var(--color-workspace-line); }` inside the sub-64rem default rules and reset it to `border: 0; min-height: 2.25rem` inside the 64rem query.

- [x] **Step 5: "Active" badge** — `.badge` stays; its yellow tint `bg-clsu-yellow/40 text-cobra-green` stays (6.1:1 on the tint).

- [x] **Step 6: Build and run all tests**

Run: `npm run build`; `npm test`; `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: build OK; 58 JS tests pass; 207 PHP tests pass (204 + 3 new), 2 skipped.

---

### Task 8: Visual verification and docs

**Files:**
- Modify: `DESIGN.md` (frontmatter colours; new section)
- Modify: `docs/superpowers/plans/2026-11-17-explorer-mockup.md` (tick boxes)

- [x] **Step 1: Screenshots** — if `chrome.exe` is available (`Get-Command chrome` or `C:\Program Files\Google\Chrome\Application\chrome.exe`), with the Herd site running, capture into the scratchpad:

  ```powershell
  & "C:\Program Files\Google\Chrome\Application\chrome.exe" --headless=new --disable-gpu --window-size=1440,1800 --screenshot="<scratchpad>\explorer-1440.png" "http://curriculum1.test/curricula"
  & "C:\Program Files\Google\Chrome\Application\chrome.exe" --headless=new --disable-gpu --window-size=390,2400 --screenshot="<scratchpad>\explorer-390.png" "http://curriculum1.test/curricula"
  ```

  Also `…/curricula/approvals` and `…/curricula/programs` at 1440. If the pages need a session, use the approach from the phase-1 screenshot run (check git log for `headless` notes) or skip and say so. Read each PNG and confirm: no horizontal overflow at 390, the rail is deep green, the card is one box, the tabs underline, the status pills render.

- [x] **Step 2: DESIGN.md** — update frontmatter: `workspace-ground: "#f4f6f2"`, `workspace-line: "#e1e5dd"`, `workspace-soft: "#eef4ef"`, add `rail: "#123b26"`, `rail-text: "#cfe0d4"`, `table-head: "#f8faf6"`; `rounded.card: "14px"`; `button-primary.rounded: "{rounded.control}"`. Add a section `## November 17 mockup redesign` directly above `## November 17 depth and accents` stating it supersedes the three accent rounds and listing: deep green rail with gold inset marker; white top bar with 1px line; flat page header (no band, no underline); flat summary cards with icon tile and Cobra ring when selected; underline tabs with count; one card (filters, results header with Sort, table, footer note); status pills; version chip; text-button row actions; flat Cobra buttons at 10px radius; canvas `#f4f6f2`; what was verified.

- [x] **Step 3: Final check** — `npm run build`, `npm test`, full PHP test run again (same expectations as Task 7 Step 6). Report results to the user; do not commit.
