# CLSU design reference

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
