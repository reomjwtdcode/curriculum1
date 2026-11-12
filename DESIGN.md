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
  workspace-ground: "#f6f8f7"
  workspace-rail: "#ffffff"
  workspace-line: "#d2e0d8"
  workspace-soft: "#eaf4ee"
  action-deep: "#144b2c"
  surface: "#ffffff"
typography:
  headline:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.875rem"
    fontWeight: 650
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: "1.75rem"
  body:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
  metric:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 600
    lineHeight: 1.2
    letterSpacing: "-0.025em"
rounded:
  control: "10px"
  panel: "12px"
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
    backgroundColor: "color-mix(in srgb, var(--color-clsu-yellow) 16%, white)"
    textColor: "{colors.cobra-green}"
    rounded: "{rounded.control}"
    padding: "0.7rem 0.8rem"
---

# Design System: CAIS Curriculum Management

## November 9 host portal reference

The supplied actual CAIS student-portal screenshot supersedes the earlier floating workspace direction. Use a flush 256px white sidebar at desktop, a full-width 92px white header with a gold bottom boundary, near-white canvas, and pale green current navigation with a yellow edge marker. Show the actual signed-in name in the sidebar without inferring a host role or student identity. Module and page labels retain curriculum terminology.

Primary buttons use solid Green Cobra with Action Deep hover, compact rounded corners, and existing visible focus states. Shared panels use a 12px radius and subtle downward shadow; inputs/buttons use rounded-lg corners. The sidebar profile uses the 10px control token. System sans typography is an approximation: only screenshots are available. Mobile retains its existing modal drawer below 1024px and uses smaller header text and content gutters. Source data, routes, permissions and JavaScript behavior are unchanged.

These rules take precedence over older gradient, pill-button and floating-rail descriptions below. Rendered desktop/mobile acceptance remains open because browser access is unavailable.

## Overview

**Creative North Star: "The CLSU academic workspace"**

Soft framing gives curriculum work a calm, coherent home: a pale workspace, a quiet navigation rail, white work surfaces and restrained green gradients. The user-selected dashboard reference informs this material language; CLSU identity and the existing curriculum tasks determine its application.

Compact system typography and distinct status, content and action areas support long checklists. The same navigation shell serves the catalog, entry, drafts, review, program requests and access screens. Source files ground this record: `resources/css/app.css`, `resources/views/components/curriculum-workspace.blade.php`, the catalog view and the root Blade view. Visual acceptance remains open; no desktop or mobile captures were obtained for this redesign.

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

**Display Font:** The existing system sans family; no separate display face.
**Body Font:** The same system sans family.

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

Below that breakpoint, navigation becomes an off-canvas modal drawer with a backdrop; its width is the smaller of 20rem and 85vw. Main content remains accessible through a skip link. The account bar wraps, with the account name and nonessential location context hidden below 48rem. Main content is capped at 90rem; its padding increases at 48rem. Catalog summaries use two columns, increasing to four at 48rem.

The catalog remains a responsive record list, with separate status, program identity, facts and actions. Program, status and sorting stay visible; secondary criteria remain in More filters, expanded for active secondary criteria or validation errors. Tabs scroll locally on narrow screens. Long tables also scroll locally rather than forcing the entire page wider.

Manual entry and extracted-PDF review have five section shortcuts: curriculum details, program components, curriculum map, subjects and review. These are anchors rather than a wizard or completion indicator. Program components define PEOs and user-created outcome sections/statements before relationship tables. Section headings, optional numbers and order are editable; checkbox columns follow the entered PEO count. The optional curriculum map uses user-defined legend selections and category headings with grouped outcome columns. Years organize the checklist, semesters own its working surfaces, and courses remain rows rather than nested cards. Semester totals stay in bottom-right footers. Review remarks and the next permitted action share a wide-screen workspace and stack on narrow screens. Desktop/laptop editing remains primary; mobile retains viewing and review access.

## Elevation & Depth

White panels use subtle borders against pale tonal framing, without panel shadows. Primary actions retain a very small green tonal shift; the first catalog summary uses a pale green tint. Yellow/gold accents identify selected locations and checklist section markers. Keep elevation for existing dialogs, loading feedback and sticky editor tools; do not spread their shadows to ordinary cards.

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
- **Don't** add decorative page entrance animations, fonts or runtime libraries for routine task screens.
- **Don't** change permissions, workflow transitions, source values or persistence as part of styling.
- **Don't** treat source inspection and automated checks as a passed visual review or accessibility audit.
