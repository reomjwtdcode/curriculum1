<details class="rounded-lg border border-stone-200 p-4" wire:key="{{ $draftToken }}-{{ $rowRevision ?? 0 }}-row-{{ $index }}" @if ($errors->has('rows.'.$index.'.*') || (($manual ?? false) && blank($row['code'] ?? null))) open @endif>
    <summary class="cursor-pointer text-sm text-slate-700">
        <span class="font-semibold text-cobra-green">Row {{ $loop->iteration }}</span>
        @if (is_array($row))
            &middot; {{ is_string($row['code'] ?? null) ? $row['code'] : '' }}
            &middot; {{ is_string($row['title'] ?? null) ? $row['title'] : '' }}
            @if (is_numeric($row['units'] ?? null))
                <span class="ml-2 text-xs text-slate-500">{{ $row['units'] }} units</span>
            @endif
        @endif
    </summary>
    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach (['code' => 'Catalog code', 'title' => 'Descriptive title', 'lecture_units' => 'Lecture units', 'laboratory_units' => 'Laboratory units', 'units' => 'Total units', 'prerequisites' => 'Prerequisites', 'year_level' => 'Year level', 'semester' => 'Semester', 'elective_group' => 'Elective group', 'source_page' => 'PDF page'] as $field => $label)
            @continue(($manual ?? false) && $field === 'source_page')
            <div>
                <label for="row-{{ $index }}-{{ $field }}" class="field-label">{{ $label }}{{ in_array($field, ['code', 'title', 'units'], true) ? ' (required)' : '' }}</label>
                @if (in_array($field, ['title', 'prerequisites'], true))
                    <textarea id="row-{{ $index }}-{{ $field }}" wire:model.blur="rows.{{ $index }}.{{ $field }}"
                        class="control whitespace-pre-wrap" rows="2"
                        aria-invalid="{{ $errors->has('rows.'.$index.'.'.$field) ? 'true' : 'false' }}"
                        aria-describedby="rows.{{ $index }}.{{ $field }}-error"></textarea>
                @else
                    <input id="row-{{ $index }}-{{ $field }}" wire:model.blur="rows.{{ $index }}.{{ $field }}" class="control"
                        @if (in_array($field, ['units', 'year_level', 'semester', 'source_page'], true))
                            type="number" min="{{ $field === 'units' ? 0 : 1 }}" step="{{ $field === 'units' ? 'any' : 1 }}"
                        @endif
                        aria-invalid="{{ $errors->has('rows.'.$index.'.'.$field) ? 'true' : 'false' }}"
                        aria-describedby="rows.{{ $index }}.{{ $field }}-error">
                @endif
                <x-field-error :field="'rows.'.$index.'.'.$field" />
            </div>
        @endforeach
        <div>
            <label for="row-{{ $index }}-type" class="field-label">Entry type</label>
            <select id="row-{{ $index }}-type" wire:model.blur="rows.{{ $index }}.entry_type" class="control" aria-describedby="rows.{{ $index }}.entry_type-error">
                <option value="Checklist course">Checklist course</option>
                <option value="Elective slot">Elective slot (counts toward units)</option>
                <option value="Elective option">Elective option (listed separately)</option>
            </select>
            <x-field-error :field="'rows.'.$index.'.entry_type'" />
        </div>
    </div>
    <button type="button" wire:click="removeRow({{ $index }})" wire:loading.attr="disabled"
        wire:confirm="Remove this row? Any unsaved values in it will be lost."
        class="mt-4 text-sm font-semibold text-brand-brown hover:underline">{{ ($manual ?? false) ? 'Remove this row' : 'Remove this extracted row' }}</button>
</details>
