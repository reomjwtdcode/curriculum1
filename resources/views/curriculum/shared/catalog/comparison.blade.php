<section class="panel mb-6 p-5" aria-labelledby="compare-title">
    <h2 id="compare-title" class="text-lg font-semibold text-ink">
        Compare two curricula
    </h2>
    <p class="mt-2 text-sm leading-relaxed text-muted">Compare versions within an effective year, across effective years, or across programs.</p>
    @php
        // A proposal has no version until final approval: "On approval", as in the Curricula tab's Version column.
        $versionLabel = fn (array $item): string => ($item['is_proposal'] ?? false)
            ? 'On approval'
            : ($item['version'] === null ? 'Unversioned' : 'V'.$item['version']);
    @endphp
    <div class="mt-5 grid gap-5 md:grid-cols-2">
        @foreach (['left' => 'Reference curriculum', 'right' => 'Comparison curriculum'] as $side => $label)
            @if (auth()->user()->can('curricula.view-all'))
                @php
                    $searchableOptions = $comparisonOptions->flatMap(fn ($options, $programName) => $options
                        ->reject(fn ($item) => $side === 'right' && $item['id'] === $left)
                        ->map(fn ($item) => [
                            'id' => $item['id'],
                            'name' => $programName.' · '.$item['label'].' · '.($item['effective_year'] ?? 'Year not mapped').' · '.$versionLabel($item),
                        ]))->values()->all();
                @endphp
                <x-ui.forms.searchable-select
                    :id="'compare-'.$side"
                    :label="$label"
                    :model="$side"
                    :options="$searchableOptions"
                    placeholder="Choose a curriculum"
                />
            @else
                <div>
                    <label
                        for="compare-{{ $side }}"
                        class="field-label"
                        >{{ $label }}</label
                    >
                    <select
                        id="compare-{{ $side }}"
                        class="control"
                        name="{{ $side }}"
                        data-filter
                        aria-invalid="{{ $errors->has($side) ? 'true' : 'false' }}"
                        @error ($side)
                            aria-describedby="{{ $side }}-error"
                        @enderror
                    >
                        <option value="">Choose a curriculum</option>
                        @foreach ($comparisonOptions as $programName => $options)
                            <optgroup label="{{ $programName }}">
                                @foreach ($options as $item)
                                    @continue ($side === 'right' && $item['id'] === $left)
                                    <option
                                        value="{{ $item['id'] }}"
                                        @selected ($item['id'] === ($side === 'left' ? $left : $right))
                                    >
                                        {{ $item['label'] }} · {{ $item['effective_year'] ?? 'Year not mapped' }} · {{ $versionLabel($item) }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <x-ui.forms.field-error :field="$side" />
                </div>
            @endif
        @endforeach
    </div>
</section>

@if ($comparison)
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach (['changed' => 'Changed', 'added' => 'Added', 'removed' => 'Removed', 'same' => 'Matching', 'ambiguous' => 'Needs matching'] as $state => $label)
            <div class="panel px-4 py-4">
                <p class="text-cobra-green text-2xl font-semibold">{{ $comparison['counts'][$state] }}</p>
                <p class="mt-1 text-xs text-muted">{{ $label }}</p>
            </div>
        @endforeach
    </div>
    <div
        class="mb-5 flex flex-wrap items-center justify-between gap-3 text-xs text-muted"
    >
        <p>Added and removed are relative to the reference curriculum. Text differences include spelling, case, and whitespace.</p>
        <label class="flex items-center gap-2 text-ink"
            ><input
                type="checkbox"
                name="differencesOnly"
                data-filter
                class="accent-cobra-green h-4 w-4"
            />Show differences only</label
        >
    </div>
    @if ($leftCurriculum['version'] === null || $rightCurriculum['version'] === null)
        <p class="bg-clsu-yellow/15 text-brand-brown mb-5 rounded-lg p-3 text-sm">These are existing curriculum records; version numbers or effective years have not been mapped.</p>
    @endif
    @php
        $termLabel = static function ($subject) {
            $year = $subject['year_level'] ?? null;
            $semester = $subject['semester'] ?? null;
            $term = match ((string) $semester) {
                '1' => 'Semester 1', '2' => 'Semester 2', '3' => 'Mid Year/Summer',
                default => 'Semester not recorded',
            };
            return ($year ? 'Year '.$year : 'Year level not recorded').' / '.$term;
        };
        $comparisonGroups = collect($comparisonRows)->groupBy(function ($row) {
            if ($row['state'] === 'ambiguous') {
                return '99-99';
            }
            $subject = $row['left'][0] ?? $row['right'][0];
            return sprintf('%02d-%02d', ($subject['year_level'] ?? null) ?: 98, ($subject['semester'] ?? null) ?: 98);
        })->sortKeys();
    @endphp
    @if ($comparisonGroups->isNotEmpty())
        <nav
            aria-label="Jump to comparison semester"
            class="panel mb-5 flex flex-wrap gap-2 p-3"
        >
            @foreach ($comparisonGroups as $groupKey => $groupRows)
                <a
                    class="button-secondary text-xs"
                    href="#comparison-term-{{ $groupKey }}"
                    >{{ $groupKey === '99-99' ? 'Needs matching' : $termLabel($groupRows->first()['left'][0] ?? $groupRows->first()['right'][0]) }}
                    <span class="text-muted"
                        >({{ $groupRows->count() }})</span
                    ></a
                >
            @endforeach
        </nav>
        <p class="mb-4 text-xs text-muted">Grouped by the reference subject's year and semester; added subjects use the comparison placement. Open a subject for all field values.</p>
    @endif
    @forelse ($comparisonGroups as $groupKey => $groupRows)
        <section
            id="comparison-term-{{ $groupKey }}"
            class="mb-6 scroll-mt-6"
            aria-labelledby="comparison-heading-{{ $groupKey }}"
        >
            <h3
                id="comparison-heading-{{ $groupKey }}"
                class="text-cobra-green mb-3 font-semibold"
            >
                {{ $groupKey === '99-99' ? 'Needs matching: multiple subject records' : $termLabel($groupRows->first()['left'][0] ?? $groupRows->first()['right'][0]) }}
            </h3>
            @foreach ($groupRows as $row)
                <details class="panel mb-2 overflow-hidden">
                    <summary
                        class="focus-visible:outline-clsu-green cursor-pointer px-5 py-3 focus-visible:outline-2"
                    >
                        <span
                            class="text-cobra-green font-semibold"
                            >{{ ($row['left'][0]['code'] ?? $row['right'][0]['code'] ?? '') ?: 'Uncoded subject' }}</span
                        >
                        <span
                            class="badge ml-2"
                            >{{ ['same' => 'Matching', 'ambiguous' => 'Needs matching'][$row['state']] ?? ucfirst($row['state']) }}</span
                        >
                        <span class="mt-2 grid gap-3 md:grid-cols-2">
                            @foreach (['left' => 'Reference', 'right' => 'Comparison'] as $side => $label)
                                <span class="min-w-0 text-sm">
                                    <span
                                        class="block text-xs text-muted"
                                        >{{ $label }}</span
                                    >
                                    @forelse ($row[$side] as $subject)
                                        <span
                                            class="block font-medium text-ink"
                                            >{{ $subject['title'] ?: 'No title' }}</span
                                        >
                                        <span
                                            @class (['block text-xs mt-1', 'text-brand-brown font-semibold' => isset($row['differences']['year_level']) || isset($row['differences']['semester']), 'text-muted' => !isset($row['differences']['year_level']) && !isset($row['differences']['semester'])])
                                            >{{ $termLabel($subject) }} &middot; {{ $subject['display_fields']['units'] }} units</span
                                        >
                                    @empty
                                        <span class="block text-muted"
                                            >Subject absent from this
                                            curriculum.</span
                                        >
                                    @endforelse
                                </span>
                            @endforeach
                        </span>
                        @if ($row['differences'])
                            <span class="text-brand-brown mt-2 block text-xs"
                                >Changed: {{ implode(', ', $row['differences']) }}</span
                            >
                        @endif
                    </summary>
                    @if ($row['state'] === 'ambiguous')
                        <div
                            class="bg-clsu-yellow/10 text-brand-brown border-b border-stone-100 px-5 py-3 text-xs"
                        >
                            Multiple records share this catalog code in one
                            curriculum. Review their identity before pairing
                            them.
                        </div>
                    @elseif ($row['differences'])
                        <div
                            class="bg-clsu-yellow/10 text-brand-brown border-b border-stone-100 px-5 py-3 text-xs"
                        >
                            <span class="font-semibold">Changed fields: </span
                            >{{ implode(', ', $row['differences']) }}.
                            Highlighted values preserve the original text.
                        </div>
                    @endif
                    <div
                        class="grid md:grid-cols-2 md:divide-x md:divide-stone-100"
                    >
                        @foreach (['left' => 'Reference', 'right' => 'Comparison'] as $side => $label)
                            <div class="min-w-0 p-5">
                                <p class="context-label mb-3">{{ $label }} · {{ ($side === 'left' ? $leftCurriculum : $rightCurriculum)['effective_year'] ?? 'Year not mapped' }} · {{ $versionLabel($side === 'left' ? $leftCurriculum : $rightCurriculum) }}</p>
                                @if (isset(($side === 'left' ? $leftCurriculum : $rightCurriculum)['testing']))
                                    <p class="text-brand-brown mb-3 text-xs font-semibold">{{ ($side === 'left' ? $leftCurriculum : $rightCurriculum)['label'] }}</p>
                                @endif
                                @forelse ($row[$side] as $subject)
                                    <div class="mb-3">
                                        <h4
                                            @class (['mb-3 text-base font-semibold', 'diff-value' => isset($row['differences']['title'])])
                                        >
                                            <span
                                                class="whitespace-pre-wrap"
                                                >{{ $subject['title'] ?: 'No title' }}</span
                                            >
                                        </h4>
                                        <dl
                                            class="grid grid-cols-2 gap-x-5 gap-y-3"
                                        >
                                            @foreach ($fields as $field => $fieldLabel)
                                                @if ($field !== 'title')
                                                    <div>
                                                        <dt
                                                            class="text-xs text-muted"
                                                        >
                                                            {{ $fieldLabel }}
                                                        </dt>
                                                        <dd
                                                            @class (['mt-1 break-words text-sm', 'diff-value' => isset($row['differences'][$field])])
                                                        >
                                                            <span
                                                                class="whitespace-pre-wrap"
                                                                >{{ $field === 'semester' && (string) $subject['semester'] === '3' ? 'Mid Year/Summer' : $subject['display_fields'][$field] }}</span
                                                            >
                                                        </dd>
                                                    </div>
                                                @endif
                                            @endforeach
                                        </dl>
                                    </div>
                                @empty
                                    <p class="rounded-lg border border-dashed border-stone-200 p-5 text-sm text-muted">Subject absent from this curriculum.</p>
                                @endforelse
                            </div>
                        @endforeach
                    </div>
                </details>
            @endforeach
            <a
                href="#compare-title"
                class="text-cobra-green text-xs hover:underline"
                >Back to comparison choices &uarr;</a
            >
        </section>
    @empty
        <div class="panel p-12 text-center">
            <h3 class="text-cobra-green font-semibold">No differences found</h3>
            <p class="mt-2 text-sm text-muted">The compared subject fields match. Turn off “Show differences only” to view them.</p>
        </div>
    @endforelse
    <p class="mt-5 text-xs leading-relaxed text-muted">Subjects are paired by a supplied stable identity, when available, or matching catalog codes. A changed code appears as added/removed until its identity is confirmed. Differences are recorded variations for review.</p>
@else
    <div class="panel p-12 text-center">
        <div
            class="bg-clsu-yellow/25 text-cobra-green mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-xl text-2xl"
            aria-hidden="true"
        >
            ⇄
        </div>
        <h3 class="text-cobra-green text-lg font-semibold">
            {{ $left !== '' && $left === $right ? 'Choose two different curricula' : 'Choose a reference and a comparison' }}
        </h3>
        <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-muted">Review subject additions, removals, and field differences together. Choose any two available curriculum records from the catalog.</p>
    </div>
@endif
