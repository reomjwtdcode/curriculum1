# Curriculum explorer: mockup-led redesign (2026-11-17)

## Intent

Make the Curriculum explorer look like the user's Design mockup ("CAIS Curriculum Explorer",
claude.ai artifact `Kfvs1D9AsasTMKCPPKeAfL`): a deep green rail, flat white surfaces and one
card that holds filters and results. Calm over decorated.

## Goals

- Match the mockup's layout, spacing, type sizes and colour roles.
- Keep every existing feature, column and permission; behaviour identical.
- Shared pieces (rail, top bar, page header, buttons, status pill) carry the look to other pages.

## Non-goals

- No new features: Export, New proposal, notifications, "Previewing as", More filters.
- No server, route or `AccessScope` changes.

## Anti-goals

- Yellow or bright green as text on white.
- Status by colour alone.
- Text under 13px; shared controls under 44px.

## Constraints

- CLSU palette; Public Sans (bundled, no external font).
- Both filter rows stay visible on desktop (November 16 decision); the phone Filters toggle and
  `catalog-page.js` stay unchanged.
- Tailwind v4 with `source(none)`; classes must appear in Blade/JS sources.

## Approaches

- **A. CSS-only restyle.** No markup change; the filter panel stays a separate box above the
  heading and table, Sort stays in the filter row. Rejected: never reads as the mockup's one card.
- **B. CSS plus light Blade restructure.** Chosen. Same restyle plus one card on the Curricula tab,
  Sort in the results header, count badge on the Curricula tab, decoration removed.

## Decisions

- **Rail:** deep green (`#123b26` → Action Deep) with pale green links, white on hover; active row a
  translucent white tint with a 3px gold inset bar; seal on its white disc; "Browse by college" is
  an uppercase caption over plain links.
- **Top bar:** white, 1px line, breadcrumb, solid Cobra avatar. Gradient line and avatar ring go.
- **Page header:** plain Cobra title and description, actions on the right. Hero band, dot grid,
  glows and title underline go (applies to every page using the component).
- **Summary cards:** flat white, 14px radius, label with icon tile top-right, 32px number, hint.
  Selected = Cobra border + soft Cobra ring. Program entries = dashed border, pale fill.
- **Tabs:** underline tabs with a 2px Cobra bar; Curricula carries a count badge.
- **Curricula tab:** one white card: filters (bottom-bordered), results header (heading, count,
  scope note, Sort), table, pale footer with the catalog note. Sort moves out of the filter row.
  Subject catalog tab keeps its own filter panel, restyled the same.
- **Table:** Program name bold with college/major/code beneath in muted 13px; Status pill with
  dot; Version grey chip; View and Compare as text buttons; pale head and row hover.
- **Buttons:** flat Cobra primary, white ghost secondary, 10px radius. Gradient/glow tokens removed.
- **Canvas:** flat `#f4f6f2`; body glows go.

## Left to the builder

Exact spacing, phone breakpoints, which superseded tokens to delete versus keep for other pages.

## Docs

New DESIGN.md section superseding the three November 17 "depth and accents" rounds.
