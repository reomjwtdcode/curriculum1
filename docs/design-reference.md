# CLSU design reference

## October 27 interface refinement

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
