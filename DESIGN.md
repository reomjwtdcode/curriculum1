---
name: CAIS Curriculum Management
description: A soft CLSU academic workspace for curriculum preparation and review.
colors:
  clsu-green: "#009639"
  clsu-yellow: "#ffd700"
  cobra-green: "#1e6031"
  clsu-gold: "#e0a70d"
  brand-brown: "#633300"
  brand-orange: "#e0680d"
  ink: "#26352d"
  muted: "#59645d"
  control-border: "#87958b"
  workspace-ground: "#f4f6f2"
  workspace-rail: "#ffffff"
  workspace-line: "#e1e5dd"
  workspace-soft: "#eef4ef"
  action-deep: "#144b2c"
  rail: "#123b26"
  rail-deep: "#0d2d1c"
  rail-text: "#cfe0d4"
  rail-muted: "#a9c2b1"
  table-head: "#f8faf6"
  surface: "#ffffff"
  success: "#1e6031"
  success-soft: "#e7f3eb"
  warning: "#633300"
  warning-soft: "#fff6cc"
  danger: "#9a3412"
  danger-soft: "#fdf0ea"
  disabled-fill: "#eef1ef"
  disabled-text: "#6b766f"
typography:
  headline:
    fontFamily: "Public Sans Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.875rem"
    fontWeight: 650
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "Public Sans Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: "1.75rem"
  body:
    fontFamily: "Public Sans Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "Public Sans Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
  metric:
    fontFamily: "Public Sans Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: "-0.025em"
rounded:
  control: "10px"
  badge: "6px"
  panel: "12px"
  card: "14px"
  dialog: "16px"
  pill: "9999px"
spacing:
  compact: "8px"
  field: "16px"
  section: "24px"
components:
  button-primary:
    backgroundColor: "{colors.cobra-green}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "10px 20px"
  button-text:
    textColor: "{colors.cobra-green}"
    rounded: "8px"
    padding: "6px 10px"
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "10px 20px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "10px 12px"
  panel:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.panel}"
  navigation-current:
    backgroundColor: "rgb(255 255 255 / 10%)"
    textColor: "#ffffff"
    rounded: "{rounded.control}"
    padding: "0 0.75rem"
---

# Design System: CAIS Curriculum Management

## November 17 redesign foundation (phase 1)

The user asked for a more usable, more polished interface that keeps the CLSU palette, and chose: a white sidebar (host-portal match), a bundled font, a compact table for the curriculum list, and phases 1–3 first. Phase 1 changes only `resources/css/app.css`; phases 2 (shell) and 3 (curriculum explorer) follow.

- **Font:** Public Sans (variable), self-hosted from `@fontsource-variable/public-sans` and bundled by Vite. This replaces the earlier "no new fonts" rule; no external font request is made.
- **Status tokens:** `success`, `warning`, `danger` (clearer red-brown `#9a3412`), each with a `*-soft` background, plus `disabled-fill`/`disabled-text`. Invalid controls use `danger`. Yellow is reserved for markers (current page, underline, highlights), not large fills.
- **Scales:** radii badge 6px / control 10px / panel 12px / dialog 16px; elevation panel / `--shadow-raised` (sticky tools, menus) / `--shadow-dialog` (dialogs, loading). Dialogs use Ink text instead of slate.
- **Type floor:** `text-xs` is 13px; nothing smaller.
- **Dropdowns:** every single-value `select.control` uses the same Cobra chevron; `branded-select` hides its native picker icon. Listbox selects (`size`/`multiple`) keep native UI.
- **Disabled vs read-only:** disabled controls and buttons are grey with a dashed edge (not a faded primary); read-only stays solid. Primary uses an inset outline so its size does not change.
- **Links:** `.text-link` is the single inline-link style, applied to pages in phase 2.

Verification: production build, 204 PHP tests (2 skipped) and 58 JS tests passed; headless-Chrome screenshots at 1440px and 390px confirmed the font, chevrons and disabled states with no horizontal overflow.

## November 17 shell and page headers (phase 2)

Supersedes the November 9 header/profile description below.

- **Top bar:** a sticky 64px white bar with a breadcrumb (`Curriculum Management / <page>`) and the signed-in avatar and name. Since Nov 24 a 13px muted line under the name says which department the user works as (`Department of … · College of …`, `Admin · All departments`, `OLOI · All departments`, or `Department Chair · Assigned programs`; text from `AccessScope::scopeLabel()`). The uppercase module title and the sidebar profile card are removed (the name appeared three times). Below 48rem the bar is one row: Menu, page name, avatar and the department line (cut to two lines, full text on hover). Sticky tools and anchor targets are offset to clear the bar (subject toolbar `top: 4.5rem`, section anchors `scroll-margin-top: 5.5rem`).
- **Sidebar:** Manage access is a normal link in the main list (ADMIN previously had one link at the top and one at the bottom).
- **Page header:** `<x-ui.layout.page-header>` (`resources/views/components/ui/layout/page-header.blade.php`) gives every wrapped page the same Green Cobra title with the yellow underline, description (72ch max), optional `count`/`count-label` pill, optional `back`/`back-label` link and an `actions` slot. Used by the explorer, approvals/status, drafts, access, manual entry and import (and program requests until December 8, 2026).
- **Navigation:** "Back to curricula" links are removed from pages the sidebar already reaches. Detail pages keep a back link (`back` prop or `.text-link`).
- **Content width:** wrapped pages no longer set their own `max-w-6xl` and padding; `.workspace-content main` caps at 90rem. The program-request detail form keeps `max-w-4xl`.
- **Status badge:** `<x-curriculum.status>` uses `.status-badge-*` classes on the status tokens (smaller 6px-radius badge with dot and label).
- **Alerts:** `.alert` with `.alert-success` / `.alert-danger` for flash and validation messages on the pages above.

## November 17 curriculum explorer (phase 3)

Supersedes the explorer record-list and More-filters notes in **Layout** below.

- **Records table:** `.records-table` in `catalog/curricula.blade.php`. At 64rem+ it is a real table (Program with college/major/record code, Status with Latest/Earlier/Active note, Effective year, Version, Subjects, Last edited, View/Compare). Below 64rem each row stacks into a compact card using `data-label` captions. ADMIN's 27 records went from ~4,500px of cards to ~1,900px. The count reads "1 record" / "n records".
- **Delete** is no longer offered in the list; it remains on the curriculum detail page with the same permission and configuration checks.
- **Summary cards:** Curriculum records / Approved / For approval are buttons (`data-action="filterStatus"`, `aria-pressed`) that set or clear the status filter; the selected card has a Cobra border, pale-green fill and yellow bottom edge. Program entries stays static.
- **Catalog note:** routine catalog messages are one muted line with an info icon (`.catalog-note`); unavailable or testing-only states keep a yellow attention box (`.catalog-note-attention`).
- **Filters:** desktop keeps both rows visible (the November 16 decision). Below 48rem the panel collapses behind a **Filters** button with an active-filter count; the open state survives catalog re-renders (`catalog-page.js`). Without JavaScript the panel stays open.
- **Tabs:** three equal columns that wrap text on phones; natural width from 40rem.

## November 17 pagination and Tailwind sources

- **Cause of the dark pagination:** Tailwind v4 scanned every non-gitignored file, including `.claude/skills` docs, so their example `dark:` classes were generated. Laravel's vendor pagination view uses those classes (and the OS was in dark mode) but its `sm:flex` desktop layout was never generated, so only a dark Previous/Next pair appeared.
- **Fix:** `@import "tailwindcss" source(none);` — only the explicit `@source` paths (`resources/**/*.blade.php`, `resources/**/*.js`, `public/js/**/*.js`) are scanned. Classes must appear in those files to exist. The CSS dropped from 94 KB to 67 KB.
- **Pagination views:** `resources/views/vendor/pagination/numbered.blade.php` and `previous-next.blade.php` are registered as Laravel's default full and simple pagination views in `AppServiceProvider`. Desktop: "Showing a–b of n", numbered 44px links (current page solid Cobra with `aria-current`), "…" gaps, Previous/Next (dashed grey when unavailable). Phones: Previous / Next with "Page x of y". Links remain plain `?page=` URLs.

## November 17 mockup redesign

Supersedes the three "depth and accents" rounds below (hero band, dot grid, glows, tone strips, gradient lines and the sage rail are all removed). The user supplied a Design mockup of the explorer ("CAIS Curriculum Explorer") and chose the deep green rail from it; the spec is `docs/superpowers/specs/2026-11-17-explorer-mockup-design.md`. Flat surfaces, one card for filters and results, no decoration.

- **Rail:** deep green (`rail` → `rail-deep` gradient), pale green links (`rail-text`), white on hover; the current page is a translucent white row with a 3px gold inset bar; nav icons are plain 18px strokes. The seal keeps its white disc with a gold ring; "CAIS" is white. "Browse by college" is an uppercase caption (`.college-caption`) over plain links (the `<details>` disclosure is gone). Focus outlines inside the rail are gold. Rail column 15.5rem at 64rem+.
- **Top bar:** white with a 1px Workspace Line bottom border, breadcrumb, solid Cobra avatar with white initials. No gradient line, no gradient ring.
- **Page header:** plain Cobra title (1.625–1.875rem) and description, actions on the right. No band, no underline. Applies to every page using `<x-ui.layout.page-header>`.
- **Summary cards:** flat white, 14px radius, label row with a tinted icon tile on the right, 32px Ink number, muted hint. Hover: darker border and `--shadow-panel-hover`. Selected: Cobra border plus a 3px 12% Cobra ring. Program entries: dashed border on `table-head`.
- **Tabs:** underline tabs on one rule (`.catalog-tabs`, `.view-tab`), a 2px Cobra bar on the current tab; Curricula carries a `.tab-count` badge with the catalog total. They wrap on phones.
- **Curricula card:** `.catalog-card` holds the filter block (`.catalog-card-filters`, bottom-bordered), the results header (`.catalog-results-header`: heading, count, Sort), the table and a pale footer with the scope note (`.catalog-card-footer`). Sort moved out of the filter row into the results header; the filter row is now three columns. The Subject catalog tab keeps the standalone `panel catalog-filters` panel. Empty state: `.catalog-empty` inside the card. Pinned by `tests/Feature/CatalogExplorerViewTest.php`.
- **Table:** Program name 600 with college, major and record code beneath in muted 13px; Status is a pill (`.status-badge`, 9999px, no border, dot plus label); Version is a grey chip (`.records-chip`); View and Compare are `.button-text` (Cobra text, pale hover; outlined 44px buttons on phones). Table head on `table-head`, row hover `#fafbf8`, no green hover bar.
- **Buttons:** flat Cobra primary with Action Deep hover, white secondary with Control Border, both 10px radius; no gradients or glows. Removed tokens: `--gradient-accent`, `--gradient-soft`, `--gradient-table-head`, `--shadow-action`, `--workspace-summary-fill`, `--workspace-highlight-fill`, `--workspace-highlight-line`.
- **Canvas:** flat `workspace-ground` `#f4f6f2`; Workspace Line `#e1e5dd`; Workspace Soft `#eef4ef`; body glows removed. `--shadow-panel` is a faint contact shadow.
- **Font:** Public Sans stays (the mockup's Inter was not adopted; no external font).

Verification: production build, 59 JS tests and 207 PHP tests (2 skipped) passed. Headless-Chrome screenshots of the explorer at 1440px and 390px, the Subject catalog tab and Program requests (signed in through the local role preview) confirmed the layout, no horizontal overflow on phones, and the collapsed phone filters.

## November 17 depth and accents

The user asked for more depth, more green/yellow highlights and minimalist gradients. This supersedes "no panel shadows" (Elevation & Depth below) and narrows "yellow only for markers": yellow may now appear as soft tints and gradient ends, still never as text on white or a large solid fill. CSS-only (`resources/css/app.css`); markup and behaviour are unchanged.

- **Tokens:** `--shadow-panel` (two-layer, green-tinted), `--shadow-panel-hover`, `--shadow-action`, `--gradient-accent` (Cobra → CLSU Green → Gold → Yellow; thin lines only), `--gradient-soft` (9% CLSU Green → white; highlighted surfaces), `--gradient-table-head` (Workspace Soft fading down).
- **Canvas:** two faint fixed radial glows on the body: green top-right, yellow top-left.
- **Top bar:** the grey border is replaced by a 2px Cobra → Green → Gold line fading out to the right.
- **Page header:** the title underline is 4rem of `--gradient-accent`.
- **Panels:** `.panel`, the records table and summary cards use `--shadow-panel`. Clickable summary cards lift 1px with `--shadow-panel-hover` (no lift under reduced motion). The selected card uses `--gradient-soft` and keeps its yellow bottom edge. Program entries (static) is a translucent white card with no shadow.
- **Buttons:** primary is a vertical gradient from 85% Cobra/15% CLSU Green to Cobra (white text ≈ 6.8:1), with an inset top highlight and a small green shadow; hover runs Cobra → Action Deep. Secondary has a 1px contact shadow. Disabled buttons have no shadow.
- **Navigation:** the current sidebar link fades from a 20% to a 4% yellow tint (yellow edge marker kept); the brand block uses `--gradient-soft`. The selected catalog tab is a raised white segment with `--shadow-panel`.
- **Table heads:** records, catalog and checklist headers use `--gradient-table-head`.

Verification: production build and 204 PHP tests (2 skipped) passed. No rendered screenshots were taken for this change.

## November 17 depth and accents (round 2)

The user found round 1 "still too simple" and chose a **deep green sidebar**, superseding the white host-portal sidebar (phase 1 and November 9 notes).

- **Sidebar:** Cobra → Action Deep gradient with a faint yellow glow at the top; white text (84% for links, 72–78% for captions, all ≥ 4.5:1). The brand has a yellow top border, yellow "CAIS", and the green seal on a white disc with a yellow ring. Nav icons sit in 2rem translucent tiles; the current page's tile is solid yellow with a Cobra icon, plus a yellow-tint row and the yellow edge marker. Focus outlines in the sidebar are yellow. The college filter is a translucent panel (its `bg-white`/`border-stone-200` utilities were removed from `catalog/index.blade.php`); sidebar disclosure overrides are unlayered so they beat the unlayered `.disclosure-summary` rules.
- **Page header:** a hero band: rounded (16px) panel, green-to-white wash, yellow glow top-right, green glow bottom-left, a dot grid fading in from the right, `--shadow-panel`.
- **Summary cards:** each has a tone (`--tone`): records Cobra, approved CLSU Green, for approval Gold, program entries Olive. The tone drives a 3px top strip, a faint corner glow and a tinted icon tile (inline SVG added in `catalog/index.blade.php`, `aria-hidden`).
- **Avatar:** a 2px `--gradient-accent` ring.
- **Records table:** on desktop hover, a 3px CLSU Green bar on the row's first cell and the program name turns Cobra.
- **Primary button:** a soft green glow on hover.

Verification: production build and 204 PHP tests (2 skipped) passed. No rendered screenshots were taken.

### Round 3: light sage sidebar

The user found the deep green rail too dark against the white surfaces. It is replaced (the sidebar notes above are superseded) by three even tonal steps: **rail (light sage) < canvas (pale sage) < panels (white)**.

- **Sidebar:** `#e6f1ea` → `#d6e8dd` gradient with a faint yellow glow at the top and a 1px green-grey edge. Ink links, Muted captions, Cobra "CAIS"; yellow brand top border and the seal on a white disc with a yellow ring are kept. Icons sit in translucent white tiles with Cobra icons; the current page's tile is solid yellow, its row a yellow-to-white tint, plus the yellow edge marker. The college filter is a translucent white panel. Focus outlines are the default Cobra.
- **Canvas:** `workspace-ground` is now `#eef4f0` (was `#f6f8f7`), so white panels read as the top layer.

Verification: production build and 204 PHP tests (2 skipped) passed. No rendered screenshots were taken.

## November 9 host portal reference

The supplied actual CAIS student-portal screenshot supersedes the earlier floating workspace direction. Use a flush 256px white sidebar at desktop, a full-width 92px white header with a gold bottom boundary, near-white canvas, and pale green current navigation with a yellow edge marker. Show the actual signed-in name in the sidebar without inferring a host role or student identity. Module and page labels retain curriculum terminology.

Primary buttons use solid Green Cobra with Action Deep hover, compact rounded corners, and existing visible focus states. Shared panels use a 12px radius and subtle downward shadow; inputs/buttons use rounded-lg corners. The sidebar profile uses the 10px control token. System sans typography is an approximation: only screenshots are available. Mobile retains its existing modal drawer below 1024px and uses smaller header text and content gutters. Source data, routes, permissions and JavaScript behavior are unchanged.

These rules take precedence over older gradient, pill-button and floating-rail descriptions below. Rendered desktop/mobile acceptance remains open because browser access is unavailable.

## Overview

**Creative North Star: "The CLSU academic workspace"**

Soft framing gives curriculum work a calm, coherent home: a pale workspace, a quiet navigation rail, white work surfaces and restrained green gradients. The user-selected dashboard reference informs this material language; CLSU identity and the existing curriculum tasks determine its application.

Compact system typography and distinct status, content and action areas support long checklists. The same navigation shell serves the catalog, entry, drafts, review and access screens (program requests too until December 8, 2026). Source files ground this record: `resources/css/app.css`, `resources/views/components/curriculum/workspace.blade.php`, the catalog view and the root Blade view. Visual acceptance remains open; no desktop or mobile captures were obtained for this redesign.

**Key Characteristics:**

- CLSU greens, pale sage framing and white working panels.
- A persistent desktop rail and a modal mobile navigation drawer.
- Rounded panels and inputs, with pill-shaped primary and secondary actions.
- Short state transitions, readable status text and immediate page content.

## Colors

The supplied CLSU palette remains authoritative; workspace neutrals support its green identity without replacing it.

### Primary

- **Green Cobra** carries primary actions, active navigation and keyboard focus.
- **CLSU Green** carries brand selection and approval accents.
- Primary actions use a near-flat 115-degree gradient from Green Cobra to a mix of 92% Green Cobra and CLSU Green. Hover uses solid Green Cobra. **Action Deep** remains the skip-link background. The first summary uses a pale gradient from 7% to 3% CLSU Green mixed with white, with Green Cobra text.

### Secondary

- **CLSU Yellow** and **Gold** mark active navigation, the selected catalog tab, section numbers and semester totals, alongside their existing review/difference cues. Selected navigation uses a 16% yellow tint; numbered section markers use yellow with dark Green Cobra text. Thin gold-mixed boundaries distinguish the selected tab and first summary.
- **Brown** with **Orange** identifies returned work and invalid fields.
- The remaining supplied highlight colors remain available in `resources/css/app.css`; their presence does not require decorative use.

### Neutral

- **Ink** carries primary content; **Muted** carries supporting text and placeholders.
- **Workspace Ground** supplies the page canvas; **Workspace Rail** separates navigation and year headings.
- **Workspace Soft** carries navigation hover and tab framing; **Workspace Line** separates white panels from their surroundings. Selected items use the shared pale-yellow highlight instead.
- **Control Border** keeps editable fields identifiable; **Surface** is the white working background.

**The Text Carries Status Rule.** Always retain a readable status label. Color alone must not communicate approval, return or validation meaning.

## Typography

**Display Font:** Public Sans (variable, self-hosted); no separate display face.
**Body Font:** Public Sans, falling back to the system sans family.

**Character:** Compact, familiar typography suits university staff working through structured records. Sentence case, dark text and tabular numbers carry hierarchy without decorative heading labels.

### Hierarchy

- **Headline:** Workspace page titles use the headline role, reducing to 1.625rem below 48rem. The shared shell overrides older heading utility sizes.
- **Title:** Record titles use the title role.
- **Body:** Surrounding body text uses the inherited body role. Most controls, descriptions and navigation use compact 0.875rem text utilities and their own line heights where present.
- **Label:** Fields and contextual labels use the label role; actions and record statuses use semibold emphasis.
- **Metric:** Catalog summary values use tabular numerals and the metric role. Small captions use 0.75rem, not the main label size.

Heading descriptions have a maximum measure of 72ch where the shared shell targets them. Do not restore pale supporting labels or redundant decorative labels above page headings.

## Layout

At 64rem (1024px) and above, the shell uses a 15.5rem (248px) navigation column, a flexible content column, a 1rem gap and 1rem outer padding. The rail is sticky at 1rem and its inner area scrolls within the viewport. This is persistent navigation across page loads, not client-side routing.

Below that breakpoint, navigation becomes an off-canvas modal drawer with a backdrop; its width is the smaller of 20rem and 85vw. Main content remains accessible through a skip link. The account bar wraps, with the account name and nonessential location context hidden below 48rem; the department line under the name stays, cut to two lines. Main content is capped at 90rem; its padding increases at 48rem. Catalog summaries use two columns, increasing to four at 48rem.

The catalog remains a responsive record list, with separate status, program identity, facts and actions. Program, status and sorting stay visible; secondary criteria remain in More filters, expanded for active secondary criteria or validation errors. Tabs scroll locally on narrow screens. Long tables also scroll locally rather than forcing the entire page wider.

Manual entry and extracted-PDF review have five section shortcuts: curriculum details, program components, curriculum map, subjects and review. These are anchors rather than a wizard or completion indicator. Program components define PEOs and user-created outcome sections/statements before relationship tables. Section headings, optional numbers and order are editable; checkbox columns follow the entered PEO count. The optional curriculum map uses user-defined legend selections and category headings with grouped outcome columns. Years organize the checklist, semesters own its working surfaces, and courses remain rows rather than nested cards. Semester totals stay in bottom-right footers. Review remarks and the next permitted action share a wide-screen workspace and stack on narrow screens. Desktop/laptop editing remains primary; mobile retains viewing and review access.

## Elevation & Depth

(Superseded in part by **November 17 depth and accents**: panels now carry `--shadow-panel`.) White panels use subtle borders against pale tonal framing. Primary actions retain a very small green tonal shift; the first catalog summary uses a pale green tint. Yellow/gold accents identify selected locations and checklist section markers. Keep elevation for existing dialogs, loading feedback and sticky editor tools; do not spread their shadows to ordinary cards.

The sticky subject toolbar uses `0 4px 12px rgb(0 0 0 / 6%)`; dialog shadows are stronger and belong to transient overlays. Existing dialogs retain older stone/slate details and differing radii; those exceptions are not new general-purpose tokens.

## Shapes

Panels use the panel radius; text inputs and navigation items use the control radius. Shared primary and secondary buttons are pills. Catalog tabs have rounded framing; status labels retain their existing small rounded rectangular shape. Main inputs, buttons and navigation links have a minimum height of 44px. Textareas wrap and resize vertically. These source-level target rules do not certify every legacy overlay control.

## Components

### Buttons

Primary actions use white semibold text on the near-flat shared green gradient; the frontmatter background is its solid fallback. Secondary actions use a white fill, visible Control Border and Ink text, with Workspace Soft on hover. Both use pill corners, the recorded padding and visible Green Cobra focus outlines. Disabled controls reduce opacity and use a blocked cursor. A one-pixel press shift supplies active feedback.

### Cards / Containers

White panels use Workspace Line borders and the panel radius. Internal spacing follows content: catalog record rows use 1.25rem padding; summary panels use 1rem by 1.25rem. Record lists share one outer boundary and row separators. Retain flat year groups and semester-owned work surfaces.

### Inputs / Fields

Fields use white fill, Ink text, Muted placeholders, Control Border and the control radius. Focus changes the border and supplies a visible two-pixel Green Cobra outline with offset. Read-only and disabled controls use the existing neutral fill; invalid controls use Brown borders and a faint Orange fill. Preserve labels, validation bindings and browser/server validation behavior.

### Status labels

Draft is neutral; For Approval uses Yellow/Gold with Brown text; Approved uses Green with Green Cobra text; For Revision uses Orange with Brown text. Preserve these labels and their textual meanings. Small metadata badges remain pills and must not replace review status.

### Navigation

Reuse the shared Blade workspace. Active links have the shared pale-yellow highlight, Green Cobra text, stronger weight and `aria-current="page"`. Hover uses Workspace Soft. The selected catalog tab adds a thin gold-mixed boundary. Links remain permission-aware and retain inline SVG icons and text. Catalog college filters occupy the shell's optional slot; they are separate from page links.

The mobile drawer retains focus containment, Escape/backdrop dismissal, background inertness, scroll locking and focus restoration through `public/js/shared/sidebar.js`. `public/js/app.js` lazily loads this shared behavior for wrapped pages; the catalog initializes it through its explorer lifecycle. Keep explicit `.js` import extensions and Laravel's asset base URL. Vite builds CSS only.

### Motion

State feedback uses the shared 180ms duration. Button press and disclosure rotation use `cubic-bezier(0.16, 1, 0.3, 1)`; background/text changes retain their implemented CSS easing. Reduced-motion disables workspace transitions and press shifts. Existing confirmation/loading animations also respect reduced-motion. No page entrance animation delays content.

## Do's and Don'ts

### Do:

- **Do** reuse the shared CLSU tokens and workspace shell across module pages.
- **Do** keep status text, source information, remarks and the next permitted action readable.
- **Do** retain 44px targets on shared controls and visible keyboard focus.
- **Do** keep motion short and reduced-motion aware.

### Don't:

- **Don't** use Yellow or bright Green as small text on white.
- **Don't** add decorative page entrance animations, further fonts or runtime libraries for routine task screens.
- **Don't** change permissions, workflow transitions, source values or persistence as part of styling.
- **Don't** treat source inspection and automated checks as a passed visual review or accessibility audit.
