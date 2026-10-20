# Extracted Checklist PDF Formats

Latest confirmed rule: absent Lab column means **lecture = printed total units; laboratory = 0**. This supersedes earlier statements below keeping lecture null. The assignment is explicit in review notes; original raw cells remain untouched. Agriculture regression checks now assert this assignment for every subject, while BSIT's present Lab-column blanks/dashes remain preserved.

## Standalone BSIT elective appendix correction

The supplied six-page `College of Engineering/bachelor-of-science-in-information-technology.pdf` ends with a page of professional electives without year/semester headings. Automatic selection now includes an adjacent supported elective table page after checklist pages. `MAJOR IN ...` immediately followed by `Professional electives` starts an elective group; those headings are not inferred to be program-selector majors.

Verified using Smalot: 50 checklist rows (152 units), four elective slots, and 18 elective options in two groups of nine. Both occurrences of ITELEC 4100 are retained in their respective groups. Options have no year/semester placement and do not contribute to checklist totals. Two original lecture/lab versus total discrepancies remain review notes. Automatic and explicit pages 1–6 produce the same extraction. The original full BSIT PDF and BAFIL/Agriculture regressions still pass: 9 tests, 1 optional Psychology skip, 1,266 assertions. No visual rendering or browser verification was performed, and no existing saved records were rewritten.

Reference review on October 16, 2026 for the user's standalone checklist PDFs.

## Files Used (Source of Truth)

- User samples (local references, not copied into the repository):
  - `C:/Users/NitroV/Desktop/Extracted Contents Noted/College of Arts and Social Sciences/bafil-curriculum-bsba-format.pdf` (4 pages).
  - `C:/Users/NitroV/Desktop/Extracted Contents Noted/College of Agriculture/bachelor-of-science-in-agriculture --.pdf` (5 pages).
- `app/Services/Curriculum/Import/ProgramOfStudyExtractor.php`: current Smalot extraction and column detection.
- `MD/02_Curriculum_PDF_Import.md`: import/review workflow.
- `resources/views/curriculum/partials/row-template.blade.php`: reviewed row fields.

## Observed formats

| Detail | BAFIL | Agriculture |
| --- | --- | --- |
| Columns | Catalogue No., Descriptive Title, Lec, Lab, Total Units, Prerequisite | Catalogue No., Descriptive Title, Units, Prerequisite |
| Start | First Year / First Semester; no Program of Study heading | First Year / First Semester; no Program of Study heading |
| Lab values | Explicit values: most 0; BAFIL 2201 has Lec 0, Lab 3, Total 3 | No Lab column; user confirms this means no laboratory units |
| Placement | Year/semester headings and Third Year Mid Year Term/Summer | Year/semester headings, summer terms, and Second Year (continued) on page 3 |
| Wrapped codes | SOCSCI 1100; BAFIL ELEK1/ELEK 2; BAFIL 4400 A/B | AGRIC 4400A/4401A and related combined thesis/major-practice codes |
| Prerequisites | NONE, subject references, AT/comma combinations, Third Year Standing | NONE, multiple references, major references, standing requirements, `<>` placeholders |
| Other details | Filipino text, bilingual titles, electives | Asterisked titles; underscore codes for MAJOR 1, 3, 4, 6, 7, 10; some named MAJOR courses already have codes |

The filename's `bsba-format` describes a formatting reference, not proof of program ownership. The user-selected program remains authoritative for upload association. Do not interpret footer names, dates or filenames as approved effective years/version numbers.

## Conditions (If / Then)

- If a checklist has no Lab column:
  - Then apply the user's explicit rule: laboratory units are zero, not unknown or a failed extraction.
  - Then preserve the original Units value as total units and retain evidence that the lab column was absent. Do not claim a zero was printed in the source.
  - Then do not fabricate a separately printed lecture cell when the document provides only Units. Distinguish source fields from any derived values used by the review UI.
- If a Lab column exists:
  - Then preserve its actual values, including nonzero values, blank cells and dashes. The missing-column rule must not convert a blank/unreadable cell into zero.
- If a PDF contains only extracted checklists:
  - Then recognize supported table headers and academic-placement headings without requiring the full Contents Noted document's Program of Study heading.
- If codes, titles or prerequisites wrap:
  - Then join only text belonging to the same cell/row. Preserve spelling, punctuation, code suffixes and alternatives; do not merge separate courses.
- If a semester continues on another page:
  - Then retain its year/semester and associate its printed total with the whole semester, not just the last page.
- If a major slot has an underscore code:
  - Then preserve the placeholder for review. Do not invent the missing course or infer that it is an elective option. Decide how major slots map to existing entry types before implementing automatic classification.
- If prerequisites contain `NONE`, `<>`, standing requirements or alternatives:
  - Then preserve that text. Do not silently convert all references into mandatory subject selections.
- If page numbers/titles appear in a footer:
  - Then exclude them from subject rows and keep PDF page references for traceability.

## Sequences (Typical Flow)

1. Select the program and optional major, then upload a standalone checklist PDF.
2. Detect its supported table layout and placement headings.
3. Extract source cells, applying the absent-Lab rule explicitly.
4. Review wrapped codes, placeholders, prerequisites and semester totals.
5. Save only after user review; each new curriculum starts at V1.

## Current verification and next work

All pages were read using Smalot text extraction. Poppler/rendering tools were not available in the inspected environment, so this review does not claim visual page verification.

The original failure came from requiring a Program of Study heading, recognizing only single-word title headers, and treating centered headers as cell boundaries. The extractor now recognizes supported standalone tables with placement headings, locates title cells using aligned course rows, and joins wrapped course-code continuations.

Verification: `php artisan test tests/Feature/CurriculumImportTest.php` passed 8 tests (1,201 assertions); the optional Psychology reference was unavailable and skipped. Both supplied PDFs pass automatic and explicit-range extraction plus server row validation. BAFIL yields 51 entries / 149 units; Agriculture yields 59 entries / 169 units. All printed semester subtotals reconcile. The original BSIT reference still matches all 68 entries, including its blank/dash cells and two discrepancy notes. No live curricula were saved or modified.

Agriculture receives one missing-Lab explanation per page. Its reviewed laboratory value is `0`, lecture value is null, and retained raw laboratory cells stay empty. Underscore MAJOR placeholders remain checklist courses for user review, without invented elective membership. Source code spacing and prerequisite alternatives are retained.

Next implementation tasks:

- [x] Add supported standalone-checklist page detection and multi-word/header-fragment recognition.
- [x] Implement absent-Lab handling with source provenance distinct from printed zero/blank/dash values.
- [x] Verify wrapped codes, major placeholders, continued semesters and summer placement against both samples.
- [x] Compare extracted subject/semester totals with the printed tables and flag discrepancies.
- [x] Add regression coverage for both formats and rerun the existing BSIT source-preservation tests.
- [ ] Verify the preview and manual-entry flows in the browser before treating these layouts as supported.
