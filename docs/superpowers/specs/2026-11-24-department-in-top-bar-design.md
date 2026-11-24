# Department in the top bar: design

Date: 2026-11-24
Status: approved by the user on 2026-11-24

## Why

The top bar shows only the signed-in user's name. A Department Chair cannot tell which department they are working
for, and so cannot tell why the explorer shows some programs and not others. The user wants every curriculum page to
say which department the user is signed in as.

## Goals

- Every page in the shared workspace (`<x-curriculum.workspace>`) shows a second, smaller muted line under the
  user's name in the top bar:
  - Chair with a department (`users.curriculum_department_key`): `Department of Soil Science · College of Agriculture`.
  - Admin or OLOI (see all departments): `Admin · All departments`, `OLOI · All departments`.
  - Chair with no department (an older explicit program list): `Department Chair · Assigned programs`.
- On phones (below 48rem) the name stays hidden, as it is now. The department line stays visible, cut to two lines
  (one line was too short to read: "Department of Inf…"), and hovering shows the full text.

## Non-goals

- No change to who sees what. The label only describes what `AccessScope` already decides.
- No new place to change the department (Manage access stays the only one).
- The local role preview screen (`/local/roles`) is outside the workspace and is not changed.

## Approaches

1. **Top bar, under the name (picked).** The top bar is on every page, including editor pages, and is where users
   look for "who am I".
2. **Sidebar, under the logo.** Rejected: on editor pages and phones the sidebar is a pop-out menu, so the department
   would be hidden most of the time.
3. **Explorer page header only.** Rejected: the user wants it on every page.

## Design

- `ProgramManifest::department(string $id): ?array`: the department's `name` and its `college_name`, read from the
  program list file only (no database query). Null for an unknown key.
- `AccessScope::scopeLabel(?User $user): ?string`: the text of the line, by the rules above. A chair whose saved
  department is no longer in the list falls back to "Department Chair · Assigned programs". A user with no module
  role or permission gets null and no line.
- `workspace.blade.php`: name and label stacked in `.workspace-account-text`; label in `.workspace-account-scope`
  with a `title` holding the full text.
- `app.css`: label 13px muted, up to 30rem wide; below 48rem at most two lines, 10rem wide.
- Tests: `tests/Feature/WorkspaceScopeLabelTest.php` (chair with department, chair without, Admin, OLOI).
- Docs: `docs/design-reference.md`.
