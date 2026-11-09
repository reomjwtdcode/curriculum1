# CLSU design reference

## Downloadable checklist format

Latest user direction: place the program name and recorded major above the first table, remove the program footer and page numbers, and omit the closing metadata/total/explanation notes. Preserve semester total rows and the reference table layout. This supersedes the footer details below.

The user's November 9 screenshots define the PDF export format: compact black-and-white bordered tables, centered year/semester bands, a two-row header grouping Lec/Lab beneath No. of Units, aligned Total rows, separate elective/specialization tables and program-name/page-number footers. Ignore yellow source highlights. This print-specific direction supersedes the initial green PDF styling; web brand tokens and screen tables are unchanged.

## Checklist table consistency

Read-only semester and elective checklist tables share fixed column proportions: code 13%, each unit column 9%, prerequisites 18%, and source 10% when present. The descriptive title receives the remaining width. Headers and values use 14px type and consistent padding; units align centrally and other text aligns left/top. Long text wraps, and narrow screens scroll the table locally at a 64rem minimum width. Inline source whitespace remains preserved, including blank/dash values and original capitalization. Other catalog/history tables are unaffected.

## Revision drafts alignment

Drafts reuse the shared request heading, yellow underline and authorized saved-proposal count. Saved proposals use the common white-content/pale-green-action record layout. For users permitted to revise approved curricula, an empty proposal list now explains how to begin and links to approved curricula. A supporting panel explains preservation of the approved version. It stacks below the main empty-state content on smaller screens. Creation permissions and the Chair's existing unfinished-progress section remain intact.

## Program requests alignment

Program requests reuses the approval listing's open heading, yellow accent, scoped result count and responsive content/action split through shared `request-list-*` and `request-record*` styles. The count comes from the authorized paginator, including all pages. Requester and updated date are separated into labelled metadata, while status and Open request occupy the pale-green action area. New program remains permission-controlled. No request transitions, data, pagination or access rules changed.

## Approval workspace emphasis

The shared approval/status page adopts the open heading and short yellow underline. Its existing filtered result count is emphasized in a pale-yellow badge; it is not an unfiltered backlog metric. Filters use a pale-green toolbar with branded native dropdowns. Record content and history occupy a white area, with status and the existing review/view action grouped on a pale-green surface. At 1280px the action area becomes a 256px right column; below that it stacks beneath the content. Original status labels, remarks, counts, links and permission checks remain intact.

## Test-role dropdown

The local role-preview select opts into `branded-select`: a rounded white option menu, 44px option targets, pale green selected state with the native checkmark, and Green Cobra hover/keyboard focus. It uses CSS `appearance: base-select` as progressive enhancement; unsupported browsers keep the native select. Selection, keyboard handling and form submission remain browser-owned. This is scoped to the test-role control and does not change the searchable catalog lists.

## November 9 actual CAIS portal reference

The catalog introduction uses an open heading treatment after the user rejected the pale-green box. A responsive 30?40px Green Cobra title and short CLSU-yellow underline provide emphasis, while muted supporting copy and tight spacing retain the host portal's restraint. This is scoped to `catalog-introduction`; there is no enclosing panel or animation.

The user supplied a screenshot of the actual host CAIS portal and confirmed that screenshots are the available reference. The shared curriculum shell now follows its flush white rail, profile panel, full-width header, green headings, pale green navigation, yellow selection marker, near-white canvas and lightly elevated work panels. CLSU brand swatches remain unchanged. Solid primary actions and restrained corners replace the prior floating/gradient treatment. Exact host font and spacing remain approximations. Shared Blade/CSS changes retain all curriculum actions, permissions and mobile navigation behavior.

## October 28 Gradient and yellow-highlight refinement

The user requested softer gradients and more visible CLSU yellow. Primary buttons now use a near-flat Green Cobra gradient, with a solid hover state; the first catalog summary uses a pale green tint and dark text. Pale yellow identifies current navigation and the selected tab, yellow marks entry-section numbers, and semester total badges use a yellow tint. Existing review/status colors retain their labels and meanings. Shared CSS variables derive these treatments from the existing CLSU tokens. Layout, motion, JavaScript and workflows are unchanged by this color refinement. Earlier descriptions of the stronger dark-to-bright action/summary gradient are superseded. Production CSS rebuilt successfully (10.12 KB gzip); calculated foreground/background contrast for the changed treatments is at least 5.40:1. The CSS detector reported no primary findings. These are source/build checks; the outstanding browser visual review is unchanged.


## October 28 shared workspace redesign

The user requested a whole-module restyle inspired by the supplied Donezo dashboard and confirmed a persistent shared sidebar across the catalog, entry, drafts and review. The implementation uses a pale sage workspace, rounded white work panels, compact system typography and controlled green gradients while retaining the supplied CLSU palette and existing logo. This section supersedes earlier visual layout notes where they differ; earlier workflow and source-preservation commitments still apply.

`resources/views/components/curriculum-workspace.blade.php` provides the common navigation rail, account bar, current-page state and skip link. It is used directly by the catalog and through `resources/views/index.blade.php` by entry, drafts, approval/status, program requests and access screens. Navigation visibility continues to use existing permissions; revision editors select Revision drafts/Drafts as their current destination. The local role-preview screen remains outside the task workspace.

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

Typography, logos, page structure, and other design requirements will be defined when the user provides application details.
# Checklist spacing correction

Checklist title and prerequisite cells preserve source whitespace only inside inline value spans. Do not apply `whitespace-pre-wrap` to the enclosing cells: it renders Blade indentation and template newlines as visible padding and extra row height. Source text remains unchanged.

Curriculum comparison follows the same inline-value whitespace rule. Compact expandable subject cards show both titles, units, and year/semester placements before expansion. Results group by reference placement (comparison placement for added subjects), with semester jump links and a separate ambiguous-matching group. Semester 3 displays as Mid Year/Summer. Full field comparisons remain available inside each card.


Semester totals use a compact green-tinted badge in the bottom-right footer of editor semester cards and read-only checklist cards, with an inline ?Total units? label and number. Collapsed editor cards keep their subject counts in the header; totals appear when expanded. Subject counts and unfinished warnings remain separate secondary text. Elective groups display ?Not counted? instead of a misleading unit total.
