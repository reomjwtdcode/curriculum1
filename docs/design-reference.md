# CLSU design reference

## December 7 checklist table in the subject editor

In the Subjects step of Manual entry, Import and Edit draft, each semester card shows its subjects in the read-only
checklist table (`catalog-table checklist-table`, the same column widths), flush in the card, plus a 6.5rem Edit
column (`checklist-edit-column`) with a secondary **Edit** button per row. The Edit header is screen-reader only. The
Edit cell and its header are sticky at the right edge, so on narrow screens the table scrolls sideways (64rem minimum)
while Edit stays reachable. A blank code or title shows a muted "No code" / "No title"; elective slots keep the small
"Elective slot" line, and an unfinished subject shows a brown "Unfinished" line under its title. Semesters take one
full row each. Subject fields appear only in the pop-up editor (`.subject-dialog`), which keeps the container-query
field layout. This replaces the two-to-a-row semesters (November 19) and the course-row summary with its Edit chip.

## November 26 sign-in pages

The Sign in (`/login`) and Change password (`/account/password`) pages share one frame,
`<x-curriculum.sign-in-frame>`: a single white card, at most 30rem wide, centered on the page. Its header strip uses
the sidebar's deep green gradient with a 3px CLSU-gold bottom edge, and holds the CLSU logo (white disc, gold ring),
**CAIS** and "Curriculum Management". The body holds the Cobra-green title, an optional description, the page's alerts
and form, and a footer line above a thin rule (the "Forgot your password?" note, or Back to the module / Sign out).
Labels, fields (48px) and the full-width button are a step larger than workspace forms, since this is the first
screen people see. Under the card: "Central Luzon State University" in small muted text (the dashed "Local
development only" sample-role box was removed with the role switcher on Dec 9, 2026). Below 30rem
the card fills the width and sits near the top so the phone keyboard doesn't cover it. Only existing colour, radius
and shadow tokens are used.

The first version that day was a split screen (a green brand panel on the left two fifths, the form on the right).
The user rejected it for its empty space; they picked this card layout from a mockup over a variant with a green
band across the top of the page. Checked in a browser on Nov 26 at 1440px and 375px (login, signed-out message,
Change password): nothing scrolls sideways, no console errors.

## November 24 department in the top bar

The top bar names the department the signed-in user works as, in a 13px muted line under their name
(`.workspace-account-scope`, text from `AccessScope::scopeLabel()`):

- A chair with a department (set in Manage access): `Department of Information Technology · College of Engineering`
  (the department's display name, then its college).
- Admin or OLOI: `Admin · All departments`, `OLOI · All departments`.
- A chair with an explicit program list, or whose department is no longer in the program list:
  `Department Chair · Assigned programs`.

It is on every page that uses the shared workspace. From 48rem it is one line up to 30rem wide, then wraps. Below
48rem the name is hidden as before, but the department line stays, cut to two lines (10rem wide) with the full text
on hover. Checked in a browser on Nov 24 at 1440px (Chair and Admin) and 375px (Chair): the bar stays 64px tall
and nothing scrolls sideways. Test: `tests/Feature/WorkspaceScopeLabelTest.php`.

## November 23 owning department panel (removed December 8, 2026, with program requests)

A program request page has an **Owning department** panel (a `panel`, between the program details and the review
actions). Admin sees a select of the request's college's departments ("Choose a department") and **Save department**.
Everyone else sees the department's name, or "No department yet". A muted help line explains that the department's
chairs can create curricula once the program is approved. On an approved request, the status line names that
department in green; with no department it says, in brown, that Admin must set one.

## November 22 browser check and fixes

Checked in headless Chrome at 1440px and 375px (Admin and Chair, local role preview): the Curricula pagination, the opened curriculum, the entry stepper and the live preview. No console errors, failed requests or sideways page scroll. Three fixes followed:

- **Entry bottom bar on short steps:** the bar stays right under a short step's content (buttons next to the form, not at the bottom of an empty window). Its thin top line and upward shadow now show only while it floats over a long step's content; on a short step, or at the end of a long one, it is a plain row of buttons. `stepper.js` sets `data-floating` on `.entry-step-footer` by watching a marker right after the bar (`[data-step-footer-end]`); without the script the line and shadow always show.
- **"Not set" for a missing effective year:** the Curricula list and the Subjects tab said "Not mapped" while the opened curriculum said "Effective year not set". Both now say "Not set" (also for a blank year).
- **Local role preview banner:** names the role ("Local role preview: Department Chair") instead of the sample user's name, which already began with "Local preview:".

## November 22 curricula list pages

The Curricula tab's records table shows 20 curricula per page. The numbered pagination bar (the same one used by Subjects and Approval Status) sits inside the catalog card, between the table and the version-scope footer note, in its own strip (`.catalog-card-pagination`: the card's padding and a thin top border). It appears only when there is more than one page. The "N records" count next to the heading still counts every match. Checked in a browser on Nov 22 (desktop and phone): page 2 loads in place, and opening a curriculum then "All curricula" returns to the same page.

## November 19 entry stepper

The entry pages show one step at a time, so there is less on screen. The existing `.entry-steps` strip is now the step bar: five equal buttons, with numbers only on phones and numbers plus names from 48rem. The current step has the soft green background and a CLSU-yellow number. Locked steps are faded and can't be clicked. Each step ends with **Save unfinished draft** on the left and **Back / Next** on the right (`.entry-step-footer`). Step 5 keeps the review checkbox and the submit button. Every step sits the same distance under the step bar. A locked Next has a short brown note under it saying what is missing. The Save / Back / Next bar is pinned to the bottom of the screen on every screen size while the step is longer than the screen, with the page background, a thin top border and an upward shadow; on a short step it sits right under the content, and since November 22 the line and shadow show only while it floats. On phones its button reads "Save draft", so the bar stays one row. From 40rem up, the step bar is also pinned, under the workspace bar. The subject toolbar, the live preview and jump targets move down to sit below it. Back / Next scroll to the top of the new step only when that top is out of view.

(Superseded on December 7, 2026: semesters take one full row each, as a checklist table; see above.) In the Subjects step, a year's semesters sit two to a row from 1024px wide on Manual entry and Import, matching Edit draft. Mid Year/Summer goes on the next row, and **+ Add semester** spans the full width below. The inline subject editor lays out its fields by its own card's width, using Tailwind container queries (`@container`): one per row in a narrow card, two from 28rem, three from 48rem.

The live preview beside Program components and the Curriculum map now takes half the row instead of 40%. Editor pages (no fixed sidebar) can grow to 120rem instead of 90rem. The preview pane scrolls only vertically, so wide tables have one sideways scrollbar, inside the table.

## November 19 menu and close buttons

The white bordered buttons looked out of place, so the top-bar **Menu** button (`.workspace-menu-toggle`) no longer has a border. It uses ink text with a soft green tint on hover and while the drawer is open. The drawer's close button (`.workspace-close`) is now a 44px ✕ icon at the right of the logo row (`.workspace-sidebar-head`). It uses the pale rail text colour, the same white hover tint as the menu links and a gold focus ring. Screen readers still announce it as "Close menu". The drawer's open and close behaviour is unchanged.

## November 18 opened-curriculum hierarchy

From the meeting item "Fix the UI/UX hierarchy (double-check)". The opened curriculum now reads, top to bottom:
header → **Review and approval** (the next step for every role) → **Admin tools** (Admin only) → Curriculum overview →
source notes and review checks → program components → curriculum map → semesters → elective options.

- **Header actions by importance:** Edit curriculum (primary), Compare, Change log, then the two downloads with the OAD
  status line under them. Since December 2, 2026 the actions after Edit are tinted, each with an icon: Compare and
  Change log use soft green (`.button-view`), and the downloads (including Download for CHED submission) use soft gold
  with a darker gold icon (`.button-download`). The colors are the `--color-view-*` and `--color-download-*` tokens in
  `app.css`. Edit curriculum stays the only solid green button. Brighter CLSU yellow and solid fills were tried first
  and judged too vibrant. "Active curriculum for this program" is a filled green badge beside the status and version
  badges, not loose text between panels.
- **Admin tools panel:** OAD details, Set or reset version number, and Delete curriculum moved out of the header card
  into one panel with an h3 heading; each tool is still its own disclosure.
- **Headings:** the page title is h2 and each panel h3. Inside Review and approval, its notices ("A proposal is in
  progress", "Viewing an earlier version", "Corrections must be saved before resubmission") and OLOI remarks are h4.
  The `<x-curriculum.remarks>` component takes `heading-tag="h4"` there and keeps h3 elsewhere.
- **Overview card:** the totals note sits under the totals; the department list has its own "Program departments"
  heading, separated by a rule.
- **Separators:** "12 subjects · Some units missing" and "Major / Specialization: … · …" use a middle dot. The question
  mark there was a typo from Oct 21, 2026 (it also showed in the Program of Study PDF's elective headings).
- Test: `tests/Feature/CurriculumPageLayoutTest.php`. Checked in a browser on Nov 22 (Admin and Chair, desktop and
  phone): the panels appear in this order with these heading levels, and nothing scrolls sideways.

## November 17 redesign foundation

The CLSU swatches below are unchanged. `resources/css/app.css` adds derived status roles (`success`, `warning`, `danger` = `#9A3412`, each with a soft background, plus disabled fill/text), one radius scale (badge 6px, control 10px, panel 12px, dialog 16px) and three elevations (panel, raised, dialog). The font is self-hosted Public Sans; the smallest text step is 13px. All single-value dropdowns share one Cobra chevron, and disabled controls/buttons are grey with a dashed edge, distinct from read-only fields. Yellow and Gold are used as markers and highlights rather than large fills. Details and the phased plan are in `DESIGN.md`.

Phase 2 replaced the 92px header (uppercase module title) and the sidebar profile card with a sticky 64px breadcrumb bar, moved Manage access into the main sidebar list, and gave all workspace pages one `<x-ui.layout.page-header>` (yellow-underlined title, description, count pill, actions). Status badges, success/error alerts and inline links (`.text-link`) now use the shared tokens. Redundant "Back to curricula" links were removed.

Phase 3 turned the curriculum explorer list into a records table (stacked cards below 1024px), made the Approved / For approval / All summary cards quick status filters, reduced the routine catalog message to a single muted line, collapsed the filter panel behind a Filters (n) button on phones (desktop keeps the November 16 two-row hierarchy) and moved Delete curriculum out of the list to the detail page only.

## Admin review controls

Review and approval includes Admin-only confirmation disclosures for Delete remark (beside each remark) and Remove approval/status (below the review section). Reset explicitly names Draft and explains deactivation and approval-date clearing. Each form requires a confirmation checkbox and uses existing brand controls. Review errors are shown in the review section; catalog filters and the current record are retained on return. These controls do not add content editing or approval privileges.

## November 16 catalog filter hierarchy

The first filter row is College, Program department, then Program. College is visible on desktop as well as mobile. Status, effective year, versions and sort follow in a second row; these controls no longer require opening More filters. Smaller screens stack the same reading order. The subject catalog retains its distinct Subject department label. Existing college-dependent option validation and clearing behavior remain unchanged.

## November 16 Admin controls

Admin curriculum details reuse the existing branded native controls and confirmation disclosure: Set version / Reset to V1 appears in a labelled disclosure with inline validation, and Delete curriculum offers selected versions or all versions with retained-source wording. Proposal rows say Proposal rather than showing a blank version. Admin has no edit button or draft navigation. The initial catalog includes all versions and statuses. The existing brand tokens and responsive wrapping are retained.

Curriculum-map tables start with one header row containing Subjects and grouped outcome-section titles. The separate initial a/b/c code row is removed; codes appear on main heading rows only, in both web and print tables.

The map's single/bulk add actions show one inline, politely announced confirmation with the subject title/count and destination. Filter and subject selection reset after success, focus returns to the filter, and the destination remains selected. Main table heading rows repeat the outcome codes in centered columns; subheadings retain a single full-width title. The editor, saved view and PDF follow the same heading distinction.

The November 11 curriculum-map refinement uses scoped `map-field-row`/`map-field` grids with shared label/control/error tracks. Desktop field pairs use an 11rem label/code column and a flexible title/meaning column; legend removal controls align to the input track. Mobile stacks the fields and subject-add actions. Four numbered setup sections and contextual guidance explain the next action and disabled choices. The selected-subject action requires a heading and selected course, while bulk addition names its count. Existing CLSU tokens, data and PDF presentation remain authoritative.

The curriculum-map editor extends the existing academic workspace with optional number/heading fields, user-defined legend rows, heading/subheading controls and a searchable subject picker. Mapping cells use native selects whose choices come only from that legend. An arrangement disclosure keeps the course-assignment controls available without burying the matrix; the editable grid pages at 20 subjects. Scoped `curriculum-map-*` styles use existing CLSU tokens, a locally scrolling region, sticky grouped headers and sticky subject-title cells. The saved map uses the same grouping and registered symbols; print uses a compact monochrome table between outcome relationships and Program of Study. No new palette or dependency is introduced. Browser visual review remains open because Windows Computer Use could not verify the URL; PDF output has separate rendered evidence.

*(Superseded for the Program of Study on Nov 24, 2026: see "Program of Study templates (November 24, 2026)" below.)* PDF output uses the supplied BSIT document as its print reference: A4 document margins, indented numbered PEOs, justified outcome paragraphs with hanging code labels, italic subsection headings, and compact black-and-white relationship tables followed by Program of Study. Body/matrix/checklist text uses the existing embedded DejaVu Sans at 10/9/8pt. Matrix and checklist sections begin on fresh pages when preceding components exist; headers repeat on continuation pages. The earlier no-footer/no-page-number decision remains. These are print-only rules; web colors and controls are unchanged. See `MD/23_Approved_PDF_Downloads.md`.

The PEO section uses the same responsive number-and-heading field pair as outcome sections: a compact number column and flexible Section heading field, stacked on narrow screens. Both use shared label/control/error styles. The saved catalog/PDF heading combines the user's number and text.

The Program Educational Objectives editor includes an optional Section number field (for example, 3.1), reusing the shared label/control/error styles and matching outcome-section numbering. The catalog and PDF prepend the saved number to the existing PEO heading; objective labels and matrix columns remain PEO 1, PEO 2, etc.

## Semester editor actions

Semester Add subject / Add elective slot actions share a wrapping flex group with a 12px gap and the existing primary/secondary button styles. Both controls stay in normal document flow; the former single-button sticky/shadow override is removed. At narrow viewports the buttons occupy separate full-width rows; larger layouts retain natural button widths and wrap when a semester panel is narrow. The group remains below the course rows, above semester totals.

(Superseded on December 7, 2026: subjects are table rows with an Edit button that opens the pop-up; see above.) The course row's Edit affordance uses the shared secondary-control appearance rather than underlined link text. Identity and units/Edit form two aligned groups; at narrow viewports the action group sits beneath the course identity. The enclosing native summary remains the single mouse/keyboard action, retaining the existing disclosure or revision-dialog behavior; no nested button is added. Unit labels stay unbroken, titles can wrap, and the summary has an explicit CLSU focus outline. Existing add/edit handlers and checklist data are unchanged.

## Program outcomes entry and review

The Program Components editor extends the existing manual/PDF entry form between curriculum details and subjects. One panel contains PEO definitions, user-defined outcome sections/statements, then relationship tables. New forms have no preset groups. Add outcome section creates editable heading/optional-number fields; Move up/down and Remove section control the list. Each table follows the section's heading/order and outcomes, and its checkbox columns follow the actual PEO list. The Outcome statement column displays the entered statement as wrapping read-only text and updates immediately as it is edited above; only the relationship checkboxes are editable in the matrix. PEO descriptions and optional introductions use multiline fields; all controls reuse the shared button vocabulary. Fields stack on narrow screens; matrices scroll within labelled, keyboard-focusable regions. Entry-section shortcuts cover details, components, curriculum map, subjects and review. Selecting another program preserves user-entered section titles instead of substituting an ITE/program-specific heading.

Read-only components appear before the semester checklist: PEOs, grouped statements, then matrices with explicit checkmarks and accessible relationship text. The PDF follows the same order using compact monochrome tables. More than six PEOs continue in labelled column groups to remain readable on A4. Missing historical statements or objectives have explicit screen messages; no wording is inferred. No new palette, fonts, component system, runtime library or animation is introduced; existing CLSU tokens and controls remain authoritative. Browser visual acceptance for this extension remains open because Computer Use could not verify the browser URL.

## Downloadable checklist format

Latest user direction: place the program name and recorded major above the first table, remove the program footer and page numbers, and omit the closing metadata/total/explanation notes. Preserve semester total rows and the reference table layout. This supersedes the footer details below.

The user's November 9 screenshots define the PDF export format: compact black-and-white bordered tables, centered year/semester bands, a two-row header grouping Lec/Lab beneath No. of Units, aligned Total rows, separate elective/specialization tables and program-name/page-number footers. Ignore yellow source highlights. This print-specific direction supersedes the initial green PDF styling; web brand tokens and screen tables are unchanged.

## Checklist table consistency

Read-only semester and elective checklist tables share fixed column proportions: code 13%, each unit column 9%, prerequisites 18%, and source 10% when present. The descriptive title receives the remaining width. Headers and values use 14px type and consistent padding; units align centrally and other text aligns left/top. Long text wraps, and narrow screens scroll the table locally at a 64rem minimum width. Inline source whitespace remains preserved, including blank/dash values and original capitalization. Other catalog/history tables are unaffected.

## Revision drafts alignment

Drafts reuse the shared request heading, yellow underline and authorized saved-proposal count. Saved proposals use the common white-content/pale-green-action record layout. For users permitted to revise approved curricula, an empty proposal list now explains how to begin and links to approved curricula. A supporting panel explains preservation of the approved version. It stacks below the main empty-state content on smaller screens. Creation permissions and the Chair's existing unfinished-progress section remain intact.

## Program requests alignment (removed December 8, 2026, with program requests)

Program requests reuses the approval listing's open heading, yellow accent, scoped result count and responsive content/action split through shared `request-list-*` and `request-record*` styles. The count comes from the authorized paginator, including all pages. Requester and updated date are separated into labelled metadata, while status and Open request occupy the pale-green action area. New program remains permission-controlled. No request transitions, data, pagination or access rules changed.

## Approval workspace emphasis

The shared approval/status page adopts the open heading and short yellow underline. Its existing filtered result count is emphasized in a pale-yellow badge; it is not an unfiltered backlog metric. Filters use a pale-green toolbar with branded native dropdowns. Record content and history occupy a white area, with status and the existing review/view action grouped on a pale-green surface. At 1280px the action area becomes a 256px right column; below that it stacks beneath the content. Original status labels, remarks, counts, links and permission checks remain intact.

## Test-role dropdown (removed December 9, 2026, with the role switcher; `branded-select` stays in use)

The local role-preview select opts into `branded-select`: a rounded white option menu, 44px option targets, pale green selected state with the native checkmark, and Green Cobra hover/keyboard focus. It uses CSS `appearance: base-select` as progressive enhancement; unsupported browsers keep the native select. Selection, keyboard handling and form submission remain browser-owned. This is scoped to the test-role control and does not change the searchable catalog lists.

## November 9 actual CAIS portal reference

The catalog introduction uses an open heading treatment after the user rejected the pale-green box. A responsive 30?40px Green Cobra title and short CLSU-yellow underline provide emphasis, while muted supporting copy and tight spacing retain the host portal's restraint. This is scoped to `catalog-introduction`; there is no enclosing panel or animation.

The user supplied a screenshot of the actual host CAIS portal and confirmed that screenshots are the available reference. The shared curriculum shell now follows its flush white rail, profile panel, full-width header, green headings, pale green navigation, yellow selection marker, near-white canvas and lightly elevated work panels. CLSU brand swatches remain unchanged. Solid primary actions and restrained corners replace the prior floating/gradient treatment. Exact host font and spacing remain approximations. Shared Blade/CSS changes retain all curriculum actions, permissions and mobile navigation behavior.

## October 28 Gradient and yellow-highlight refinement

The user requested softer gradients and more visible CLSU yellow. Primary buttons now use a near-flat Green Cobra gradient, with a solid hover state; the first catalog summary uses a pale green tint and dark text. Pale yellow identifies current navigation and the selected tab, yellow marks entry-section numbers, and semester total badges use a yellow tint. Existing review/status colors retain their labels and meanings. Shared CSS variables derive these treatments from the existing CLSU tokens. Layout, motion, JavaScript and workflows are unchanged by this color refinement. Earlier descriptions of the stronger dark-to-bright action/summary gradient are superseded. Production CSS rebuilt successfully (10.12 KB gzip); calculated foreground/background contrast for the changed treatments is at least 5.40:1. The CSS detector reported no primary findings. These are source/build checks; the outstanding browser visual review is unchanged.


## October 28 shared workspace redesign

The user requested a whole-module restyle inspired by the supplied Donezo dashboard and confirmed a persistent shared sidebar across the catalog, entry, drafts and review. The implementation uses a pale sage workspace, rounded white work panels, compact system typography and controlled green gradients while retaining the supplied CLSU palette and existing logo. This section supersedes earlier visual layout notes where they differ; earlier workflow and source-preservation commitments still apply.

`resources/views/components/curriculum/workspace.blade.php` provides the common navigation rail, account bar, current-page state and skip link. It is used directly by the catalog and through `resources/views/index.blade.php` by entry, drafts, approval/status and access screens (program requests until December 8, 2026). Navigation visibility continues to use existing permissions; revision editors select Revision drafts/Drafts as their current destination. The local role-preview screen remains outside the task workspace.

At 1024px and above, the rail occupies 248px, sits 16px from the viewport edge and has its own scrolling area. Narrower screens use the existing modal drawer with focus containment, Escape/backdrop dismissal, background inertness, scroll locking and focus restoration. Catalog college filters remain separate from page links. Catalog summaries show only the currently authorized catalog scope; they are contextual counts, not a new analytics or reporting workflow.

The shared rules now recorded in `DESIGN.md` and `.impeccable/design.json` are 16px panels, 12px input/navigation corners, pill primary/secondary actions and at least 44px shared control targets. Main page headings use 30px type (26px below 768px), record headings 18px, labels/compact content 14px and summary values 32px. Panels remain bordered without shadows; existing dialogs and sticky editor tools retain their separate elevation. Primary actions and the first summary panel use the shared deep-green-to-CLSU-green gradient. Source values, status labels, permissions, filter/comparison rules, review actions and persistence are unchanged by the restyle.

`resources/css/app.css` owns the new semantic workspace colors (`workspace-ground`, `workspace-rail`, `workspace-line`, `workspace-soft`, `action-deep`), radius variables and 180ms motion settings. Selected navigation, tabs, buttons and disclosures provide short state feedback. Reduced-motion disables workspace transitions and press shifts; there is no page entrance animation. Vite still builds CSS only. `public/js/app.js` lazily reuses `public/js/shared/sidebar.js` for wrapped screens; the catalog retains sidebar initialization through its explorer lifecycle. No raster assets were generated; `public/images/clsu-logo-green.png` is retained.

Verification evidence: the earlier full PHP suite passed 130 tests with 2 skipped and 2,881 assertions after the shell changes. The later affected PHP run passed 34 tests with 615 assertions; the navigation regression in `CurriculumScriptsTest` passed 2 tests with 64 assertions. All 42 JavaScript tests passed. Production CSS build, Blade compilation and Pint checks passed. These automated checks do not establish rendered usability or accessibility.

Visual acceptance is **open**. Browser access to the local host was unavailable, and the native-browser attempt was halted because its current URL could not be verified. No desktop/mobile screenshots were captured. The finish review returned **recapture** because `.impeccable/review/desktop.png` (1440px) and `.impeccable/review/mobile.png` (390px) are missing. The source detector reported no primary findings, with advisories for existing dialog colors/radii and the new type scale; this documentation records the scale and leaves legacy dialog exceptions unpromoted. This is implemented code awaiting rendered review, not a passed visual review or accessibility audit.

## October 27 interface refinement

The follow-up layout pass replaces the catalog card grid with a responsive record list and reduces the default filter surface to program, status and sorting. More filters holds college, department, year and versions and expands for active secondary criteria/errors. Counts are quiet inline metadata. Manual entry and PDF review offer section shortcuts; elective explanations use progressive disclosure. Status, remarks and the next authorized review action share one workspace. No action handlers, route permissions or persistence logic changed.

Verification for this pass: 21 targeted feature tests passed (317 assertions); production CSS and Blade compilation passed. The refreshed catalog was inspected in Chrome at the available window width. Full phone-width and editor/review interaction testing remains pending.

`DESIGN.md` records the shared interface rules. The supplied brand swatches remain unchanged. `resources/css/app.css` adds semantic ink, muted text and control-border tokens for readable content, supporting text and field boundaries. Shared labels are 14px, controls/buttons are at least 44px tall, and panels use a border without a shadow. Read-only, disabled, invalid and keyboard-focus states are explicit. Year groups and subject rows use less nested framing; semester surfaces and bottom-right totals remain intact. Redundant decorative heading labels and the page entrance animation were removed. Blade and JavaScript-generated UI use the same semantic text tokens.

Validation: production CSS build and Blade compilation passed. Chrome rendered the updated local role-preview form and catalog at the available approximately 960px-wide window. Full editor interaction and phone-width visual verification remain pending; this is not a full accessibility audit.

The user supplied the CLSU colors reference image on October 6, 2026 and requested that it guide all future design work in this project. The values below are transcribed from the HEX labels in that image.

## Main colors

| Reference name | HEX | Tailwind color token |
| --- | --- | --- |
| CLSU Green | `#009639` | `clsu-green` |
| CLSU Yellow | `#FFD700` | `clsu-yellow` |
| Green Cobra | `#1E6031` | `cobra-green` |
| Gold | `#E0A70D` | `clsu-gold` |

## Highlight colors

The highlight swatches are unnamed in the image. These descriptive token names identify them for implementation.

| Swatch | HEX | Tailwind color token |
| --- | --- | --- |
| Brown | `#633300` | `brand-brown` |
| Orange | `#E0680D` | `brand-orange` |
| Amber | `#E08E0D` | `brand-amber` |
| Olive green | `#567F13` | `brand-olive` |
| Yellow green | `#E0DA0D` | `brand-lime` |
| Gray | `#6A6A6A` | `brand-gray` |

## Application

- Treat CLSU Green and CLSU Yellow as the main brand colors, with Green Cobra and Gold as supporting colors.
- Use highlight colors for accents where appropriate.
- Use shared tokens instead of repeating HEX values in components. For example: `bg-clsu-green`, `text-cobra-green`, and `border-clsu-gold`.
- Choose foreground and background combinations with readable contrast, especially on yellow and gold surfaces.

# Checklist spacing correction

## Generated PDF page frame (November 15, 2026)

*(Title block and footer superseded on Nov 24, 2026: see the next section. The letterhead rule below still applies.)* The first-page title block is centered beneath the letterhead: bold italic Office of the Vice President for Academic Affairs, bold Program of Study for CHED Notation, regular program/major name, and the recorded effective academic year. Keep the larger gap between the office line and document title shown in the user's reference. Omit the year line when unknown.

Use the letterhead from the user-supplied `Header and Footer.docx`, extracted unchanged as `public/images/clsu-pdf-letterhead.jpeg`. Repeat it on every generated PDF page, retaining its image proportions and original colors. The right-aligned footer uses the saved program/major and effective academic year; omit unknown years and never print the template placeholders. Long footer text wraps with reserved space. The existing A4 body layout remains, with extra top/bottom margins for the page frame. Page numbers remain omitted. See `MD/23_Approved_PDF_Downloads.md`.

## Program of Study templates (November 24, 2026)

Both Program of Study versions (For Submission to CHED, Final Version) follow the user's CLSU templates exactly. The letterhead stays as above. Libre Franklin replaces DejaVu Sans throughout: `OFFICE OF THE VICE PRESIDENT FOR ACADEMIC AFFAIRS` 12pt regular capitals; `PROGRAM OF STUDY FOR`, the program and `MAJOR IN …` 14pt bold capitals; `BOR Res. No.` and `Effective AY` 11pt; on the Final Version only, the italic 10pt "Contents Duly Noted by the Commission on Higher Education (CHED) on MM-DD-YYYY," line. Missing values print the template's blanks (`__ - __`, `__________`). Tables are 10pt with bold year/semester band rows, a Total row and a full-width NOTE row per semester, then one ELECTIVE COURSES table. Column widths (16/32/8/8/9/27 %) were measured so catalogue codes such as `ITELEC 4111` and the "No. of Units" header stay on one line. The footer now prints the form code on the left and **Page X of Y** on the right; the program/major/year footer and the "no page numbers" rule are retired. The program components and curriculum map are not printed. See `MD/23_Approved_PDF_Downloads.md`.

## Checklist cell spacing

Checklist title and prerequisite cells preserve source whitespace only inside inline value spans. Do not apply `whitespace-pre-wrap` to the enclosing cells: it renders Blade indentation and template newlines as visible padding and extra row height. Source text remains unchanged.

Curriculum comparison follows the same inline-value whitespace rule. Compact expandable subject cards show both titles, units, and year/semester placements before expansion. Results group by reference placement (comparison placement for added subjects), with semester jump links and a separate ambiguous-matching group. Semester 3 displays as Mid Year/Summer. Full field comparisons remain available inside each card.


Semester totals use a compact green-tinted badge in the bottom-right footer of editor semester cards and read-only checklist cards, with an inline ?Total units? label and number. Collapsed editor cards keep their subject counts in the header; totals appear when expanded. Subject counts and unfinished warnings remain separate secondary text. Elective groups display ?Not counted? instead of a misleading unit total.
