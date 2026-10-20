<template data-row-template>
    <details data-row class="rounded-lg border border-stone-200 p-4">
        <summary
            data-row-summary
            class="text-cobra-green cursor-pointer text-sm font-semibold"
        ></summary>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['code' => 'Catalog code (required)', 'title' => 'Descriptive title (required)', 'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units', 'units' => 'Total units (required)', 'prerequisites' => 'Prerequisites', 'year_level' => 'Year level', 'semester' => 'Semester', 'elective_group' => 'Elective group', 'source_page' => 'PDF page'] as $field => $label)
                @continue ($mode === 'manual' && $field === 'source_page')
                <div>
                    @if ($field === 'prerequisites')
                        @include ('curriculum.entry.partials.prerequisite-fields')
                    @else
                        <label
                            data-row-label="{{ $field }}"
                            class="field-label"
                            >{{ $label }}</label
                        >
                        @if ($field === 'title')
                            <textarea
                                data-row-field="{{ $field }}"
                                class="control whitespace-pre-wrap"
                                rows="2"
                                maxlength="1000"
                            ></textarea>
                        @elseif (in_array($field, ['year_level', 'semester'], true))
                            <select data-row-field="{{ $field }}" class="control">
                                <option value="">Not assigned</option>
                                @if ($field === 'year_level')
                                    @for ($placementYear = 1; $placementYear <= 6; $placementYear++)
                                        <option value="{{ $placementYear }}">Year {{ $placementYear }}</option>
                                    @endfor
                                @else
                                    <option value="1">1st Semester</option>
                                    <option value="2">2nd Semester</option>
                                    <option value="3">Mid Year/Summer</option>
                                @endif
                            </select>
                        @else
                            <input
                                data-row-field="{{ $field }}"
                                class="control"
                                @if ($mode === 'manual' && $field === 'units') readonly aria-label="Total units, calculated from lecture and laboratory units" @endif
                                @if ($mode === 'manual' && in_array($field, ['lecture_units', 'laboratory_units'], true)) inputmode="decimal" @endif
                                @if (in_array($field, ['units', 'year_level', 'semester', 'source_page'], true)) type="number" min="{{ $field === 'units' ? 0 : 1 }}" step="{{ $field === 'units' ? 'any' : 1 }}" @else maxlength="{{ in_array($field, ['lecture_units', 'laboratory_units'], true) ? 40 : ($field === 'code' ? 100 : 255) }}" @endif
                            />
                            @if ($mode === 'manual' && $field === 'units')
                                <p class="mt-2 text-xs text-slate-500">Calculated from lecture + laboratory units.</p>
                            @endif
                        @endif
                    @endif
                </div>
            @endforeach
            <div>
                <label data-row-label="entry_type" class="field-label"
                    >Entry type</label
                >
                <select data-row-field="entry_type" class="control">
                    <option value="Checklist course">Checklist course</option>
                    <option value="Elective slot">
                        Elective slot (counts toward units)
                    </option>
                    <option value="Elective option">
                        Elective option (listed separately)
                    </option>
                </select>
            </div>
        </div>
        <button
            type="button"
            data-remove-row
            class="text-brand-brown mt-4 text-sm font-semibold hover:underline"
        >
            Remove this row
        </button>
    </details>
</template>
