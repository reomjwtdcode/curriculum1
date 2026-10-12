<main class="mx-auto max-w-6xl px-5 py-8 sm:px-9">
    <a href="{{ url('/') }}" class="text-sm font-semibold text-cobra-green hover:underline">&larr; Back to curriculum explorer</a>
    <header class="mb-7 mt-6">
        <p class="eyebrow">CLSU &middot; Curriculum</p>
        <h1 class="mt-2 text-3xl font-semibold text-cobra-green">Enter a curriculum manually</h1>
        <p class="mt-3 max-w-3xl text-sm leading-relaxed text-slate-600">Copy the Program of Study checklist from your Contents Noted document. Choose its program, enter the subject rows, and review the totals before saving a new curriculum at version 1. A PDF is not required.</p>
        <p class="mt-2 text-xs text-slate-500">Keep this page open until you save. Unsaved entries are not retained after leaving or refreshing the page.</p>
        <a href="{{ route('curricula.import') }}" class="mt-4 inline-block text-sm font-semibold text-cobra-green hover:underline">Use PDF extraction instead &rarr;</a>
    </header>

    <form wire:submit="saveCurriculum">
        <fieldset class="min-w-0" wire:loading.attr="disabled" wire:target="saveCurriculum">
            <section class="panel p-5 sm:p-7" aria-labelledby="manual-program-heading">
                <h2 id="manual-program-heading" class="text-lg font-semibold text-cobra-green">1. Curriculum details</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    @include('curriculum.partials.program-major-fields', ['selectorPrefix' => 'manual'])
                    <div>
                        <label for="manual-title" class="field-label">Curriculum name (required)</label>
                        <input id="manual-title" wire:model.blur="title" class="control" maxlength="180" placeholder="Name from the Contents Noted document"
                            aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}" aria-describedby="title-error">
                        <x-field-error field="title" />
                    </div>
                    <div>
                        <label for="manual-year" class="field-label">Effective year (optional)</label>
                        <input id="manual-year" wire:model.blur="effectiveYear" class="control" maxlength="40" placeholder="Enter only if confirmed"
                            aria-invalid="{{ $errors->has('effectiveYear') ? 'true' : 'false' }}" aria-describedby="manual-year-help effectiveYear-error">
                        <p id="manual-year-help" class="mt-2 text-xs text-slate-500">Leave blank if unconfirmed. Do not use the document date as an assumed effective year.</p>
                        <x-field-error field="effectiveYear" />
                    </div>
                    <div>
                        <label for="manual-reference" class="field-label">Source document name or reference (optional)</label>
                        <input id="manual-reference" wire:model.blur="sourceReference" class="control" maxlength="255" placeholder="e.g. Contents Noted after CHEDRO review"
                            aria-invalid="{{ $errors->has('sourceReference') ? 'true' : 'false' }}" aria-describedby="sourceReference-error">
                        <x-field-error field="sourceReference" />
                    </div>
                </div>
            </section>

            <section class="panel mt-5 p-5 sm:p-7" aria-labelledby="manual-rows-heading">
                <h2 id="manual-rows-heading" class="text-lg font-semibold text-cobra-green">2. Program of Study rows</h2>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Enter codes, titles, prerequisites, and units as written. Keep blank cells and dashes distinct. Enter total units separately from lecture and laboratory units; fractional totals are supported.</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-500">Checklist courses and elective slots need a year level and semester. Use semester 3 for summer / midyear. List elective choices as <strong>Elective option</strong> with their group name; these choices do not add to checklist totals.</p>
                @if ($errors->any())
                    <p class="mt-4 text-sm font-semibold text-brand-brown" role="alert">Check the highlighted fields. Rows with errors are opened below.</p>
                @endif
                <x-field-error field="rows" />
                @if (! $reviewRows)
                    <p class="mt-5 rounded-lg bg-stone-50 p-4 text-sm text-slate-600">No rows yet. Add a checklist course or elective slot to begin.</p>
                @endif
                <div class="mt-5 space-y-3">
                    @foreach ($reviewRows as $index => $row)
                        @include('curriculum.partials.import-row', ['manual' => true])
                    @endforeach
                </div>
                <button type="button" wire:click="addRow" wire:loading.attr="disabled" class="button-secondary mt-5">Add subject or elective row</button>
            </section>

            <section class="panel mt-5 p-5 sm:p-7" aria-labelledby="manual-save-heading">
                <h2 id="manual-save-heading" class="text-lg font-semibold text-cobra-green">3. Review and save as version 1</h2>
                <p class="mt-3 font-semibold text-cobra-green" role="status">{{ $checklistCount }} checklist entries &middot; {{ $checklistUnits }} units &middot; {{ $optionCount }} elective {{ $optionCount === 1 ? 'option' : 'options' }}</p>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($semesterSummaries as $placement => $units)
                        <div class="rounded-lg bg-stone-50 p-3"><dt class="text-xs text-slate-500">{{ $placement }}</dt><dd class="mt-1 text-sm font-semibold text-cobra-green">{{ $units }} units</dd></div>
                    @endforeach
                </dl>
                <p class="mt-4 text-sm text-slate-500">Totals are calculated from the rows you entered; missing or invalid unit entries are excluded until corrected. Compare the completed totals with the document. Saving creates a new curriculum. It does not replace, approve, or activate an existing curriculum.</p>
                <label class="mt-5 flex items-start gap-3 text-sm text-slate-700">
                    <input type="checkbox" wire:model.live="reviewed" class="mt-1 h-4 w-4 shrink-0 accent-cobra-green" aria-describedby="reviewed-error">
                    <span>I checked the selected program, subject rows, elective options, and unit totals against the Program of Study.</span>
                </label>
                <x-field-error field="reviewed" />
                <div class="mt-5 flex flex-wrap items-center gap-4">
                    <button type="submit" wire:loading.attr="disabled" class="button-primary">Save curriculum &middot; Version 1</button>
                    <span wire:loading wire:target="saveCurriculum" class="text-sm text-slate-500" role="status">Saving curriculum&hellip;</span>
                </div>
            </section>
        </fieldset>
    </form>
</main>
