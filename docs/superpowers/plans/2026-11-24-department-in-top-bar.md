# Department in the top bar Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show, under the user's name in the workspace top bar, which department (or "All departments") they work as.

**Architecture:** `ProgramManifest` looks a department up in the program list file; `AccessScope` turns the user's
role, permissions and saved department into one line of text; the shared workspace component prints it.

**Tech Stack:** Laravel 10, Blade, Tailwind CSS (plain CSS in `resources/css/app.css`), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-24-department-in-top-bar-design.md`

## Global Constraints

- Separator is a middle dot with spaces: ` · `.
- Exact texts: `<department name> · <college name>`, `Admin · All departments`, `OLOI · All departments`,
  `Department Chair · Assigned programs`.
- Department names use `display_name` when the list file has one (same as `ProgramManifest::reference()`).
- No database query for the lookup. No commit unless the user asks (CLAUDE.md).

## Review Focus

- Chair whose saved department key is no longer in the list: falls back to `Department Chair · Assigned programs`.
- Department with a `display_name`: the display name is shown, not the long name.
- Signed-out page or a user with no module role: no line and no error.
- Very long department names on phones: one line with an ellipsis, no sideways page scroll.
- Admin who also has a department key (should not happen; Manage access clears it): department wins.

---

### Task 1: Label text

**Files:**
- Modify: `app/Services/Curriculum/Reference/ProgramManifest.php`
- Modify: `app/Services/Curriculum/Access/AccessScope.php`
- Create: `tests/Feature/WorkspaceScopeLabelTest.php`

**Interfaces:**
- Produces: `ProgramManifest::department(string $id): ?array` → `['name' => string, 'college_name' => string]` or null.
- Produces: `AccessScope::scopeLabel(?User $user): ?string`.

- [ ] **Step 1: Write the failing tests** (`WorkspaceScopeLabelTest`, request `route('curricula.index')`, assert in the
  top bar's `.workspace-account-scope`):
  - `test_a_chair_sees_their_department_and_college`: key `agriculture:soil-science` → `Department of Soil Science · College of Agriculture`.
  - `test_a_department_display_name_is_used`: key `agriculture:agricultural-extension-education` → `Department of Agricultural Extension · College of Agriculture`.
  - `test_a_chair_without_a_department_sees_assigned_programs`: TestCase's default chair → `Department Chair · Assigned programs`.
  - `test_an_unknown_saved_department_falls_back`: key `agriculture:gone` → `Department Chair · Assigned programs`.
  - `test_admin_and_oloi_see_all_departments`: → `Admin · All departments`, `OLOI · All departments`.
- [ ] **Step 2: Run** `artisan test --compact --filter=WorkspaceScopeLabelTest`. Expected: FAIL (no label in the page).
- [ ] **Step 3: Implement** `ProgramManifest::department()` from `inventoryReference()` (departments + colleges) and
  `AccessScope::scopeLabel()`: department found → `name · college_name`; else `can('curricula.view-all')` → role
  (`ADMIN` shown as `Admin`) `· All departments`; else `can('curricula.view-assigned')` →
  `Department Chair · Assigned programs`; else null.

### Task 2: Top bar line and styles

**Files:**
- Modify: `resources/views/components/curriculum/workspace.blade.php:118-130`
- Modify: `resources/css/app.css:562-564`, `:756-758`
- Modify: `docs/design-reference.md`

- [ ] **Step 1:** Wrap the name in `.workspace-account-text`; add `<span class="workspace-account-scope" title="…">`
  when `scopeLabel()` is not null.
- [ ] **Step 2:** CSS: `.workspace-account-text` stacked column, `min-width: 0`; `.workspace-account-scope` 0.8125rem
  muted; in the existing narrow-screen block (below 48rem), at most two lines (`line-clamp: 2`) and a max width.
- [ ] **Step 3: Run** `WorkspaceScopeLabelTest` and `LocalRoleBannerTest`. Expected: PASS. Then `npm run build`.
- [ ] **Step 4:** Check the explorer in the browser at 1440px and 375px as Chair and Admin; no sideways scroll.
- [ ] **Step 5:** Full `artisan test --compact`; add a "November 24 department in the top bar" section to
  `docs/design-reference.md`.
