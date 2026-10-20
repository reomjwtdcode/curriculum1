<section class="panel mb-6 p-5" aria-labelledby="compare-title">
    <h2 id="compare-title" class="text-lg font-semibold text-slate-800">
        Compare two curricula
    </h2>
    <p class="mt-2 text-sm leading-relaxed text-slate-500">Compare versions within an effective year, across effective years, or across programs.</p>
    <div class="mt-5 grid gap-5 md:grid-cols-2">
        @foreach (['left' => 'Reference curriculum', 'right' => 'Comparison curriculum'] as $side => $label)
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
                    @error($side)
                    aria-describedby="{{ $side }}-error"
                    @enderror
                >
                    <option value="">Choose a curriculum</option>
                    @foreach ($comparisonOptions as $programName => $options)
                        <optgroup label="{{ $programName }}">
                            @foreach ($options as $item)
                                <option value="{{ $item['id'] }}">
                                    {{ $item['label'] }} · {{ $item['effective_year'] ?? 'Year not mapped' }} · {{ $item['version'] === null ? 'Unversioned' : 'V'.$item['version'] }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <x-field-error :field="$side" />
            </div>
        @endforeach
    </div>
</section>

@if ($comparison)
    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach (['changed' => 'Changed', 'added' => 'Added', 'removed' => 'Removed', 'same' => 'Matching', 'ambiguous' => 'Needs matching'] as $state => $label)
            <div class="panel px-4 py-4">
                <p class="text-cobra-green text-2xl font-semibold">{{ $comparison['counts'][$state] }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $label }}</p>
            </div>
        @endforeach
    </div>
    <div
        class="mb-5 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500"
    >
        <p>Added and removed are relative to the reference curriculum. Text differences include spelling, case, and whitespace.</p>
        <label class="flex items-center gap-2 text-slate-700"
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
    @forelse ($comparisonRows as $row)
        <section class="panel mb-4 overflow-hidden">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-3"
            >
                <h3 class="text-cobra-green font-semibold">
                    {{ ($row['left'][0]['code'] ?? $row['right'][0]['code'] ?? '') ?: 'Uncoded subject' }}
                </h3>
                <span
                    @class (['badge', 'bg-clsu-yellow/40 text-brand-brown' => $row['state'] === 'changed', 'bg-cobra-green/10 text-cobra-green' => in_array($row['state'], ['added', 'same']), 'bg-brand-orange/10 text-brand-brown' => in_array($row['state'], ['removed', 'ambiguous'])])
                    >{{ ['same' => 'Matching', 'ambiguous' => 'Needs matching'][$row['state']] ?? ucfirst($row['state']) }}</span
                >
            </div>
            @if ($row['state'] === 'ambiguous')
                <div
                    class="bg-clsu-yellow/10 text-brand-brown border-b border-stone-100 px-5 py-3 text-xs"
                >
                    Multiple records share this catalog code in one curriculum.
                    Review their identity before pairing them.
                </div>
            @elseif ($row['differences'])
                <div
                    class="bg-clsu-yellow/10 text-brand-brown border-b border-stone-100 px-5 py-3 text-xs"
                >
                    <span class="font-semibold">Changed fields: </span
                    >{{ implode(', ', $row['differences']) }}. Highlighted
                    values preserve the original text.
                </div>
            @endif
            <div class="grid md:grid-cols-2 md:divide-x md:divide-stone-100">
                @foreach (['left' => 'Reference', 'right' => 'Comparison'] as $side => $label)
                    <div class="min-w-0 p-5">
                        <p class="eyebrow mb-3">{{ $label }} · {{ ($side === 'left' ? $leftCurriculum : $rightCurriculum)['effective_year'] ?? 'Year not mapped' }} · {{ ($side === 'left' ? $leftCurriculum : $rightCurriculum)['version'] === null ? 'Unversioned' : 'V'.($side === 'left' ? $leftCurriculum : $rightCurriculum)['version'] }}</p>
                        @if (isset(($side === 'left' ? $leftCurriculum : $rightCurriculum)['testing']))
                            <p class="text-brand-brown mb-3 text-xs font-semibold">{{ ($side === 'left' ? $leftCurriculum : $rightCurriculum)['label'] }}</p>
                        @endif
                        @forelse ($row[$side] as $subject)
                            <div class="mb-3">
                                <h4
                                    @class (['mb-3 whitespace-pre-wrap text-base font-semibold', 'diff-value' => isset($row['differences']['title'])])
                                >
                                    {{ $subject['title'] ?: 'No title' }}
                                </h4>
                                <dl class="grid grid-cols-2 gap-x-5 gap-y-3">
                                    @foreach ($fields as $field => $fieldLabel)
                                        @if ($field !== 'title')
                                            <div>
                                                <dt
                                                    class="text-xs text-slate-400"
                                                >
                                                    {{ $fieldLabel }}
                                                </dt>
                                                <dd
                                                    @class (['mt-1 whitespace-pre-wrap break-words text-sm', 'diff-value' => isset($row['differences'][$field])])
                                                >
                                                    {{ $subject['display_fields'][$field] }}
                                                </dd>
                                            </div>
                                        @endif
                                    @endforeach
                                </dl>
                            </div>
                        @empty
                            <p class="rounded-lg border border-dashed border-stone-200 p-5 text-sm text-slate-400">Subject absent from this curriculum.</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <div class="panel p-12 text-center">
            <h3 class="text-cobra-green font-semibold">No differences found</h3>
            <p class="mt-2 text-sm text-slate-500">The compared subject fields match. Turn off “Show differences only” to view them.</p>
        </div>
    @endforelse
    <p class="mt-5 text-xs leading-relaxed text-slate-500">Subjects are paired by a supplied stable identity, when available, or matching catalog codes. A changed code appears as added/removed until its identity is confirmed. Differences are recorded variations for review.</p>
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
        <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-slate-500">Review subject additions, removals, and field differences together. Choose any two available curriculum records from the catalog.</p>
    </div>
@endif
