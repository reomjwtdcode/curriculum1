<section class="panel mt-5 p-5 sm:p-7" aria-labelledby="curriculum-map-heading" data-curriculum-map-editor data-step="4">
    <h2 id="curriculum-map-heading" class="text-lg font-semibold text-cobra-green">4. Curriculum map</h2>
    <p class="mt-3 max-w-3xl text-sm text-muted">Define your legend and headings, add subjects from step 3, then fill the map. Outcome columns come from Program components; subject titles come from the checklist.</p>
    <p data-selection-lock="preparing the map" role="status" class="mt-3 text-sm text-brand-brown">{{ ($fixedCollege ?? null) ? 'Select a program' : 'Select a college and program' }} before preparing the map.</p>
    <div class="entry-preview-layout">
    <fieldset data-entry-controls disabled class="min-w-0">
        <label class="mt-4 flex min-h-11 items-center gap-3 text-sm font-semibold">
            <input type="checkbox" data-map-enabled class="h-4 w-4 accent-cobra-green" aria-controls="curriculum-map-contents" />
            Include a curriculum map in this version
        </label>
        <x-ui.forms.field-error field="curriculumMap" />
        <p data-map-source-note role="status" class="mt-3 text-sm text-brand-brown" hidden></p>
        <div id="curriculum-map-contents" data-map-contents hidden>
            <p data-map-guidance role="status" class="mt-4 text-sm font-medium text-cobra-green"></p>
            <div class="map-field-row mt-4">
                <div class="map-field">
                    <label for="map-section-number" class="field-label">Section number (optional)</label>
                    <input id="map-section-number" name="curriculumMap.number" data-map-path="number" class="control" maxlength="32" placeholder="e.g. 3.4" />
                    <x-ui.forms.field-error field="curriculumMap.number" />
                </div>
                <div class="map-field">
                    <label for="map-section-title" class="field-label">Section heading</label>
                    <input id="map-section-title" name="curriculumMap.title" data-map-path="title" class="control" maxlength="255" />
                    <x-ui.forms.field-error field="curriculumMap.title" />
                </div>
            </div>
            <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="map-legend-heading">
                <h3 id="map-legend-heading" class="font-semibold">1. Define the legend</h3>
                <p class="mt-2 text-sm text-muted">Add a symbol and its meaning. These become the choices in each map cell; cells can also stay blank.</p>
                <x-ui.forms.field-error field="curriculumMap.legend" />
                <div data-map-legend class="mt-4 space-y-3"></div>
                <button type="button" data-map-action="add-legend" class="button-secondary mt-3">Add legend symbol</button>
            </section>
            <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="map-groups-heading">
                <h3 id="map-groups-heading" class="font-semibold">2. Create subject headings</h3>
                <p class="mt-2 text-sm text-muted">Create a main heading, such as A. General Education. Use Add subheading beneath it for a group such as A.1. GE Core Courses.</p>
                <x-ui.forms.field-error field="curriculumMap.groups" />
                <div data-map-groups class="mt-3 space-y-4"></div>
                <button type="button" data-map-action="add-group" class="button-secondary mt-3">Add heading</button>
            </section>
            <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="map-subjects-heading">
                <h3 id="map-subjects-heading" class="font-semibold">3. Add subjects to a heading</h3>
                <p class="mt-2 text-sm text-muted">Choose where the subjects belong, then pick one subject or add all matching subjects.</p>
                <x-ui.forms.field-error field="curriculumMap.rows" />
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div><label for="map-subject-group" class="field-label">Add under heading</label><select id="map-subject-group" data-map-subject-group class="control"></select></div>
                    <div><label for="map-subject-search" class="field-label">Filter subjects (optional)</label><input id="map-subject-search" data-map-subject-search class="control" type="search" placeholder="Search by title or code" /></div>
                </div>
                <p data-map-subject-hint class="mt-2 text-sm text-muted" role="status"></p>
                <label for="map-subject-choice" class="field-label mt-3">Available subject</label>
                <select id="map-subject-choice" data-map-subject-choice class="control"></select>
                <div class="mt-3 flex flex-wrap gap-3">
                    <button type="button" data-map-action="add-subject" class="button-primary w-full sm:w-auto">Add selected subject</button>
                    <button type="button" data-map-action="add-matching" class="button-secondary w-full sm:w-auto">Add matching subjects</button>
                </div>
                <p data-map-add-status role="status" class="mt-2 text-sm font-medium text-cobra-green"></p>
                <details class="mt-4">
                    <summary class="min-h-11 cursor-pointer font-semibold">Arrange subjects and headings</summary>
                    <div data-map-assignments class="mt-2"></div>
                </details>
            </section>
            <section class="mt-6 border-t border-workspace-line pt-5" aria-labelledby="map-matrix-heading">
                <h3 id="map-matrix-heading" class="font-semibold">4. Fill the course-to-outcome map</h3>
                <p class="mt-2 text-sm text-muted">Select a legend symbol in each applicable cell. Scroll within the table to reach every outcome.</p>
                <div data-map-matrix class="curriculum-map-scroll mt-4" role="region" aria-labelledby="map-matrix-heading" tabindex="0"></div>
                <div data-map-pagination class="mt-3 flex flex-wrap items-center gap-3" hidden>
                    <button type="button" data-map-action="previous" class="button-secondary">Previous subjects</button>
                    <span data-map-page class="text-sm text-muted" role="status"></span>
                    <button type="button" data-map-action="next" class="button-secondary">Next subjects</button>
                </div>
            </section>
        </div>
    </fieldset>
    @include ('curriculum.shared.entry.partials.live-preview', ['part' => 'map', 'url' => route('curricula.preview.map')])
    </div>
</section>
