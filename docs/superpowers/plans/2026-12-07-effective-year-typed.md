# Effective Year: Type the Starting Year — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the Effective year dropdown on both entry forms with a box where the user types the first year (the second fills itself in), and let the server accept any school year.

**Architecture:** The saved value keeps the `2018-2019` format. A hidden `effectiveYear` field carries it, so every save path still sends the same field; a new ES module keeps the hidden field and the `– 2019` text in step with the visible box. `EffectiveYear::rules()` (used by every save) switches from a fixed list to a format check.

**Tech Stack:** Laravel 10, Blade, Tailwind, native ES modules (`public/js/`), PHPUnit, `node --test`.

**Spec:** `docs/superpowers/specs/2026-12-07-effective-year-typed-design.md`

## Global Constraints

- Valid value: blank, or `YYYY-YYYY` where both parts are four digits and the second is the first plus one. No other limit.
- Error message, exactly: `Enter the school year's first year as four digits, e.g. 2024.`
- Help text starts with `Type the first year, e.g. 2024.` followed by each form's existing sentence.
- PHP 8.4 via Herd: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan ...`. No Alpine/jQuery/Livewire.
- No commits: the user commits only when asked (CLAUDE.md). No database change.

## Review Focus

1. A partly typed year (`201`) then Save → the year error, never a silent save as "Not confirmed". (Task 2 helper test; Task 1 server test for `201`.)
2. Pasting `2018-2019` or typing a letter → only digits stay, first four kept (`2018`). (Task 2 test.)
3. Editing a saved curriculum → the box shows `2025`, the hidden field keeps `2025-2026`, and saving untouched keeps it. (Task 3 view test.)
4. Clearing the box → saved as blank ("Not confirmed"). (Task 2 test.)
5. First year `9999` → refused with the message (the second year would have five digits). (Task 1 test.)

---

### Task 1: Server rule accepts any school year

**Files:**
- Modify: `app/Services/Curriculum/Validation/EffectiveYear.php`
- Rename + modify: `tests/Feature/EffectiveYearDropdownTest.php` → `tests/Feature/EffectiveYearInputTest.php` (class `EffectiveYearInputTest`)

**Interfaces:**
- Produces: `EffectiveYear::rules(): array` (same signature, new rule), `EffectiveYear::MESSAGE` (the exact error message). `options()` stays until Task 3.

- [ ] **Step 1: Rename the test file and replace the two list tests and the refusal test**

Delete `test_the_list_runs_from_2024_2025_to_2035_2036` and `test_the_list_stays_two_school_years_ahead_after_2033`. Replace `test_a_year_outside_the_list_is_refused_everywhere_it_is_saved` with:

```php
public function test_any_school_year_is_accepted(): void
{
    foreach (['2018-2019', '1998-1999', '2050-2051'] as $year) {
        $id = $this->postJson('/curricula/manual', $this->form(['effectiveYear' => $year]))->assertOk()->json('data.id');
        $this->assertSame($year, $this->savedRecord($id)['effective_year']);
    }
}

public function test_a_malformed_year_is_refused_everywhere_it_is_saved(): void
{
    foreach (['2018', '201', '2018-2021', '2019-2018', '18-19', '9999-10000', '2024-2025 (test)'] as $year) {
        // manual, extract and drafts: same three calls as the old test, each asserting
        // assertUnprocessable()->assertJsonValidationErrors(['effectiveYear' => EffectiveYear::MESSAGE])
    }
    // revisions and Publisher::plan: same two checks as the old test, with '2018-2021'
}
```

Keep the old test's three POST calls, the revision POST and the `Publisher::plan` try/catch, only swapping the values and asserting the message.

- [ ] **Step 2: Run, expect failures**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EffectiveYearInputTest`
Expected: FAIL. `1998-1999` and `2050-2051` are refused, and the message differs.

- [ ] **Step 3: Rewrite `rules()`**

`['nullable', 'string', <closure>]`. The closure fails with `self::MESSAGE` unless the value matches `/^(\d{4})-(\d{4})$/D` and the second year is the first plus one. Update the class docblock: any school year, blank means not confirmed.

- [ ] **Step 4: Run, expect pass**

Same command. Expected: PASS. The two view tests still pass, because the dropdown is untouched until Task 3.

---

### Task 2: Effective-year helper module

**Files:**
- Create: `public/js/entry/effective-year.js`
- Test: `tests/js/effective-year.test.js`

**Interfaces:**
- Produces:
  - `cleanFirstYear(text: string): string`: digits only, first four.
  - `effectiveYearValue(firstYear: string): string`: `''` if blank; `'2018-2019'` if four digits; otherwise the text as typed, so the server refuses it.
  - `secondYearOf(firstYear: string): string`: `'2019'` for four digits, else `''`.
  - `firstYearOf(value: string | null | undefined): string`: `'2018'` from `'2018-2019'`, else `''`.
  - `mountEffectiveYear(root: ParentNode): { set(value: string): void } | null`. It finds `[data-effective-year]` in `root`, or returns `null`. On `input` in `[data-effective-year-first]`, it cleans the box, sets the hidden `[name="effectiveYear"]` to `effectiveYearValue(box)`, and sets `[data-effective-year-second]` to `– ${second}`, or `''` when there is no second year. `set(value)` fills all three from a saved value.

- [ ] **Step 1: Write the failing test**

```js
test('typed first year becomes the saved school year', () => {
    assert.equal(effectiveYearValue('2018'), '2018-2019');
    assert.equal(effectiveYearValue('1998'), '1998-1999');
    assert.equal(effectiveYearValue(''), '');
    assert.equal(effectiveYearValue('201'), '201');            // Review Focus 1: refused by the server, never blank
    assert.equal(effectiveYearValue('9999'), '9999-10000');    // Review Focus 5: refused by the server
});
test('the box keeps only the first four digits', () => {
    assert.equal(cleanFirstYear('2018-2019'), '2018');         // Review Focus 2
    assert.equal(cleanFirstYear('20a1'), '201');
    assert.equal(cleanFirstYear(' 2018 '), '2018');
});
test('second year and saved first year', () => {
    assert.equal(secondYearOf('2018'), '2019');
    assert.equal(secondYearOf('201'), '');
    assert.equal(firstYearOf('2025-2026'), '2025');            // Review Focus 3
    assert.equal(firstYearOf(''), '');
    assert.equal(firstYearOf(null), '');
});
```

- [ ] **Step 2: Run, expect failure**

Run: `node --test tests/js/effective-year.test.js`
Expected: FAIL, because the module doesn't exist.

- [ ] **Step 3: Implement the five exports in `public/js/entry/effective-year.js`**

- [ ] **Step 4: Run, expect pass**

Same command. Expected: `# fail 0`.

---

### Task 3: Both forms use the typed box

**Files:**
- Create: `resources/views/curriculum/shared/entry/partials/effective-year.blade.php`
- Modify: `resources/views/curriculum/shared/entry/manual.blade.php:103-121` and `resources/views/curriculum/chair/entry/import.blade.php:61-78`. Each replaces its field `<div>` with the partial.
- Modify: `app/Factories/Curriculum/PageFactory.php`: remove both `'effectiveYearOptions'` lines and the now-unused `EffectiveYear` constructor argument and import. Remove `options()` and the two option constants from `EffectiveYear.php`.
- Modify: `public/js/entry/entry-page.js`. Import `mountEffectiveYear` and call `const effectiveYear = mountEffectiveYear(root);` during setup. In the working-draft restore loop (around line 1047), drop `"effectiveYear"` from the field list and call `effectiveYear?.set(saved.effectiveYear ?? "")`. In the `input` listener's last branch (around line 732), treat `input.matches("[data-effective-year-first]")` like a named field, so it still resets the review and the preview.
- Modify: `public/js/shared/http.js` `showErrors()`. When the matched input is hidden and inside `[data-effective-year]`, mark and focus `[data-effective-year-first]` instead, next to the existing code-part case.
- Test: `tests/Feature/EffectiveYearInputTest.php`

**Interfaces:**
- Consumes: `mountEffectiveYear` (Task 2), `EffectiveYear::rules()` (Task 1).
- Produces: the partial `@include('curriculum.shared.entry.partials.effective-year', ['id' => string, 'helpId' => string, 'help' => string, 'value' => string])`. It renders:
  - the label `Effective year (optional)`, for `$id`;
  - the visible `<input id="{{ $id }}" data-effective-year-first type="text" inputmode="numeric" maxlength="4" autocomplete="off" value="{{ first four characters of $value }}">`, with `aria-describedby="{{ $helpId }} effectiveYear-error"` and `aria-invalid` from `$errors`;
  - `<span data-effective-year-second aria-live="polite">`, holding `– {second}` when `$value` is set;
  - `<input type="hidden" name="effectiveYear" value="{{ $value }}">`;
  - the help `<p id="{{ $helpId }}">Type the first year, e.g. 2024. {{ $help }}</p>`;
  - `<x-ui.forms.field-error field="effectiveYear" />`.

  All of it sits inside `<div data-effective-year>`. Manual passes `manual-year`, `manual-year-help`, its existing help sentence and `$revision['effective_year'] ?? ''`. Import passes `import-year`, `year-help`, its existing sentence and `''`.

- [ ] **Step 1: Replace the two view tests**

```php
public function test_both_entry_forms_show_a_typed_first_year_box(): void
{
    foreach (['/curricula/create' => 'manual-year', '/curricula/import' => 'import-year'] as $url => $id) {
        $html = $this->get($url)->assertOk()->assertDontSee('<select id="'.$id.'"', false)
            ->assertDontSee('<option value="">Not confirmed</option>', false)
            ->assertSee('Type the first year, e.g. 2024.')->getContent();
        $this->assertMatchesRegularExpression('/<input\s+id="'.$id.'"\s+data-effective-year-first/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="effectiveYear" value=""/', $html);
    }
}

public function test_the_saved_year_fills_the_box_when_the_curriculum_is_edited(): void
{
    $id = $this->postJson('/curricula/manual', $this->form(['effectiveYear' => '2025-2026']))->assertOk()->json('data.id');
    $html = $this->get('/curricula/'.$id.'/edit')->assertOk()->getContent();
    $this->assertMatchesRegularExpression('/data-effective-year-first[^>]*value="2025"/', $html);
    $this->assertStringContainsString('name="effectiveYear" value="2025-2026"', $html);
    $this->assertStringContainsString('– 2026', $html);
}
```

Update the class docblock: typed first year (Dec 7, 2026), any school year.

- [ ] **Step 2: Run, expect failure**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact --filter=EffectiveYearInputTest`
Expected: the two new tests FAIL, because the dropdown is still rendered.

- [ ] **Step 3: Add the partial, use it in both forms, remove `options()`, and wire `entry-page.js` and `http.js` as listed above**

- [ ] **Step 4: Run, expect pass**

Same command. Expected: PASS.

- [ ] **Step 5: Look for leftovers**

Run a search for `effectiveYearOptions` and `->options()` on `EffectiveYear` in `app/`, `resources/` and `tests/`.
Expected: no matches.

---

### Task 4: Docs and full test run

**Files:**
- Modify: `docs/curriculum-module.md`. Add a "December 7 effective year: type the first year" section at the top (what changed, why, the rule, the user's choices B and no limit). Replace the paragraph starting "Effective year is a dropdown on both entry forms" with the new behaviour.
- Modify: `MD/Codebase_Explained.md`, the "Effective year choices" row. It becomes: Effective year box and save rule → `Validation/EffectiveYear`, `entry/partials/effective-year.blade.php`, `public/js/entry/effective-year.js`.

- [ ] **Step 1: Update both docs**

- [ ] **Step 2: Run all JS tests**

Run: `npm test`
Expected: `# fail 0`.

- [ ] **Step 3: Run all PHP tests**

Run: `& "C:\Users\NitroV\.config\herd\bin\php84\php.exe" artisan test --compact`
Expected: 0 failed (2 skipped is the current baseline).

- [ ] **Step 4: Check it in the browser**

Open `/curricula/create`, type `2018`, and confirm `– 2019` appears. Save an unfinished draft, reopen it, and confirm the box shows `2018`. Type `201` and save; the year error should show with the cursor in the box.

---

## Revision (Dec 7): two boxes

Built after the first version, on the user's request; see the spec's "Revision" section. Tests changed with it:
`EffectiveYearInputTest` (later-second-year accepted incl. `2024-2026`; `FORMAT_MESSAGE` and `ORDER_MESSAGE` cases;
two boxes with no `maxlength`; edit fills both boxes) and `tests/js/effective-year.test.js` (`cleanYear`,
`splitYears`, `effectiveYearValue`, `yearsOf`, `effectiveYearProblem`, and `mountEffectiveYear` with fake elements).
