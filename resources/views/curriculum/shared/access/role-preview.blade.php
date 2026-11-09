<main class="mx-auto max-w-2xl px-5 py-12">
    <p class="context-label">Local development only</p>
    <h1 class="mt-3 text-3xl font-semibold">Preview curriculum roles</h1>
    <p class="mt-4 text-sm text-muted">These test identities are separate from CAIS credentials. A Department Chair has no program access until ADMIN assigns it.</p>
    <form
        method="POST"
        action="{{ route('curricula.preview.store') }}"
        class="panel mt-6 space-y-4 p-6"
    >
        @csrf
        <label for="preview-role" class="field-label">Test role</label>
        <select id="preview-role" name="role" class="control branded-select">
            <option value="admin">ADMIN</option>
            <option value="chair">Department Chair</option>
            <option value="oloi">OLOI</option>
        </select>
        <button class="button-primary" type="submit">Open role preview</button>
    </form>
</main>
