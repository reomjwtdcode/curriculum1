{{--
    Effective year on both entry forms (Dec 7, 2026): two boxes, one per year, digits only
    (public/js/entry/effective-year.js). The hidden field carries the saved value, e.g. 2024-2025.
    Expects: $id (the first box's id), $helpId, $help (the form's own help sentence), $value (saved value or '').
    No maxlength on the boxes: the script cleans pasted text first ("SY 2018-2019" fills both).
--}}
@php
    [$firstYear, $secondYear] = preg_match('/^(\d{4})-(\d{4})$/', $value, $match) ? [$match[1], $match[2]] : ['', ''];
    $invalid = $errors->has('effectiveYear') ? 'true' : 'false';
@endphp
<fieldset data-effective-year>
    <legend class="field-label">Effective year (optional)</legend>
    <div class="flex items-center gap-3">
        <div class="w-32">
            <input
                id="{{ $id }}"
                data-effective-year-first
                type="text"
                inputmode="numeric"
                autocomplete="off"
                aria-label="First year"
                placeholder="e.g. 2024"
                class="control"
                value="{{ $firstYear }}"
                aria-invalid="{{ $invalid }}"
                aria-describedby="{{ $helpId }} effectiveYear-error"
            />
        </div>
        <span class="text-sm text-ink" aria-hidden="true">–</span>
        <div class="w-32">
            <input
                id="{{ $id }}-second"
                data-effective-year-second
                type="text"
                inputmode="numeric"
                autocomplete="off"
                aria-label="Second year"
                placeholder="e.g. 2025"
                class="control"
                value="{{ $secondYear }}"
                aria-invalid="{{ $invalid }}"
                aria-describedby="{{ $helpId }} effectiveYear-error"
            />
        </div>
    </div>
    <input type="hidden" name="effectiveYear" value="{{ $value }}" />
    <p id="{{ $helpId }}" class="mt-2 text-xs text-muted">Type both years, e.g. 2024 and 2025. {{ $help }}</p>
    <x-ui.forms.field-error field="effectiveYear" />
</fieldset>
