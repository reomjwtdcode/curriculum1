@if ($historyData['records'] !== [])
    <section
        id="subject-history"
        tabindex="-1"
        class="panel border-clsu-gold/50 mb-7 scroll-mt-5 outline-none"
        aria-labelledby="history-title"
    >
        <div
            class="flex items-start justify-between gap-4 border-b border-stone-100 px-5 py-4"
        >
            <div>
                <p class="eyebrow">Across the catalog</p>
                <h2
                    id="history-title"
                    class="text-cobra-green mt-1 text-xl font-semibold"
                >
                    {{ $historyData['records'][0]['code'] ?: 'Uncoded subject' }} ·
                    Subject history
                </h2>
                <p class="mt-2 text-xs leading-relaxed text-slate-500">{{ count($historyData['records']) }} occurrences across all programs, effective years, and versions. Highlighted fields have different recorded values.</p>
            </div>
            <button
                type="button"
                data-action="clear"
                data-field="history"
                class="button-secondary px-3"
                aria-label="Close subject history"
            >
                ✕
            </button>
        </div>
        <div class="border-b border-stone-100 px-5 py-3 text-xs text-slate-600">
            @if ($historyData['differences'])
                <span class="text-brand-brown font-semibold">Differences: </span
                >{{ implode(', ', $historyData['differences']) }}. Changes may be intentional and need review.
            @else
                All compared fields have matching recorded values.
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="catalog-table">
                <thead>
                    <tr>
                        <th>Program / Curriculum</th>
                        @foreach ($fields as $field => $label)
                            <th>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($historyData['records'] as $subject)
                        <tr>
                            <td class="min-w-[230px]">
                                <p class="text-xs font-medium">{{ $subject['program_name'] }}</p>
                                @if (isset($subject['provenance']))
                                    <p class="text-brand-brown mt-1 text-xs font-semibold">{{ $subject['provenance'] }}</p>
                                @endif
                                <p class="mt-1 text-xs text-slate-500">{{ $subject['effective_year'] ?? 'Year not mapped' }} · {{ $subject['version'] === null ? 'Unversioned' : 'Version '.$subject['version'] }}</p>
                                <button
                                    type="button"
                                    data-action="openCurriculum"
                                    data-value="{{ $subject['curriculum_id'] }}"
                                    class="text-cobra-green mt-2 text-xs font-semibold hover:underline"
                                >
                                    Open curriculum →
                                </button>
                            </td>
                            @foreach ($fields as $field => $label)
                                <td class="min-w-[90px] align-top">
                                    <span
                                        @class (['whitespace-pre-wrap', 'diff-value' => isset($historyData['differences'][$field])])
                                        >{{ $subject['display_fields'][$field] }}</span
                                    >
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
