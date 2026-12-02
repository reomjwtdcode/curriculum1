<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h2 class="text-lg font-semibold text-ink">
        Subject catalog
        <span class="ml-2 text-sm font-normal text-muted"
            >{{ $subjects->total() }} occurrences</span
        >
    </h2>
    <p class="text-xs text-muted">Grouped by department · Each row is a curriculum occurrence</p>
</div>
@forelse ($catalogGroups as $name => $items)
    <section class="panel mb-5">
        <div
            class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-4"
        >
            <h3 class="text-cobra-green font-semibold">{{ $name }}</h3>
            <span class="text-xs text-muted"
                >{{ $items->count() }} on this page</span
            >
        </div>
        <div class="overflow-x-auto">
            <table class="catalog-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Program</th>
                        <th>Effective year / Version</th>
                        <th>Units</th>
                        <th><span class="sr-only">Subject history</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $subject)
                        <tr>
                            <td class="min-w-[240px]">
                                <button
                                    type="button"
                                    data-action="showHistory"
                                    data-value="{{ \App\Services\Curriculum\Catalog\CatalogComparison::identity($subject) }}"
                                    class="text-cobra-green text-left font-semibold hover:underline"
                                >
                                    {{ $subject['code'] ?: 'No code' }}
                                </button>
                                <p class="mt-1 whitespace-pre-wrap text-ink">{{ $subject['title'] ?: 'No title' }}</p>
                                @if ($subject['similar_match'])
                                    <span
                                        class="text-brand-brown mt-2 inline-block text-xs"
                                        >Close spelling match</span
                                    >
                                @endif
                            </td>
                            <td
                                class="max-w-[250px] min-w-[190px] text-xs leading-relaxed text-muted"
                            >
                                {{ $subject['program_name'] }}
                                @if (isset($subject['provenance']))
                                    <p class="text-brand-brown mt-2 font-semibold">{{ $subject['provenance'] }} - {{ $subject['entry_type'] }}</p>
                                    @if ($subject['elective_group'])
                                        <p class="mt-1">{{ $subject['elective_group'] }}</p>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                <p class="font-medium">{{ ($subject['effective_year'] ?? null) ?: 'Not set' }}</p>
                                <p class="mt-1 text-xs text-muted">
                                    {{ ($subject['is_proposal'] ?? false) ? 'On approval' : ($subject['version'] === null ? 'Unversioned' : 'Version '.$subject['version']) }}
                                    @if ($subject['is_latest'])
                                        <span class="text-cobra-green ml-1"
                                            >· Latest</span
                                        >
                                    @endif
                                </p>
                            </td>
                            <td>{{ $subject['units'] ?? '—' }}</td>
                            <td>
                                <button
                                    type="button"
                                    data-action="showHistory"
                                    data-value="{{ \App\Services\Curriculum\Catalog\CatalogComparison::identity($subject) }}"
                                    class="text-cobra-green text-xs font-semibold whitespace-nowrap hover:underline"
                                >
                                    View usage and history →
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@empty
    <div class="panel px-6 py-14 text-center">
        <h3 class="text-cobra-green text-lg font-semibold">
            No matching subjects
        </h3>
        <p class="mt-3 text-sm text-muted">Try a shorter code or title, include close spellings, or clear the filters.</p>
        <button
            type="button"
            data-action="resetFilters"
            class="button-secondary mt-5"
        >
            Clear filters
        </button>
    </div>
@endforelse
@if ($subjects->hasPages())
    <div class="mt-6">{{ $subjects->links() }}</div>
@endif
