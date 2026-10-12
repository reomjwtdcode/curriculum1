<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9" x-data="{ uploading: false, progress: 0 }">
    <a href="{{ url('/') }}" class="text-sm font-semibold text-cobra-green hover:underline">&larr; Back to curriculum explorer</a>
    <header class="mb-7 mt-6">
        <p class="eyebrow">CLSU &middot; Curriculum</p>
        <h1 class="mt-2 text-3xl font-semibold text-cobra-green">Import a curriculum</h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-slate-600">
            Choose a program and upload its curriculum document (Contents Noted).
            We will extract the Program of Study checklist for you to review. Each new curriculum starts at version 1.
        </p>
        <a href="{{ route('curricula.create') }}" class="mt-4 inline-block text-sm font-semibold text-cobra-green hover:underline">Different document format? Enter the checklist manually &rarr;</a>
    </header>

    <form wire:submit="extractChecklist" class="panel p-5 sm:p-7"
        x-on:livewire-upload-start="uploading = true"
        x-on:livewire-upload-finish="uploading = false"
        x-on:livewire-upload-error="uploading = false"
        x-on:livewire-upload-cancel="uploading = false"
        x-on:livewire-upload-progress="progress = $event.detail.progress">
        <h2 class="text-lg font-semibold text-cobra-green">1. Choose the program and document</h2>
        <fieldset wire:loading.attr="disabled" wire:target="extractChecklist,saveImport" class="mt-5 grid gap-5 sm:grid-cols-2">
            @include('curriculum.partials.program-major-fields', ['selectorPrefix' => 'import'])
            <div>
                <label for="import-title" class="field-label">Curriculum name (required)</label>
                <input id="import-title" wire:model.blur="title" class="control" maxlength="180"
                    placeholder="e.g. BSIT curriculum after CHEDRO review"
                    aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}" aria-describedby="title-error">
                <x-field-error field="title" />
            </div>
            <div>
                <label for="import-year" class="field-label">Effective year (optional)</label>
                <input id="import-year" wire:model.blur="effectiveYear" class="control" maxlength="40"
                    placeholder="Enter only if confirmed" aria-describedby="year-help effectiveYear-error">
                <p id="year-help" class="mt-2 text-xs text-slate-500">Leave blank if unconfirmed. The document date is not automatically its effective year.</p>
                <x-field-error field="effectiveYear" />
            </div>
            <div>
                <label for="curriculum-pdf" class="field-label">Curriculum PDF (required)</label>
                <input id="curriculum-pdf" type="file" wire:model="pdf" accept=".pdf,application/pdf"
                    class="control" aria-describedby="pdf-help pdf-error"
                    aria-invalid="{{ $errors->has('pdf') ? 'true' : 'false' }}">
                <p id="pdf-help" class="mt-2 text-xs text-slate-500">PDF with selectable text, up to 2 MB and 150 pages. The full document is retained privately.</p>
                <p x-cloak x-show="uploading" class="mt-2 text-sm text-cobra-green" role="status">Uploading: <span x-text="progress"></span>%</p>
                <x-field-error field="pdf" />
            </div>
            <details class="sm:col-span-2" @if ($errors->has('startPage') || $errors->has('endPage')) open @endif>
                <summary class="cursor-pointer text-sm font-semibold text-cobra-green">Optional: specify Program of Study pages</summary>
                <p class="mb-3 mt-3 text-xs text-slate-500">Leave both blank for automatic detection. Use the PDF viewer's page numbers and include continuation pages and elective lists.</p>
                <div class="grid max-w-md grid-cols-2 gap-4">
                    <div>
                        <label for="start-page" class="field-label">First page</label>
                        <input id="start-page" type="number" wire:model.blur="startPage" min="1" max="150" class="control" aria-describedby="startPage-error">
                        <x-field-error field="startPage" />
                    </div>
                    <div>
                        <label for="end-page" class="field-label">Last page</label>
                        <input id="end-page" type="number" wire:model.blur="endPage" min="1" max="150" class="control" aria-describedby="endPage-error">
                        <x-field-error field="endPage" />
                    </div>
                </div>
            </details>
        </fieldset>
        <div class="mt-6 flex flex-wrap items-center gap-4">
            <button type="submit" class="button-primary" x-bind:disabled="uploading" wire:loading.attr="disabled">
                Extract Program of Study
            </button>
            <span wire:loading wire:target="extractChecklist" class="text-sm text-slate-500" role="status">Reading the checklist. This may take up to a minute&hellip;</span>
        </div>
    </form>

    @if ($draftToken)
        <form wire:submit="saveImport" class="mt-7">
            <fieldset class="min-w-0" wire:loading.attr="disabled" wire:target="saveImport,extractChecklist">
                <section class="panel p-5 sm:p-7" aria-labelledby="review-heading">
                    <h2 id="review-heading" class="text-lg font-semibold text-cobra-green">2. Review the extracted checklist</h2>
                    <p class="mt-3 font-semibold text-slate-800">{{ $selectedProgram }}</p>
                    <p class="mt-2 text-sm text-slate-600">PDF pages {{ implode(', ', $pages) }} &middot; {{ $checklistCount }} checklist entries &middot; {{ $checklistUnits }} units &middot; {{ $optionCount }} elective options</p>
                    <p class="mt-3 text-sm leading-relaxed text-slate-500">Compare every row and semester total with your PDF. Open a row to correct extraction errors; retain spelling and values as printed. Blank cells and dashes are different. Summer / midyear uses semester 3.</p>
                    @if ($notes)
                        <div class="mt-4 rounded-lg border border-clsu-gold/40 bg-clsu-yellow/10 p-4 text-sm text-brand-brown" role="status">
                            <h3 class="font-semibold">Items to check</h3>
                            <ul class="mt-2 list-disc space-y-2 pl-5">
                                @foreach ($notes as $note)
                                    <li>Page {{ $note['page'] }}: {{ $note['message'] }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if ($errors->any())
                        <p class="mt-4 text-sm font-semibold text-brand-brown" role="alert">Check the highlighted fields. Open the rows below to see their errors.</p>
                    @endif
                    <x-field-error field="rows" />
                    <div class="mt-5 space-y-3">
                        @foreach ($reviewRows as $index => $row)
                            @include('curriculum.partials.import-row')
                        @endforeach
                    </div>
                    <button type="button" wire:click="addRow" wire:loading.attr="disabled" class="button-secondary mt-5">Add a missing row</button>
                </section>
                <section class="panel mt-5 p-5 sm:p-7" aria-labelledby="save-heading">
                    <h2 id="save-heading" class="text-lg font-semibold text-cobra-green">3. Save as version 1</h2>
                    <p class="mt-2 text-sm text-slate-500">This creates a new curriculum for the selected program. It does not replace, approve, or activate an existing curriculum.</p>
                    <label class="mt-5 flex items-start gap-3 text-sm text-slate-700">
                        <input type="checkbox" wire:model="reviewed" class="mt-1 h-4 w-4 shrink-0 accent-cobra-green" aria-describedby="reviewed-error">
                        <span>I checked the program, checklist rows, elective options, and unit totals against the uploaded PDF.</span>
                    </label>
                    <x-field-error field="reviewed" />
                    <div class="mt-5 flex items-center gap-4">
                        <button type="submit" wire:loading.attr="disabled" x-bind:disabled="uploading" class="button-primary">Save curriculum &middot; Version 1</button>
                        <span wire:loading wire:target="saveImport" class="text-sm text-slate-500" role="status">Saving curriculum&hellip;</span>
                    </div>
                </section>
            </fieldset>
        </form>
    @endif
</main>
