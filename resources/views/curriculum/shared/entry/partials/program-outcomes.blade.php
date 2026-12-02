<section class="panel mt-5 p-5 sm:p-7" aria-labelledby="outcomes-heading" data-outcome-editor data-step="2">
    <h2 id="outcomes-heading" class="text-cobra-green text-lg font-semibold">2. Program components</h2>
    <p class="mt-3 max-w-3xl text-sm text-muted">Define the objectives and outcome statements first, then complete their relationship tables. These are saved and approved with the checklist.</p>
    <p data-selection-lock="entering program components" role="status" class="mt-3 text-sm text-brand-brown">{{ ($fixedCollege ?? null) ? 'Select a program' : 'Select a college and program' }} before entering program components.</p>
    <div class="entry-preview-layout">
    <fieldset data-entry-controls disabled class="min-w-0">
        <section class="mt-6" aria-labelledby="peo-heading">
            <h3 id="peo-heading" class="text-lg font-semibold text-ink">Program Educational Objectives</h3>
            <p class="mt-2 text-sm text-muted">Add the PEOs in document order. Their number determines the columns in the relationship tables.</p>
            <div class="component-heading-fields mt-4">
                <div>
                    <label for="peo-section-number" class="field-label">Section number (optional)</label>
                    <input id="peo-section-number" name="programObjectives.number" data-objective-number class="control" maxlength="32" placeholder="e.g. 3.1" />
                    <x-ui.forms.field-error field="programObjectives.number" />
                </div>
                <div>
                    <label for="peo-section-heading" class="field-label">Section heading</label>
                    <input id="peo-section-heading" name="programObjectives.title" data-objective-title class="control" maxlength="255" placeholder="e.g. Program Educational Objectives" />
                    <x-ui.forms.field-error field="programObjectives.title" />
                </div>
            </div>
            <label for="peo-introduction" class="field-label mt-4">Introduction (optional)</label>
            <textarea id="peo-introduction" name="programObjectives.introduction" data-objective-introduction class="control" rows="2" maxlength="4000"></textarea>
            <x-ui.forms.field-error field="programObjectives.introduction" />
            <x-ui.forms.field-error field="programObjectives" />
            <x-ui.forms.field-error field="programObjectives.items" />
            <div data-objective-rows class="mt-4 space-y-5"></div>
            <p data-objective-empty class="mt-3 text-sm text-muted">No PEOs entered. Add the first objective to begin.</p>
            <button type="button" data-add-objective class="button-secondary mt-4">Add PEO</button>
            <p data-component-counts class="mt-3 text-sm text-muted" role="status"></p>
        </section>
        <section class="mt-7 border-t border-workspace-line pt-6" aria-labelledby="outcome-statements-heading">
            <h3 id="outcome-statements-heading" class="text-lg font-semibold text-ink">Program Outcomes</h3>
            <p class="mt-2 text-sm text-muted">Create the outcome sections from your document, then add their statements. You choose each section's heading, optional number and order.</p>
            <div class="component-section-number mt-4">
                <label for="outcome-section-number" class="field-label">Section number (optional)</label>
                <input id="outcome-section-number" name="programObjectives.outcome_number" data-outcome-number class="control" maxlength="32" placeholder="e.g. 3.2" />
                <x-ui.forms.field-error field="programObjectives.outcome_number" />
            </div>
            <label for="outcome-introduction" class="field-label mt-4">Introduction (optional)</label>
            <textarea id="outcome-introduction" name="programObjectives.outcome_introduction" data-outcome-introduction class="control" rows="2" maxlength="4000"></textarea>
            <x-ui.forms.field-error field="programObjectives.outcome_introduction" />
            <x-ui.forms.field-error field="programOutcomes" />
            <x-ui.forms.field-error field="programObjectives.sections" />
            <div data-outcome-sections class="mt-5 space-y-6"></div>
            <p data-sections-empty class="mt-4 text-sm text-muted">No outcome sections yet. Add a section and enter its heading to begin.</p>
            <button type="button" data-add-outcome-section class="button-secondary mt-4">Add outcome section</button>
        </section>
        <section class="mt-7 border-t border-workspace-line pt-6" aria-labelledby="outcome-relationships-heading">
            <h3 id="outcome-relationships-heading" class="text-lg font-semibold text-ink">Program outcomes and their relationship with the PEOs</h3>
            <p class="mt-2 text-sm text-muted">The outcome statements entered above appear here automatically. Check the PEOs supported by each outcome. Every outcome needs at least one checked PEO before submission. Incomplete drafts can be saved.</p>
            <div data-outcome-matrices></div>
        </section>
    </fieldset>
    @include ('curriculum.shared.entry.partials.live-preview', ['part' => 'components', 'url' => route('curricula.preview.components')])
    </div>
    <template data-outcome-section-template>
        <section data-outcome-group class="border-t border-workspace-line pt-5">
            <h4 data-section-heading class="break-words font-semibold text-ink"></h4>
            <div class="component-heading-fields mt-3">
                <div>
                    <label data-section-label="number" class="field-label">Section number (optional)</label>
                    <input data-section-field="number" class="control" maxlength="32" placeholder="e.g. 3.2.1" />
                    <p data-section-error="number" class="mt-2 text-sm text-brand-brown" hidden></p>
                </div>
                <div class="min-w-0">
                    <label data-section-label="title" class="field-label">Section heading</label>
                    <input data-section-field="title" class="control" maxlength="255" placeholder="Enter the heading from your document" />
                    <p data-section-error="title" class="mt-2 text-sm text-brand-brown" hidden></p>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" data-move-section="-1" class="button-secondary">Move up</button>
                <button type="button" data-move-section="1" class="button-secondary">Move down</button>
                <button type="button" data-remove-section class="button-secondary">Remove section</button>
            </div>
            <p data-section-rows-error class="mt-2 text-sm text-brand-brown" hidden></p>
            <div data-outcome-rows class="mt-4 space-y-5"></div>
            <p data-outcome-empty class="mt-3 text-sm text-muted">No outcomes entered. Add an outcome to this section.</p>
            <button type="button" data-add-outcome class="button-secondary mt-4">Add outcome</button>
        </section>
    </template>
    <template data-outcome-matrix-template>
        <section class="mt-6" data-outcome-matrix>
            <h4 data-matrix-heading class="break-words font-semibold text-ink"></h4>
            <div data-matrix-content class="mt-3"></div>
        </section>
    </template>
    <template data-objective-template>
        <div data-objective-row class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
            <div class="min-w-0">
                <label data-objective-label class="field-label"></label>
                <textarea data-objective-description class="control" rows="3" maxlength="4000"></textarea>
                <p data-objective-error class="mt-2 text-sm text-brand-brown" hidden></p>
            </div>
            <button type="button" data-remove-objective class="button-secondary self-start sm:mt-6">Remove PEO</button>
        </div>
    </template>
    <template data-outcome-template>
        <div data-outcome-row class="grid min-w-0 gap-3 sm:grid-cols-[6rem_minmax(0,1fr)_auto]">
            <div>
                <label data-outcome-label="code" class="field-label">Code</label>
                <input data-outcome-field="code" class="control" maxlength="16" placeholder="e.g. a" />
                <p data-outcome-error="code" class="mt-2 text-sm text-brand-brown" hidden></p>
            </div>
            <div class="min-w-0">
                <label data-outcome-label="statement" class="field-label">Outcome statement</label>
                <textarea data-outcome-field="statement" class="control" rows="3" maxlength="4000"></textarea>
                <p data-outcome-error="statement" class="mt-2 text-sm text-brand-brown" hidden></p>
            </div>
            <button type="button" data-remove-outcome class="button-secondary self-start sm:mt-6">Remove outcome</button>
        </div>
    </template>
</section>
