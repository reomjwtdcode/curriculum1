<details class="border-t border-stone-100 px-5 py-4 sm:px-7" @if ($errors->has('version') || $errors->has('expected_version')) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-cobra-green focus-visible:outline-cobra-green">Set or reset version number</summary>
    <p id="version-help" class="mt-3 text-sm text-muted">Change this record's version number. Reset sets it to V1. Numbers used by deleted versions are available again; numbers used by other visible versions cannot be reused.</p>
    <form method="POST" action="{{ route('curricula.version.update', $record['id']) }}" class="mt-4 flex flex-wrap items-end gap-3">
        @csrf
        @method('PUT')
        <input type="hidden" name="expected_version" value="{{ $record['version'] }}" />
        <div>
            <label for="curriculum-version" class="field-label">Version number</label>
            <input id="curriculum-version" type="number" name="version" min="1" max="2147483647" step="1" required class="control" aria-describedby="version-help" value="{{ old('version', $record['version']) }}" />
        </div>
        <button type="submit" class="button-secondary">Set version</button>
    </form>
    <form method="POST" action="{{ route('curricula.version.update', $record['id']) }}" class="mt-3">
        @csrf
        @method('PUT')
        <input type="hidden" name="expected_version" value="{{ $record['version'] }}" />
        <input type="hidden" name="version" value="1" />
        <button type="submit" class="button-secondary" @disabled((int) $record['version'] === 1)>Reset to V1</button>
    </form>
    <x-ui.forms.field-error field="version" />
    <x-ui.forms.field-error field="expected_version" />
</details>
