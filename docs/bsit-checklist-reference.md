# BSIT Program of Study reference

October 15: the user requested removal of the old BSIT test curricula from the live catalog. Both Test V1 and fictional Test V2 are now regression fixtures only. This document preserves their source interpretation and historical import details; it does not indicate that they remain visible in the application. Saved user PDF/manual records were not removed.

## Source and scope

User-supplied file: `Curriculum Revision for the BSIT program_ver after CHEDRO review 2024.pdf`.

The user designated the **Program of Study checklist** as the source for curriculum contents. In this document it is Section 3.6, pages 12-14. The cover identifies the Bachelor of Science in Information Technology, College of Engineering, Department of Information Technology. This attribution is evidence for this document; it does not assign numeric CAIS IDs or establish ownership for other programs.

The cover labels the document a proposed curriculum update. Section 6.0 on page 34 gives the target implementation as **1st Semester, SY 2024-2025**. Record that as a proposed target until actual effectivity is confirmed. The document filename is a source label, not a numbered revision. Approved effective year and revision number remain unconfirmed.

The checklist has now been imported into the module's single file-backed curriculum catalog, together with a separately defined fictional comparison revision. No official CAIS curriculum records were created or changed. The Demonstration and CAIS database viewing modes have been removed; these imported records are directly available in one catalog.

## Checklist structure

Preserve these fields for every checklist occurrence:

- Year level and semester.
- Catalogue number and descriptive title.
- Lecture units, laboratory units, and printed total units. These are credit units, not contact hours.
- Prerequisite text, including standing requirements and other non-course conditions.
- Source document, page, and row/slot identity for traceability.

There are **50 checklist entries**, including **four IT elective slots**. The printed semester subtotals reconcile to **152 units**:

| Year level | First semester | Second semester |
| --- | ---: | ---: |
| 1 | 23 | 23 |
| 2 | 23 | 23 |
| 3 | 24 | 15 |
| 4 | 12 | 9 |

The four `ITELEC 4____` placeholders are separate slots labelled IT Elective 1 through IT Elective 4. Their repeated catalogue number must not merge them into one occurrence. A future adapter should retain an explicit slot identity; alignment across revisions requires a confirmed mapping.

## Elective options

Page 14 lists two groups under **List of IT Professional Electives**:

- MAJOR IN SOFTWARE SYSTEMS AND WEB APPLICATIONS ENGINEERING: nine options.
- MAJOR IN NETWORK SYSTEMS AND INFRASTRUCTURE ENGINEERING: nine options.

There are 18 option occurrences and 17 distinct catalogue numbers because `ITELEC 4100` appears in both groups. Preserve membership in each group. Do not add all options to the checklist's 152-unit total. These headings alone do not establish how CAIS represents a major, whether students may mix groups, or which options can fill each slot.

## Source observations to retain for review

| Page | Entry | Printed value / observation |
| --- | --- | --- |
| 12 | COMSCI 2101, Operating Systems | Prerequisite is `ComSci 1210`, which does not appear in this checklist. Do not substitute COMSCI 1201 without confirmation. |
| 13 | INTECH 2202, Information Assurance and Security 1 | Laboratory unit cell is blank. Preserve its distinction from the dash used in other rows. |
| 14 | ITELEC 4113 | Lecture 3 and laboratory 1, but printed total is 3. Flag the arithmetic discrepancy and preserve the printed values. |
| 14 | ITELEC 4117 | Lecture 3 and laboratory 1, but printed total is 3. Flag the arithmetic discrepancy and preserve the printed values. |

Prerequisites include `None`, `Junior standing`, `Senior Standing`, `All academic units`, and `As prescribed by the elective course`. Preserve the original text even if a later import also creates structured prerequisite relationships.

Yellow highlighting is present in the source. Its meaning is unconfirmed; it must not automatically become an approval or revision status. Other sections and course specifications may provide context, but must not silently override the user-selected checklist.

## Implications for viewing, filtering, comparison, and import

1. The program view should reproduce the checklist grouped by year and semester, with lecture/laboratory/total units, prerequisites, and semester totals.
2. Elective options should be shown separately under their source groups, while the checklist retains the four required slots.
3. Subject filtering/history should retain curriculum, effective-year, revision, and source provenance. Elective options should be distinguishable from scheduled checklist occurrences.
4. Comparison should include lecture units, laboratory units, total units, placement, prerequisite text, titles, and catalogue numbers. Preserve spelling and case differences. PDF layout line wrapping must be distinguished from actual content changes, with the original source retained for review.
5. Before import execution, map existing CAIS program/curriculum/subject IDs and confirm effective-year/revision metadata and elective relationships. Do not infer these from a filename or generate official IDs in a source reference.

The testing catalog implements these checklist, credit-unit, and elective views using `database/imports/bsit-program-of-study.json`. That fixture includes source page references, a source-file checksum, original extracted cells, review notes, and printed semester subtotals. `database/imports/bsit-fictional-revision.json` stores only deliberate testing changes. This fixture remains the reviewed baseline for this specific PDF.

The reusable PDF importer added October 8, 2026 is documented in `MD/02_Curriculum_PDF_Import.md`. Its real-PDF regression check matches all 68 baseline occurrences across catalog code, title, units, prerequisites, placement, entry type, elective group, and source page. It extracts Section 3.6 on pages 12-14 automatically and flags the two elective unit discrepancies. This is table extraction with user review, not OCR; other layouts may require a page range and corrections. Production CAIS mappings still require confirmation.

## Fictional comparison coverage

Test V2 deliberately changes 10 occurrences: a spelling error in COMSCI 1100, lecture/laboratory distribution in COMSCI 1101, total and lecture units in INTECH 1100, doubled whitespace in INTECH 1200, semester placement in INTECH 2100, prerequisites in INTECH 2201, blank-to-dash laboratory units in INTECH 2202, the title of IT Elective 2, title capitalization in the software group's ITELEC 4115, and the code of the network group's ITELEC 4211. It removes GEELEC 1 and adds the fictional INTECH 3999.

Expected comparison: **10 changed, 1 added, 1 removed, 57 matching, 0 ambiguous**. Test V2 still has 50 checklist entries and 18 elective options; its checklist total is 153 units. These deliberate differences are not proposed corrections to the source.

Open the checklist through the regular curriculum cards (choose all versions to find Test V1), or select the records in **Compare curricula**. The dedicated BSIT shortcuts have been removed. There is no data-source selector or `CURRICULUM_SOURCE` setting. Test V1/V2 and `2024-2025 (test)` are synthetic metadata, while approved effectivity and official revision remain unconfirmed.
