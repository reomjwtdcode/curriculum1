# Roman-Numeral Catalog Numbers Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Accept a capital roman numeral (`I` to `XXXIX`) as a catalog number, so `NSTP I` is prefix `NSTP` + number `I` in the subject editor, the server check and the catalog.

**Architecture:** One shared rule, written twice as today (PHP `CourseIdentity`, JS `course-code.js`): `split()` tries today's pattern first, then "prefix, one or more spaces, roman numeral, end". The catalog's `prefix()` uses that split only when it yields a roman numeral, so every other code keeps today's prefix. A test pins the PHP, JS and Blade pattern strings to each other.

**Tech Stack:** Laravel 10 / PHP 8.4 (PHPUnit), native ES modules (`node --test`), Blade.

**Spec:** `docs/superpowers/specs/2026-12-10-roman-numeral-catalog-numbers-design.md`

## Global Constraints

- Roman numeral pattern, identical in PHP and JS: `(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})` (capitals only, I to XXXIX, never empty).
- Catalog number pattern, identical in PHP, JS and the Blade `pattern` attribute: `[0-9][A-Za-z0-9]{0,6}|(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})`. Anchor it as `^(?:…)$` wherever it is used as a regex (the `|` makes bare `^…$` wrong).
- A roman numeral needs at least one space before it and nothing after it; its suffix is always `''`.
- New error text, PHP `CourseIdentity::NUMBER_ERROR` = JS `CATALOG_NUMBER_ERROR`: `The catalog number must be 1 to 7 letters or digits and start with a digit, e.g. 1100 or 1100A, or a roman numeral in capitals, e.g. I or II.`
- The other code messages ("Enter an alphabetic prefix and a catalog number that starts with a digit.", the "in separate fields" and "New subjects need…" ones) stay as they are.
- Every code that splits today splits exactly as today. No saved data changes; the import is untouched.
- PHP: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan …` (PSR-12). JS tests: `npm test`.
- No commits: the developer commits on `main` only when asked. Each task ends with its tests passing instead.

## Review Focus

- Lower-case numerals (`NSTP i`, typing `i` in the number box) — refused, with the new error text in the box. (Task 1, Task 2)
- Malformed numerals (`IIII`, `VV`, `XL`, `IL`) and a numeral with a suffix (`NSTP IA`, `NSTP I A`) — not a catalog number. (Task 1, Task 2)
- No space before the numeral (`NSTPI`, `CIVIL`) — never split. (Task 1, Task 2, Task 3)
- A roman numeral typed key by key into the prefix box (`NSTP I`) stays in the prefix box, and the resulting code `NSTP I` is still valid. (Task 2)
- An approved `NSTP I`: prefix locked (`MATH I` refused), number free (`NSTP II`, `NSTP 1100` accepted). (Task 1, Task 2)

---

### Task 1: Server rule (`CourseIdentity`)

**Files:**
- Modify: `app/Services/Curriculum/Validation/CourseIdentity.php` (constants at 10–13, `split()` 24–37, number check at 90)
- Test: `tests/Feature/CourseIdentityTest.php`

**Interfaces:**
- Produces: `CourseIdentity::ROMAN_NUMBER` (string const, the roman pattern), `CourseIdentity::CATALOG_NUMBER` (string const, the catalog number pattern), `CourseIdentity::split(string $code): ?array` (unchanged signature; roman codes now give `['prefix' => …, 'number' => 'I', 'suffix' => '']`). Task 2's sync test and Task 3 use these.

- [ ] **Step 1: Update the existing tests to the new rule**

In `CourseIdentityTest`:
- `NUMBER_ERROR` const → the new text from Global Constraints.
- `test_only_the_listed_source_rows_keep_their_prefix_locked`: replace the case `[[...$rows[2], 'code' => 'PATHFIT II'], 'rows.0.code', 'unusual format']` with `[[...$rows[2], 'code' => 'PATHFIT IIII'], 'rows.0.code', 'alphabetic prefix']`, and add
  `$this->assertSame('PATHFIT II', $service->validate([[...$rows[2], 'code' => 'PATHFIT II']], $original, 'draft', lockedIndexes: [1])[0]['code']);`
- `test_nonstandard_source_codes_are_preserved_and_new_codes_need_both_parts`: use `'AGRIC 4400A/4401A'` instead of `'NSTP I'` (both places), since `NSTP I` is no longer nonstandard.

- [ ] **Step 2: Add `test_roman_numeral_catalog_numbers_split_and_validate_like_any_other`**

```php
$service = app(CourseIdentity::class);
$this->assertSame(['prefix' => 'NSTP', 'number' => 'I', 'suffix' => ''], $service->split('NSTP I'));
$this->assertSame(['prefix' => 'NSTP', 'number' => 'II', 'suffix' => ''], $service->split('NSTP II'));
$this->assertSame(['prefix' => 'Nstp', 'number' => 'XXXVIII', 'suffix' => ''], $service->split('Nstp XXXVIII'));
$this->assertSame(['prefix' => 'GE ELEC', 'number' => 'IV', 'suffix' => ''], $service->split('GE ELEC IV'));
foreach (['NSTPI', 'CIVIL', 'NSTP', 'NSTP i', 'NSTP IIII', 'NSTP VV', 'NSTP XL', 'NSTP IL', 'NSTP IA', 'NSTP I A'] as $code) {
    $this->assertNull($service->split($code), $code);
}
// Digit codes split exactly as before.
$this->assertSame(['prefix' => 'BAFIL', 'number' => '4400', 'suffix' => ' A'], $service->split('BAFIL 4400 A'));
$this->assertSame(['prefix' => 'FTECH', 'number' => '4400B', 'suffix' => ''], $service->split('FTECH 4400B'));
$this->assertSame(['prefix' => 'CENGR', 'number' => '44_1', 'suffix' => ''], $service->split('CENGR 44_1'));
// New subjects may use one.
$this->assertSame('NSTP III', $service->validate([['code' => 'NSTP III']])[0]['code']);
$this->assertSame('NSTP III', $service->validate([['origin_token' => null, 'code' => 'NSTP III']], [], 'version-two')[0]['code']);
// An approved NSTP I (no lockedIndexes = all locked): number free, prefix locked.
$original = [['code' => 'NSTP I']];
$row = $service->editorRows('fish', $original)[0];
$this->assertSame('NSTP II', $service->validate([[...$row, 'code' => 'NSTP II']], $original, 'fish')[0]['code']);
$this->assertSame('NSTP 1100', $service->validate([[...$row, 'code' => 'NSTP 1100']], $original, 'fish')[0]['code']);
foreach ([[[...$row, 'code' => 'MATH I'], 'locked'], [['code' => 'NSTP i'], 'alphabetic prefix'], [['code' => 'NSTP IIII'], 'alphabetic prefix']] as [$input, $message]) {
    try {
        $service->validate([$input], isset($input['origin_token']) ? $original : [], isset($input['origin_token']) ? 'fish' : '');
        $this->fail('Accepted: '.$input['code']);
    } catch (ValidationException $exception) {
        $this->assertStringContainsString($message, $exception->errors()['rows.0.code'][0]);
    }
}
```

- [ ] **Step 3: Run the tests to see them fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CourseIdentityTest`
Expected: FAIL — `split('NSTP I')` returns null; the number error text differs.

- [ ] **Step 4: Implement in `CourseIdentity.php`**

- Add `public const ROMAN_NUMBER = '(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})';` and `public const CATALOG_NUMBER = '[0-9][A-Za-z0-9]{0,6}|'.self::ROMAN_NUMBER;`, and set `NUMBER_ERROR` to the new text.
- `split()`: when today's pattern does not match, try `'/^([A-Za-z][A-Za-z ]*?) +('.self::ROMAN_NUMBER.')$/D'` and return `['prefix' => trim($m[1]), 'number' => $m[2], 'suffix' => '']`; otherwise null. Extend the docblock with the roman form.
- Line 90: check the number with `'/^(?:'.self::CATALOG_NUMBER.')$/D'` instead of the inline pattern.

- [ ] **Step 5: Run the tests to see them pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CourseIdentityTest`
Expected: PASS.

---

### Task 2: Editor rule (`course-code.js`, Blade pattern)

**Files:**
- Modify: `public/js/entry/course-code.js` (header comment 1–7, `splitTypedPrefix` 12–15, constants 25–31, `catalogNumberCanBeTyped` 45–49, number check 69)
- Modify: `resources/views/curriculum/shared/entry/partials/subject-row.blade.php:34` (`pattern`)
- Test: `tests/js/course-code.test.js`, `tests/Feature/CourseIdentityTest.php` (sync test)

**Interfaces:**
- Consumes: `CourseIdentity::ROMAN_NUMBER`, `CourseIdentity::CATALOG_NUMBER` (Task 1).
- Produces: `export const ROMAN_NUMBER_PATTERN` (string), `CATALOG_NUMBER_PATTERN` (now the catalog number pattern), `CATALOG_NUMBER_ERROR` (new text); `splitCourseCode(code)` returns `{prefix, number, suffix: ''}` for roman codes; `splitTypedPrefix(value)` unchanged for roman (null). `entry-page.js` needs no change: an `NSTP I` row stops being "unusual", so its boxes fill with `NSTP` | `I` and the prefix locks when approved.

- [ ] **Step 1: Update the existing JS tests**

- Import `ROMAN_NUMBER_PATTERN` and `CATALOG_NUMBER_PATTERN` as well.
- Line 117: `assert.ok(courseCodeError('NSTP II', 'NSTP I'))` → `assert.equal(courseCodeError('NSTP II', 'NSTP I'), '')`.
- Line 143: `assert.match(courseCodeError('PATHFIT II', 'PATHFIT I', 'Checklist course', false), /unusual format/)` → `assert.equal(…, '')`.
- Line 161: expect the new error text.

- [ ] **Step 2: Add `test('a capital roman numeral is a catalog number, as in NSTP I', …)`**

```js
assert.deepEqual(splitCourseCode('NSTP I'), {prefix: 'NSTP', number: 'I', suffix: ''});
assert.deepEqual(splitCourseCode('Nstp XXXVIII'), {prefix: 'Nstp', number: 'XXXVIII', suffix: ''});
for (const code of ['NSTPI', 'CIVIL', 'NSTP i', 'NSTP IIII', 'NSTP VV', 'NSTP XL', 'NSTP IL', 'NSTP IA', 'NSTP I A']) {
    assert.equal(splitCourseCode(code), null, code);
    assert.ok(courseCodeError(code), code);
}
assert.equal(courseCodeError('NSTP III'), '');
assert.equal(courseCodeError('NSTP 1100', 'NSTP I'), '');
assert.match(courseCodeError('MATH I', 'NSTP I'), /locked/);
assert.equal(combineCourseCode('NSTP', 'II', 'NSTP I'), 'NSTP II');
// Typed in the prefix box, a numeral stays there (a prefix may have several words) and the code still validates.
assert.equal(splitTypedPrefix('NSTP I'), null);
assert.equal(splitTypedPrefix('GE ELEC IV'), null);
assert.equal(courseCodeError(combineCourseCode('NSTP I', '')), '');
for (const value of ['', 'I', 'II', 'III', 'IV', 'V', 'IX', 'X', 'XIV', 'XXXVIII', '1100A']) {
    assert.equal(catalogNumberCanBeTyped(value, false), true, value);
}
for (const value of ['i', 'IIII', 'VV', 'XL', 'IA', 'I1', 'XXXVIIII']) {
    assert.equal(catalogNumberCanBeTyped(value, false), false, value);
}
assert.equal(catalogNumberCanBeTyped('I', true), false);
const box = new RegExp(`^(?:${CATALOG_NUMBER_PATTERN})$`, 'v');
assert.ok(box.test('XXXVIII') && box.test('1100A') && !box.test('XL') && !box.test(''));
assert.equal(ROMAN_NUMBER_PATTERN, '(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})');
```

- [ ] **Step 3: Add the sync test to `CourseIdentityTest`: `test_the_editor_and_the_number_box_use_the_server_pattern`**

```php
$js = file_get_contents(base_path('public/js/entry/course-code.js'));
$this->assertStringContainsString("'".CourseIdentity::ROMAN_NUMBER."'", $js);
$this->assertStringContainsString("'".CourseIdentity::CATALOG_NUMBER."'", $js);
$this->assertStringContainsString("'".CourseIdentity::NUMBER_ERROR."'", $js);
$this->assertStringContainsString('pattern="'.CourseIdentity::CATALOG_NUMBER.'"',
    file_get_contents(resource_path('views/curriculum/shared/entry/partials/subject-row.blade.php')));
```

- [ ] **Step 4: Run the tests to see them fail**

Run: `npm test` and `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CourseIdentityTest`
Expected: FAIL — roman codes do not split, `ROMAN_NUMBER_PATTERN` is not exported, the sync test finds the old strings.

- [ ] **Step 5: Implement in `course-code.js` and the Blade row**

- Constants, written as single-quoted literals so the sync test finds them: `export const ROMAN_NUMBER_PATTERN = '(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})';`, `export const CATALOG_NUMBER_PATTERN = '[0-9][A-Za-z0-9]{0,6}|(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})';`, `CATALOG_NUMBER_ERROR` = the new text.
- `splitCourseCode`: after today's regex fails, try `new RegExp(`^([A-Za-z][A-Za-z ]*?) +(${ROMAN_NUMBER_PATTERN})$`)` → `{prefix: m[1].trim(), number: m[2], suffix: ''}`. Update the header comment ("Same rule as CourseIdentity::split()") to name the roman form.
- `splitTypedPrefix`: also return null when the split number does not start with a digit or underscore.
- `catalogNumberCanBeTyped` (non-slot): true for `''`, today's digit form, or `^(?:ROMAN_NUMBER_PATTERN)$` (every prefix of a valid numeral is itself valid).
- `courseCodeError` line 69: anchor as `^(?:${CATALOG_NUMBER_PATTERN})$`.
- `subject-row.blade.php:34`: `pattern="[0-9][A-Za-z0-9]{0,6}|(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})"`.

- [ ] **Step 6: Run the tests to see them pass**

Run: `npm test` and `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CourseIdentityTest`
Expected: PASS.

---

### Task 3: Catalog prefix, docs, full check

**Files:**
- Modify: `app/Services/Curriculum/Catalog/CatalogExplorer.php:206-210` (`prefix()`)
- Create: `tests/Unit/CatalogPrefixTest.php` (extends `PHPUnit\Framework\TestCase`)
- Modify: `docs/curriculum-module.md` (new top section)

**Interfaces:**
- Consumes: `CourseIdentity::split()`, `CourseIdentity::ROMAN_NUMBER` (Task 1).
- Produces: `CatalogExplorer::prefix(string $code): string` (unchanged signature).

- [ ] **Step 1: Write `test_a_roman_numeral_code_files_under_its_prefix_and_other_codes_keep_theirs`**

```php
$expected = [
    'NSTP I' => 'NSTP', 'NSTP II' => 'NSTP', 'Nstp XXXVIII' => 'Nstp',
    // Unchanged:
    'NSTP 1100' => 'NSTP', 'COMSCI 1100' => 'COMSCI', 'BAFIL 4400 A' => 'BAFIL', 'GE Elec 3' => 'GE Elec',
    'ITELEC 4____' => 'ITELEC', '_______' => '_______', 'AGRIC 4400A/4401A' => 'AGRIC',
    'Math Elective' => 'Math Elective', 'NSTPI' => 'NSTPI', 'NSTP IIII' => 'NSTP IIII',
];
foreach ($expected as $code => $prefix) {
    $this->assertSame($prefix, CatalogExplorer::prefix($code), $code);
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CatalogPrefixTest`
Expected: FAIL — `prefix('NSTP I')` is `'NSTP I'`.

- [ ] **Step 3: Implement `prefix()`**

Before today's rule: if `(new CourseIdentity())->split(trim($code))` gives a number matching `'/^(?:'.CourseIdentity::ROMAN_NUMBER.')$/D'`, return its prefix; otherwise today's rule, unchanged. Update the docblock.

- [ ] **Step 4: Run it to see it pass**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=CatalogPrefixTest`
Expected: PASS.

- [ ] **Step 5: Document it**

Add `## December 10 roman-numeral catalog numbers` above the first section of `docs/curriculum-module.md`: the request (BS Fisheries prints `NSTP I`, `NSTP II`; the developer chose "anyone, any subject"), the rule (capitals `I`–`XXXIX`, a space before, nothing after; the new error text), what the user sees (boxes `NSTP` | `I`, prefix locked once approved, number box accepts numerals, catalog lists them under `NSTP`), that typing a numeral in the prefix box keeps it there, the files (`CourseIdentity`, `course-code.js`, `subject-row.blade.php`, `CatalogExplorer::prefix`) and the spec link. No saved code changed.

- [ ] **Step 6: Full test run**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact` and `npm test`
Expected: all pass (PHP was 450 passed, 2 skipped before; now more).

- [ ] **Step 7: Read-only check on the local catalog**

A throwaway PHP script in the session scratchpad (not the repo; PowerShell 5.1 mangles quotes in `tinker --execute`)
that boots the app, loads `app(CatalogRepository::class)->load()`, maps each subject's code through
`CatalogExplorer::prefix()`, and prints the number of distinct prefixes and how many start with `NSTP I`.
Expected: `141 0` (143 prefixes before; no `NSTP I…` prefix left), unless curricula were edited meanwhile.
