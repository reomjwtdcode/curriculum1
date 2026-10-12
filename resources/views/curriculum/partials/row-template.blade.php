<template data-row-template>
    <details data-row class="rounded-lg border border-stone-200 p-4">
        <summary data-row-summary class="cursor-pointer text-sm font-semibold text-cobra-green"></summary>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['code' => 'Catalog code (required)', 'title' => 'Descriptive title (required)', 'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units', 'units' => 'Total units (required)', 'prerequisites' => 'Prerequisites', 'year_level' => 'Year level', 'semester' => 'Semester', 'elective_group' => 'Elective group', 'source_page' => 'PDF page'] as $field => $label)
                @continue($mode === 'manual' && $field === 'source_page')
                <div>
                    <label data-row-label="{{ $field }}" class="field-label">{{ $label }}</label>
                    @if (in_array($field, ['title', 'prerequisites'], true))
                        <textarea data-row-field="{{ $field }}" class="control whitespace-pre-wrap" rows="2" maxlength="{{ $field === 'title' ? 1000 : 2000 }}"></textarea>
                    @else
                        <input data-row-field="{{ $field }}" class="control"
                            @if (in_array($field, ['units', 'year_level', 'semester', 'source_page'], true)) type="number" min="{{ $field === 'units' ? 0 : 1 }}" step="{{ $field === 'units' ? 'any' : 1 }}" @else maxlength="{{ in_array($field, ['lecture_units', 'laboratory_units'], true) ? 40 : ($field === 'code' ? 100 : 255) }}" @endif>
                    @endif
                </div>
            @endforeach
            <div>
                <label data-row-label="entry_type" class="field-label">Entry type</label>
                <select data-row-field="entry_type" class="control">
                    <option value="Checklist course">Checklist course</option>
                    <option value="Elective slot">Elective slot (counts toward units)</option>
                    <option value="Elective option">Elective option (listed separately)</option>
                </select>
            </div>
        </div>
        <button type="button" data-remove-row class="mt-4 text-sm font-semibold text-brand-brown hover:underline">Remove this row</button>
    </details>
</template>
