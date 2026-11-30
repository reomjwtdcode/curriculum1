<template data-row-template>
    {{-- @container: the fields follow this card's width (semesters sit two to a row on wide screens), not the screen's. --}}
    <details data-row class="@container rounded-lg border border-stone-200 p-4">
        <summary
            data-row-summary
            class="text-cobra-green cursor-pointer text-sm font-semibold"
        ></summary>
        <div class="mt-4 grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3">
            @foreach (['code' => 'Catalog code (required)', 'title' => 'Descriptive title (required)', 'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units', 'units' => 'Total units (required)', 'prerequisites' => 'Prerequisites', 'year_level' => 'Year level', 'semester' => 'Semester', 'elective_group' => 'Elective choices for', 'specialization' => 'Major / Specialization (choice only)', 'source_page' => 'PDF page'] as $field => $label)
                @continue ($mode === 'manual' && $field === 'source_page')
                <div>
                    @if ($field === 'prerequisites')
                        @include ('curriculum.shared.entry.partials.prerequisite-fields')
                    @elseif ($field === 'code')
                        <div class="grid grid-cols-2 gap-3">
                            <label class="field-label"
                                >Alphabetic prefix
                                <input
                                    data-code-part="prefix"
                                    class="control mt-2"
                                    type="text"
                                    maxlength="80"
                                    placeholder="e.g. COMSCI"
                                />
                            </label>
                            <label class="field-label"
                                ><span data-code-number-label
                                    >Catalog number</span
                                >
                                <input
                                    data-code-part="number"
                                    class="control mt-2"
                                    type="text"
                                    pattern="[0-9][A-Za-z0-9]{0,6}"
                                    minlength="1"
                                    maxlength="7"
                                    placeholder="e.g. 1100 or 1100A"
                                />
                                <span
                                    data-code-number-hint
                                    class="text-muted mt-1 block text-xs"
                                    >Enter 1 to 7 letters or digits, starting with a digit.</span
                                >
                            </label>
                        </div>
                        <input type="hidden" data-row-field="code" />
                        <p data-code-format-note class="mt-2 text-xs text-muted"></p>
                        <p data-code-error class="text-brand-brown mt-2 text-sm font-semibold" role="alert" hidden></p>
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
                            <select
                                data-row-field="{{ $field }}"
                                class="control"
                            >
                                <option value="">Not assigned</option>
                                @if ($field === 'year_level')
                                    @for ($placementYear = 1; $placementYear <= 6; $placementYear++)
                                        <option value="{{ $placementYear }}">
                                            Year {{ $placementYear }}
                                        </option>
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
                                @if ($field === 'specialization') list="curriculum-specialization-choices" @endif
                                class="control"
                                @if ($mode === 'manual' && $field === 'units') readonly aria-label="Total units, calculated from lecture and laboratory units" @endif
                                @if (in_array($field, ['lecture_units', 'laboratory_units', 'units'], true))
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="2"
                                    pattern="(?:[0-9]|0[0-9]|1[0-2])"
                                    title="Required: whole numbers from 0 to 12. Enter 0 if none."
                                    required
                                @elseif ($field === 'source_page')
                                    type="number"
                                    min="1"
                                    step="1"
                                @else
                                    maxlength="{{ in_array($field, ['code', 'specialization'], true) ? 100 : 255 }}"
                                @endif
                            />
                            @if ($field === 'elective_group')
                                <p class="mt-2 text-xs text-muted">Use the same group on the elective slot and its choices, for example Professional Elective 1. Leave blank for a regular subject.</p>
                            @elseif ($field === 'specialization')
                                <p class="mt-2 text-xs text-muted">For a shared checklist, enter the major or specialization this elective choice belongs to. This does not create a separate curriculum.</p>
                            @endif
                            @if ($mode === 'manual' && $field === 'units')
                                <p class="mt-2 text-xs text-muted">Lecture + laboratory units. Maximum total: 12 units.</p>
                            @elseif ($field === 'units')
                                <p class="mt-2 text-xs text-muted">Updates to lecture + laboratory when you change either. You can still type the printed total.</p>
                            @endif
                            @if ($field === 'units')
                                <p data-unit-limit-error class="text-brand-brown mt-2 text-sm font-semibold" role="alert" hidden></p>
                                <p data-zero-unit-warning class="border-clsu-gold/40 bg-clsu-yellow/10 text-brand-brown mt-2 rounded-lg border p-3 text-sm" role="status" hidden></p>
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
                        Elective option (not counted in totals)
                    </option>
                </select>
            </div>
        </div>
        <details
            data-source-values
            class="mt-4 rounded-lg bg-stone-50 p-3 text-sm"
            hidden
        >
            <summary class="cursor-pointer font-semibold">
                Original extracted values
            </summary>
            <p data-source-values-text class="mt-2 whitespace-pre-wrap"></p>
        </details>
        <button
            type="button"
            data-remove-row
            class="text-brand-brown mt-4 text-sm font-semibold hover:underline"
        >
            Remove this row
        </button>
    </details>
</template>
