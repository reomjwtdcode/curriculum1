# CAIS Curriculum Management

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- Department Chairs prepare curricula for their assigned programs, review imported checklists, save drafts, submit proposals and respond to OLOI's remarks.
- OLOI Approvers review proposed programs and curricula, request corrections with remarks, and approve submissions. OLOI Viewers see every curriculum and its history but do not download or decide.
- The OAD Admin enters the details printed on the PDFs and manages review remarks. The Super Admin manages users and their roles, version numbers, deletion and the major that students without a major follow, and can also do everything the OAD Admin and OLOI Approver can (roles since Nov 25, 2026: `MD/31_Roles_and_Permissions.md`).
- Neither admin role edits curriculum content or creates revisions. Both see every catalog curriculum. The OAD Admin resets approval/review status to Draft and deletes remarks; the Super Admin also sets or resets version numbers, deletes curricula and manages access.

## Product Purpose

Support Central Luzon State University's curriculum preparation and review within the Comprehensive Academic Information System (CAIS). Keep program details, checklist contents, review decisions and version history understandable and traceable.

The module's goals are to:

- Create, import and manage curricula, subjects and elective choices.
- Support draft submissions, OLOI review and approval tracking.
- Preserve curriculum versions and make changes easy to compare.
- Control access and support activation after approval and complete BOR/CHED requirements.

The activation requirement is confirmed product scope; BOR/CHED recording and the complete activation workflow still need development. Success means users can find the correct program and curriculum, understand its status, locate problems and complete the next permitted action without losing source information or approved history.

## Operating Context

This is an internal university web application. The user confirmed desktop/laptop as the priority for curriculum editing, with mobile supporting viewing and review. Mobile must retain access to relevant status, remarks, checklist information and review actions.

Users work from Program of Study documents, including uploaded PDFs and manually entered checklists. A curriculum is organized by year and semester, with separate elective options where applicable. OLOI reviews saved submissions rather than unsaved editor contents.

The established workflow is: prepare a draft, save or resume it, review it, confirm submission to OLOI, receive approval or a return for corrections, save corrections and resubmit. Submitted records are locked against editing. Approving a proposal creates its official version exactly once; draft saves do not consume official version numbers. An approved curriculum remains available while a separate revision proposal is prepared.

## Capabilities and Constraints

- Program Components precede the checklist: define PEOs, create outcome sections with user-entered headings/optional numbers/order, add statements, then check the outcome-to-PEO relationships in automatically populated tables. Statements are entered once and reused in the relationship tables, catalog and PDF. New forms have no fixed groups or forced ITE heading. PEO count generates columns dynamically. Drafts can be incomplete; submission/approval requires at least one described PEO, at least one named section with complete outcomes, and at least one checked PEO per outcome. Stable section IDs preserve outcomes and relationships when headings/order change. Revisions copy components and checklist and retain the original approved snapshot. Chairs prepare assigned drafts and OLOI reviews/approves both parts together. Admin manages visibility, version numbering and catalog deletion without editing content. Approved PDFs include PEOs, user-defined sections/statements, relationship tables, an optional curriculum map and the checklist in that order.
- The curriculum map uses user-defined category headings/subheadings and legend symbols rather than prescribed I/E/D values. Outcome headings/codes generate column groups; selected curriculum subjects and elective choices supply descriptive titles. Cells select one defined value or remain blank. Stable local references preserve mappings through renames, and same-title subjects remain distinct. Maps follow the existing versioned draft/review/approval flow. Map-only edits count as changes, and Laravel rejects undefined or stale references. See `MD/25_Curriculum_Map.md`.

- College and program selection precede checklist building. Where majors/tracks are offered, users make an explicit selection or choose No major / track. Programs without majors do not require a fabricated selection.
- A program can have independent major curricula, or one shared checklist with specialization choices. Fashion Designing and Fashion Merchandising have independent curricula. BSIT uses a shared checklist; do not apply this structure to other programs without confirmation.
- Checklist courses and elective slots count toward units. Elective options are grouped choices and must not increase curriculum totals. Repeated placeholder codes can represent distinct slots.
- Users need clear status filters, sorting, searchable choices, comparison results, review remarks and validation that identifies the affected course and its placement. Chairs' comparison choices follow their assigned programs. A curriculum cannot be compared with itself.
- Consequential submission, approval and return actions require confirmation. Cancel leaves the record unchanged; repeated confirmation must not create repeated transitions.
- Preserve the complete private source PDF, raw extraction, printed values, provenance and historical subject identities. Distinguish missing values, blanks and dashes. Flag source inconsistencies for review instead of silently guessing corrections or relationships.
- Current course identity rules separate prefix, catalog number and descriptive title. Existing prefix and suffix are locked. Numeric catalogue numbers accept 1 through 4 digits for every prefix, including three-digit graduate codes; leading zeros are preserved. Elective slots can retain printed placeholders such as ITELEC 4____.
- Units use explicit integers from 0 through 12. Lecture and laboratory components must be entered, and their sum must not exceed 12. Zero values need understandable review guidance.
- Use Laravel 10, Blade, Tailwind CSS and native JavaScript ES modules in public/js. Vite builds CSS only. Follow the CAIS technical standard, with PSR-12, thin controllers, page factories, typed DTOs, services and shared JSON Resources. Server validation and authorization remain authoritative.
- Host CAIS role/session identifiers, program/major mappings and checklist/scheduling queries remain partly unconfirmed. Do not infer official IDs or ownership from local keys or reference code. Preserve tbl_subjects identities and scheduling references when creating revisions.
- BOR/CHED fields, required documents and responsible roles remain open decisions. Super Admin, OAD Admin, OLOI Approver and Department Chairs can download approved, non-proposal curricula as PDFs within their existing viewing scope; the OLOI Viewer cannot. Downloads include recorded PEOs, outcome statements, relationship tables, optional curriculum maps, semester checklists, totals and elective/specialization choices. CHED/CLSU component comparisons and resource requirements remain broader export scope not yet captured as structured records. Cover, rationale and revision highlights are excluded.

## Brand Commitments

Use the established CLSU identity and the user-supplied brand reference in docs/design-reference.md. Reuse the shared tokens in resources/css/app.css and the existing CLSU logo at public/images/clsu-logo-green.png. Preserve these commitments during refinements.

Use familiar, concise language suitable for university staff. Action labels, statuses and remarks should explain the next step and distinguish saving, submission, approval and activation accurately.

## Evidence on Hand

- AGENTS.md and MD/guidelines/CAIS_Technical_Standard.md provide project and architecture constraints.
- docs/curriculum-module.md records implemented behavior, decisions, validation, verification and pending integration work. Newer confirmed decisions supersede older scope notes.
- database/imports/clsu-programs.json preserves the supplied institutional inventory; local keys are not official CAIS IDs.
- docs/bsit-checklist-reference.md documents reviewed source interpretation and fixture limitations.
- resources/views/curriculum/, public/js/ and resources/css/app.css provide the incumbent web interface. The project already has a visual implementation even if a design tool does not detect Blade templates.
- The supplied CLSU-CAIS-main.zip is a coding reference, not proof of the production CAIS schema or authentication contract.

Live catalog content consists of saved manual/PDF curricula. Fictional BSIT comparison fixtures must remain labelled and excluded from automatic live-catalog fallback. Do not invent ownership, effectivity, approvals, policy requirements or source content.

## Product Principles

1. Make the next permitted action and the current review status easy to understand.
2. Preserve users' work, approved versions and source evidence throughout revisions.
3. Reduce effort in long checklists through useful grouping, direct add actions and course-level navigation.
4. Enforce role and program scope consistently in both the interface and server.
5. Expose uncertainty and source discrepancies clearly; require confirmed institutional rules before automating them.

## Accessibility and Inclusion

Follow the project's WCAG 2.2 AA guidance: keyboard access, visible focus, accessible labels, readable contrast and understandable validation. Do not communicate approval status or errors through color alone. Keep collapsed sections and modal editors reachable when locating an affected course.
