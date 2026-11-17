@php
    $majorRows = old('majors', $programRequest?->majorFields() ?? []);
    $majorRows = is_array($majorRows) ? array_values(array_filter($majorRows, 'is_array')) : [];
    if ($majorRows === []) {
        $majorRows = [['id' => '', 'name' => '']];
    }
@endphp
<fieldset data-program-majors class="rounded-xl border border-stone-200 bg-stone-50/50 p-4 sm:p-5">
    <legend class="px-1 text-sm font-semibold text-cobra-green">Majors / Tracks (optional)</legend>
    <p class="mb-4 text-sm leading-relaxed text-muted">Add each major or track separately. Use letters and spaces only, without numbers or special characters. Leave this section empty if the program has none.</p>
    <div data-major-rows class="space-y-3">
        @foreach ($majorRows as $index => $fields)
            <div data-major-row class="rounded-lg border border-stone-200 bg-white p-3">
                <input data-major-id type="hidden" name="majors[{{ $index }}][id]" value="{{ is_string($fields['id'] ?? null) ? $fields['id'] : '' }}">
                <label data-major-label for="program-major-{{ $index }}" class="field-label">Major / Track {{ $index + 1 }}</label>
                <div class="flex items-start gap-3">
                    <input data-major-name pattern="[\p{L}\p{M} ]+" title="Use letters and spaces only; no numbers or special characters." id="program-major-{{ $index }}" name="majors[{{ $index }}][name]" class="control min-w-0 flex-1" maxlength="100" placeholder="e.g. Biotechnology" value="{{ is_string($fields['name'] ?? null) ? $fields['name'] : '' }}" aria-describedby="majors.{{ $index }}.name-error">
                    <button data-remove-major type="button" class="button-secondary shrink-0 text-brand-brown" aria-label="Remove major {{ $index + 1 }}">Remove</button>
                </div>
                <x-ui.forms.field-error :field="'majors.'.$index.'.name'" />
                <x-ui.forms.field-error :field="'majors.'.$index.'.id'" />
            </div>
        @endforeach
    </div>
    <template data-major-template>
        <div data-major-row class="rounded-lg border border-stone-200 bg-white p-3">
            <input data-major-id type="hidden" value="">
            <label data-major-label class="field-label">Major / Track</label>
            <div class="flex items-start gap-3">
                <input data-major-name pattern="[\p{L}\p{M} ]+" title="Use letters and spaces only; no numbers or special characters." class="control min-w-0 flex-1" maxlength="100" placeholder="e.g. Biotechnology">
                <button data-remove-major type="button" class="button-secondary shrink-0 text-brand-brown">Remove</button>
            </div>
        </div>
    </template>
    <button data-add-major type="button" class="button-secondary mt-4">+ Add major</button>
    <p data-major-limit role="status" class="mt-2 text-xs text-muted" hidden>Maximum of 50 majors per program request.</p>
    <x-ui.forms.field-error field="majors" />
    <noscript><p class="mt-3 text-xs text-brand-brown">Enable JavaScript to add more major fields.</p></noscript>
</fieldset>
