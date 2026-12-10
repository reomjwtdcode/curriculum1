# Roman-numeral catalog numbers — design (Dec 10, 2026)

Small change. Approved by the developer on Dec 10, 2026.

## Intent

BS Fisheries prints `NSTP I` and `NSTP II` (and `NSTP I` as the prerequisite of `NSTP II`). That is the curriculum's
real code: prefix `NSTP`, catalog number `I`. Today a catalog number must start with a digit, so the app treats these
as "unusual format" codes: the subject editor shows both code boxes empty (left empty, the code is kept), the number
cannot be changed to `II`, and the catalog's prefix list shows `NSTP I` and `NSTP II` as prefixes of their own. The
developer wants a roman numeral accepted as a normal catalog number, for **any subject, by anyone** (their pick, over
"only codes a PDF printed that way").

## Goals

- `NSTP I` splits into prefix `NSTP` and catalog number `I`, in the editor, the server check and the catalog.
- A Chair can type a roman numeral in the catalog number box, for an existing subject (e.g. `I` → `II`) or a new one.
- The catalog lists `NSTP I` and `NSTP II` under the prefix `NSTP` (prefix list 143 → 141 entries).
- In a proposal based on an approved curriculum, the prefix of such a subject is locked like any other; only the
  number may change (`NSTP I` → `NSTP II` or `NSTP 1100`).

## Non-goals

- No saved code changes; the import is unchanged (it already reads `NSTP I` as a code row).
- Roman numerals are not converted to digits, and `I` and `1` are different numbers.
- No lower-case numerals (`i`), no letter or spaced suffix after a numeral (`IA`, `I A`), no roman numerals in
  elective slot placeholders.

## Anti-goals

- Any digit code splitting differently than today (`BAFIL 4400 A` keeps its locked suffix `A`, `FTECH 4400B` its
  number `4400B`, `CENGR 44_1` its slot number).
- A code with no space before the numeral becoming valid (`NSTPI`, `CIVIL`).

## The rule

A catalog number is either what it is today (1 to 7 letters or digits starting with a digit, or an elective slot
placeholder), **or** a roman numeral from `I` to `XXXIX` in capitals, separated from the prefix by a space and with
nothing after it. Every prefix of such a numeral is itself one (`X`, `XI`, `XIV`), so the number box can check it on
each keystroke, and the longest (`XXXVIII`) fits the 7-character box.

New error text, same in PHP and JS: "The catalog number must be 1 to 7 letters or digits and start with a digit,
e.g. 1100 or 1100A, or a roman numeral in capitals, e.g. I or II."

## Where it changes

- `app/Services/Curriculum/Validation/CourseIdentity.php`: `split()` accepts the roman form (tried after today's
  pattern, so digit codes are unchanged); `validate()`'s catalog number check accepts it; `NUMBER_ERROR` text.
- `public/js/entry/course-code.js`: `splitCourseCode()`, `CATALOG_NUMBER_PATTERN` (the box's `pattern`),
  `catalogNumberCanBeTyped()`, `courseCodeError()`, `CATALOG_NUMBER_ERROR` — the same rule as PHP.
  `splitTypedPrefix()` keeps its behaviour: a roman numeral typed in the prefix box is not moved to the number box
  (a prefix can have several words), and the resulting code still validates.
- `app/Services/Curriculum/Catalog/CatalogExplorer.php`: `prefix()` gives `NSTP` for `NSTP I`; every other code
  keeps today's prefix.
- Tests: update the cases that expect `NSTP I` / `PATHFIT I` to be unusual (`tests/js/course-code.test.js`,
  `tests/Feature/CourseIdentityTest.php`); add cases for splitting, typing, locking, the error text, the anti-goals
  and the catalog prefix.
- Docs: a "December 10 roman-numeral catalog numbers" section in `docs/curriculum-module.md`.

## Approaches considered

1. **Chosen: a roman numeral is one more kind of catalog number in the one shared rule** (PHP and JS), and the
   catalog prefix follows it. Keeps the printed code; one rule for everyone, as the developer picked.
2. Read roman numerals as digits (`NSTP I` handled as `NSTP 1`). Rejected: it changes the printed code, the opposite
   of why this is wanted.
3. Accept roman numerals only for codes a PDF printed, refusing them for typed or new subjects. Rejected by the
   developer ("anyone"); it also needs a special case in the rule.

## Left to the builder

- How `prefix()` reuses the rule (calling `CourseIdentity::split()` or a shared pattern), as long as all other codes
  keep their prefix.
- Exact test names and where the catalog prefix test goes (e.g. `tests/Feature/CatalogExplorerViewTest.php`).
