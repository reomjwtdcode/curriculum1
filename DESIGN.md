---
name: CAIS Curriculum Management
description: A restrained CLSU interface for curriculum preparation and review.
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
  surface: "#ffffff"
typography:
  body:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    lineHeight: 1.6
  label:
    fontFamily: "ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 500
rounded:
  control: "8px"
  panel: "12px"
spacing:
  compact: "8px"
  field: "16px"
  section: "24px"
components:
  button-primary:
    backgroundColor: "{colors.cobra-green}"
    textColor: "{colors.surface}"
    rounded: "{rounded.control}"
    padding: "10px 16px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.control}"
    padding: "10px 12px"
---

## Overview

Preserve the supplied CLSU identity in a quiet, readable working interface. The implementation source of truth is `resources/css/app.css`; use the existing Blade components and native JavaScript modules. This is a refinement of the established interface, not a new product identity.

## Colors

Green Cobra carries primary actions and headings. CLSU Green identifies selection and approval. Yellow and gold identify review attention; orange with brown text identifies returned work. Status labels always carry meaning in text as well as color. Dark neutral ink carries content and the muted token carries supporting text and placeholders.

## Typography

Use the existing system sans family. Form labels and table headings use readable sentence case. Supporting text must remain readable; do not restore pale slate labels. College names and version metadata remain plain contextual text. Omit redundant decorative labels above page headings.

## Layout

Desktop/laptop editing is primary; mobile supports viewing and review. Preserve responsive grids, the mobile college menu and local table scrolling. Years provide section dividers, semesters provide work surfaces, and subjects use rows instead of another card border. Keep semester totals in the bottom-right footer as requested. Avoid sticky editor toolbars on narrow screens.

## Elevation & Depth

Panels use borders without shadows. Reserve elevation for dialogs and the sticky editing toolbar. No page-entry animation: the content should be ready to work with immediately. Existing confirmation/loading motion respects reduced-motion preferences.

## Shapes

Controls use gently rounded corners; panels use the larger panel radius. Inputs and primary/secondary buttons have a minimum height of 44px. Textareas wrap and can be resized vertically.

## Components

Reuse `.control`, `.field-label`, `.button-primary`, `.button-secondary`, `.panel`, and the shared status component. Focus uses a visible Green Cobra outline. Read-only and disabled controls use a neutral fill; invalid controls use brown borders and a light orange surface. Preserve server validation, accessible labels, confirmation behavior, and existing data attributes.

## Do's and Don'ts

- Use shared palette tokens in templates and JavaScript-generated elements.
- Keep status text, remarks and next actions readable.
- Keep supporting details separate from primary actions.
- Do not use yellow or bright green as small text on white.
- Do not add libraries, fonts or decorative animation for routine task screens.
- Do not change permissions or workflow behavior as part of styling.
